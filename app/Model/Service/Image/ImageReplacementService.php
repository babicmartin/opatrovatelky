<?php declare(strict_types=1);

namespace App\Model\Service\Image;

use App\Model\DataProvider\Directory\DirectoryProvider;
use App\Model\DataProvider\Directory\StorageDirProvider;
use App\Model\Service\Audit\ChangeAuditLogger;
use App\Model\Utils\Validator\ImageValidator;
use Nette\Http\FileUpload;
use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use Nette\Utils\Random;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Replaces the image of a record (a babysitter, a user, a country) and leaves a trace in the change log.
 *
 * Anyone who may open the record may replace its image, so a mistake has to be reversible: the previous file is set
 * aside outside the public folder and deleted after 30 days. The application has no cron, old files are therefore
 * deleted during the next replacement.
 */
final readonly class ImageReplacementService
{
	public const int MAX_FILE_SIZE = 10_485_760;
	public const int KEEP_DAYS = 30;

	private const array ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png'];

	public function __construct(
		private DirectoryProvider $directoryProvider,
		private StorageDirProvider $storageDirProvider,
		private ImageValidator $imageValidator,
		private ChangeAuditLogger $changeAuditLogger,
		private ClockInterface $clock,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * @param callable(string): void $save writes the new file name to the record
	 * @throws InvalidImageException
	 */
	public function replace(FileUpload $upload, ImageReplacement $replacement, callable $save): void
	{
		$fileName = $replacement->filePrefix . '-' . Random::generate(10, '0-9a-z') . '.' . $this->validate($upload);
		$path = $this->getPublicPath($replacement->directory . '/' . $fileName);
		FileSystem::createDir(dirname($path));
		$upload->move($path);

		try {
			$save($fileName);
		} catch (\Throwable $e) {
			FileSystem::delete($path);
			throw $e;
		}

		$previousFile = $replacement->currentPath === null ? null : $this->setAside($replacement->currentPath);
		$this->changeAuditLogger->logUpdated(
			$replacement->context,
			$replacement->entityTable,
			$replacement->entityId,
			$replacement->currentPath === null ? 'bez obrázka' : basename($replacement->currentPath),
			$fileName,
			['size_bytes' => $upload->getSize(), 'previous_file' => $previousFile],
		);
		$this->deleteExpired();
	}

	/**
	 * @return string extension of the new file
	 */
	private function validate(FileUpload $upload): string
	{
		if (!$upload->isOk()) {
			throw new InvalidImageException('Obrázok sa nepodarilo nahrať.');
		}

		if ($upload->getSize() > self::MAX_FILE_SIZE) {
			throw new InvalidImageException('Obrázok môže mať najviac 10 MB.');
		}

		$extension = strtolower(pathinfo($upload->getUntrustedName(), PATHINFO_EXTENSION));
		if (!in_array($extension, self::ALLOWED_EXTENSIONS, true) || !$this->imageValidator->isImage($upload->getTemporaryFile())) {
			throw new InvalidImageException('Iba obrázky typu .png, .jpg');
		}

		return $extension;
	}

	/**
	 * The record already uses the new file, so a file that cannot be moved is only logged.
	 *
	 * @return string|null where the file is now, relative to the project, null when it was not moved
	 */
	private function setAside(string $currentPath): ?string
	{
		$source = $this->getPublicPath($currentPath);
		$isPlaceholder = basename($currentPath) === basename($this->storageDirProvider->getUserImagesEmpty());
		if ($isPlaceholder || str_contains($currentPath, '..') || !is_file($source)) {
			return null;
		}

		$newPath = $this->storageDirProvider->getReplacedImages() . '/' . basename(dirname($currentPath)) . '/' . basename($currentPath);
		$target = $this->directoryProvider->getRootDir() . '/' . $newPath;
		try {
			FileSystem::rename($source, $target);
			// The age of a file set aside is counted from now, not from the day it was uploaded.
			touch($target, $this->clock->now()->getTimestamp());
		} catch (\Throwable $e) {
			$this->logger->error('Replaced image could not be set aside.', ['file' => $currentPath, 'exceptionMessage' => $e->getMessage()]);
			return null;
		}

		return $newPath;
	}

	private function deleteExpired(): void
	{
		$directory = $this->directoryProvider->getRootDir() . '/' . $this->storageDirProvider->getReplacedImages();
		if (!is_dir($directory)) {
			return;
		}

		$limit = $this->clock->now()->modify('-' . self::KEEP_DAYS . ' days')->getTimestamp();
		foreach (Finder::findFiles('*')->from($directory)->collect() as $file) {
			if ($file->getMTime() >= $limit) {
				continue;
			}

			try {
				FileSystem::delete($file->getPathname());
			} catch (\Throwable $e) {
				$this->logger->error('Expired replaced image could not be deleted.', ['file' => $file->getFilename(), 'exceptionMessage' => $e->getMessage()]);
			}
		}
	}

	private function getPublicPath(string $relativePath): string
	{
		return $this->directoryProvider->getRootDir() . '/www/' . $relativePath;
	}
}
