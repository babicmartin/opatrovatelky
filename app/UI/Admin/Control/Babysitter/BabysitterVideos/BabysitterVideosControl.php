<?php declare(strict_types=1);

namespace App\UI\Admin\Control\Babysitter\BabysitterVideos;

use App\Model\DataProvider\Directory\DirectoryProvider;
use App\Model\DataProvider\Directory\StorageDirProvider;
use App\Model\DTO\Babysitter\BabysitterVideoRow;
use App\Model\DTO\Babysitter\VideoFile;
use App\Model\Enum\Acl\Resource;
use App\Model\Form\Factory\BaseFormFactory;
use App\Model\Repository\BabysitterVideoRepository;
use App\Model\Repository\ChangeLogRepository;
use App\Model\Service\Video\VideoMetadataReader;
use App\Model\Table\BabysitterVideoTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\UI\Admin\Form\ConfirmedDeleteFormFactory;
use App\UI\Admin\Response\InlineVideoResponse;
use Nette\Application\Responses\FileResponse;
use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Application\UI\Multiplier;
use Nette\Forms\Controls\UploadControl;
use Nette\Forms\Helpers;
use Nette\Http\FileUpload;
use Nette\Http\IRequest;
use Nette\IOException;
use Nette\Security\User;
use Nette\Utils\ArrayHash;
use Nette\Utils\FileSystem;
use Nette\Utils\Random;
use Nette\Utils\Strings;
use Psr\Log\LoggerInterface;

class BabysitterVideosControl extends Control
{
	private const string DIR = 'babysitters';
	private const int MAX_FILE_SIZE = 209_715_200;
	private const int MAX_DURATION_SECONDS = 600;
	private const array ALLOWED_EXTENSIONS = ['mp4', 'webm'];
	private const array ALLOWED_MIME_TYPES = ['video/mp4', 'video/webm'];

	private int $babysitterId = 0;

	public function __construct(
		private readonly BabysitterVideoRepository $videoRepository,
		private readonly BaseFormFactory $baseFormFactory,
		private readonly DirectoryProvider $directoryProvider,
		private readonly StorageDirProvider $storageDirProvider,
		private readonly User $user,
		private readonly VideoMetadataReader $videoMetadataReader,
		private readonly LoggerInterface $logger,
		private readonly IRequest $httpRequest,
		private readonly ChangeLogRepository $changeLogRepository,
		private readonly ConfirmedDeleteFormFactory $confirmedDeleteFormFactory,
	) {
	}

	public function setContext(int $babysitterId): static
	{
		$this->babysitterId = $babysitterId;

		return $this;
	}

	public function render(): void
	{
		$this->assertCanManage();

		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/templates/BabysitterVideosControl.latte');
		$videos = $this->videoRepository->findForBabysitter($this->babysitterId);
		$template->videos = $videos;
		$template->durationLabels = $this->mapVideos($videos, fn (BabysitterVideoRow $video): string => $this->formatDuration($video->file->durationSeconds));
		$template->sizeLabels = $this->mapVideos($videos, fn (BabysitterVideoRow $video): string => $this->formatBytes($video->file->sizeBytes, 2));
		$template->canDeleteVideos = $this->canDeleteVideos();
		$template->maxFileSize = $this->getEffectiveMaxFileSize();
		$template->maxFileSizeLabel = $this->formatBytes($this->getEffectiveMaxFileSize());
		$template->appMaxFileSizeLabel = $this->formatBytes(self::MAX_FILE_SIZE);
		$template->serverLimitIsLower = $this->getEffectiveMaxFileSize() < self::MAX_FILE_SIZE;
		$template->serverUploadLimitLabel = $this->formatBytes($this->getServerUploadLimit());
		$template->maxDurationLabel = $this->formatDuration(self::MAX_DURATION_SECONDS);
		$template->allowedExtensions = self::ALLOWED_EXTENSIONS;
		$template->allowedExtensionsLabel = implode(', ', self::ALLOWED_EXTENSIONS);
		$template->render();
	}

	public function handlePlay(int $id): void
	{
		$this->assertCanManage();

		$video = $this->findVideoOrError($id);
		$path = $this->getVideoPath($video);
		if (!is_file($path)) {
			$this->getPresenter()->error('Video súbor neexistuje.', 404);
		}

		$this->getPresenter()->sendResponse(new InlineVideoResponse($path, $video->file->originalName, $video->file->mimeType));
	}

	public function handleDownload(int $id): void
	{
		$this->assertCanManage();

		$video = $this->findVideoOrError($id);
		$path = $this->getVideoPath($video);
		if (!is_file($path)) {
			$this->getPresenter()->error('Video súbor neexistuje.', 404);
		}

		$this->getPresenter()->sendResponse(new FileResponse($path, $video->file->originalName, $video->file->mimeType));
	}

	/**
	 * Deleting is a submitted form, not a link: an address that deletes can be pasted, linked or prefetched.
	 *
	 * @return Multiplier<Form>
	 */
	protected function createComponentDeleteForm(): Multiplier
	{
		$this->assertCanDelete();

		return new Multiplier(function (string $id): Form {
			$video = $this->findVideoOrError((int) $id);

			return $this->confirmedDeleteFormFactory->create('Video sa vymaže natrvalo a nedá sa obnoviť. Pokračovať?', function () use ($video): void {
				$this->assertCanDelete();
				$this->deleteVideo($video);
				$this->redirect('this');
			});
		});
	}

	protected function createComponentUploadForm(): Form
	{
		$this->assertCanManage();

		$form = $this->baseFormFactory->create();
		$form->getElementPrototype()
			->setAttribute('class', 'js-babysitter-video-upload-form')
			->setAttribute('enctype', 'multipart/form-data');
		$form->addUpload('video', 'Video')
			->setRequired('Vyberte video.')
			->setHtmlAttribute('class', 'form-control js-babysitter-video-input')
			->setHtmlAttribute('accept', '.mp4,.webm,video/mp4,video/webm')
			->setHtmlAttribute('data-max-size', (string) $this->getEffectiveMaxFileSize())
			->setHtmlAttribute('data-allowed-extensions', implode(',', self::ALLOWED_EXTENSIONS));
		$form->addSubmit('upload', 'Nahrať video')
			->setHtmlAttribute('class', 'btn btn-success btn-sm js-babysitter-video-submit');

		$form->onSuccess[] = function (Form $form, ArrayHash $values): void {
			$this->assertCanManage();

			$upload = $values->video;
			if (!$upload instanceof FileUpload) {
				$this->failUpload($form, 'Video sa nepodarilo nahrať.', 'missing_upload_value');
				return;
			}

			if (!$upload->hasFile()) {
				$this->failUpload($form, 'Vyberte video.', 'no_file', $upload);
				return;
			}

			if (!$upload->isOk()) {
				$this->failUpload($form, $this->getUploadErrorMessage($upload), 'php_upload_error', $upload);
				return;
			}

			$extension = strtolower(pathinfo($upload->getSanitizedName(), PATHINFO_EXTENSION));
			if (!in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
				$this->failUpload($form, 'Povolené sú iba videá typu: ' . implode(', ', self::ALLOWED_EXTENSIONS) . '.', 'invalid_extension', $upload, [
					'extension' => $extension,
				]);
				return;
			}

			if ($upload->getSize() > self::MAX_FILE_SIZE) {
				$this->failUpload($form, 'Maximálna veľkosť videa je ' . $this->formatBytes(self::MAX_FILE_SIZE) . '.', 'app_file_size_limit', $upload);
				return;
			}

			$contentType = (string) $upload->getContentType();
			if (!in_array($contentType, self::ALLOWED_MIME_TYPES, true)) {
				$this->failUpload($form, 'Nepovolený typ video súboru.', 'invalid_detected_mime_type', $upload, [
					'detectedContentType' => $contentType,
				]);
				return;
			}

			try {
				$metadata = $this->videoMetadataReader->read($upload->getTemporaryFile());
			} catch (\RuntimeException $e) {
				$this->failUpload($form, $e->getMessage(), 'metadata_read_failed', $upload, [
					'exception' => $e->getMessage(),
				]);
				return;
			}

			if (!in_array($metadata['mimeType'], self::ALLOWED_MIME_TYPES, true)) {
				$this->failUpload($form, 'Nepovolený typ video súboru.', 'invalid_metadata_mime_type', $upload, [
					'metadataMimeType' => $metadata['mimeType'],
				]);
				return;
			}

			if ($metadata['durationSeconds'] > self::MAX_DURATION_SECONDS) {
				$this->failUpload($form, 'Maximálna dĺžka videa je ' . $this->formatDuration(self::MAX_DURATION_SECONDS) . '.', 'duration_limit', $upload, [
					'durationSeconds' => $metadata['durationSeconds'],
				]);
				return;
			}

			$storedName = 'babysitter-' . $this->babysitterId . '-' . Random::generate(32, '0-9a-z') . '.' . $extension;
			$targetDir = $this->getVideoDir();
			$targetPath = $targetDir . '/' . $storedName;
			$originalName = Strings::truncate($upload->getUntrustedName(), 255, '');

			FileSystem::createDir($targetDir);
			$checksum = hash_file('sha256', $upload->getTemporaryFile());
			if ($checksum === false) {
				$this->failUpload($form, 'Kontrolný súčet videa sa nepodarilo vytvoriť.', 'checksum_failed', $upload);
				return;
			}

			$file = new VideoFile(
				originalName: $originalName !== '' ? $originalName : $storedName,
				storedName: $storedName,
				extension: $extension,
				mimeType: $metadata['mimeType'],
				sizeBytes: $upload->getSize(),
				durationSeconds: $metadata['durationSeconds'],
				checksumSha256: $checksum,
			);

			try {
				$upload->move($targetPath);
				$videoId = $this->videoRepository->insertVideo($this->babysitterId, $file, (int) $this->user->getId());
				$this->logVideoChange('uploaded', $videoId, $file);
			} catch (\Throwable $e) {
				if (is_file($targetPath)) {
					FileSystem::delete($targetPath);
				}

				$this->logUploadFailure('storage_failed', 'Video sa nepodarilo uložiť.', $upload, [
					'exceptionClass' => $e::class,
					'exceptionMessage' => $e->getMessage(),
				], 'error');
				if ($this->getPresenter()->isAjax()) {
					$this->sendUploadError('Video sa nepodarilo uložiť. Detail je v logu aplikácie.', 500);
				}

				throw $e;
			}

			if ($this->getPresenter()->isAjax()) {
				$this->getPresenter()->sendJson(['success' => true]);
			}

			$this->flashMessage('Video bolo nahraté.', 'success');
			$this->redirect('this');
		};

		$form->onError[] = function (Form $form): void {
			$upload = $this->getUploadFromForm($form);
			$errors = array_map(strval(...), $form->getErrors());
			$message = $this->getPostLimitErrorMessage()
				?? ($upload instanceof FileUpload ? $this->getUploadErrorMessage($upload) : null)
				?? ($errors[0] ?? 'Video sa nepodarilo nahrať.');
			$this->logUploadFailure('form_validation_failed', $message, $upload, [
				'formErrors' => $errors,
			]);

			if ($this->getPresenter()->isAjax()) {
				$this->sendUploadError($message);
			}
		};

		return $form;
	}

	private function findVideoOrError(int $id): BabysitterVideoRow
	{
		$video = $this->videoRepository->findForBabysitterById($this->babysitterId, $id);
		if ($video === null) {
			$this->getPresenter()->error('Video neexistuje.', 404);
		}

		return $video;
	}

	/**
	 * The file is deleted for good, only the row and the change log remain. The file goes first: when it cannot
	 * be deleted, the video stays in the list and deleting can be repeated, otherwise the file would stay on the
	 * disk without anybody knowing.
	 */
	private function deleteVideo(BabysitterVideoRow $video): void
	{
		$path = $this->getVideoPath($video);
		if (is_file($path)) {
			try {
				FileSystem::delete($path);
			} catch (IOException $e) {
				$this->logger->error('Babysitter video file could not be deleted.', [
					'babysitterId' => $this->babysitterId,
					'videoId' => $video->id,
					'exceptionMessage' => $e->getMessage(),
				]);
				$this->getPresenter()->flashMessage('Video sa nepodarilo vymazať. Skúste to znova.', 'danger');
				return;
			}
		}

		$this->videoRepository->softDelete($video->id, (int) $this->user->getId());
		$this->logVideoChange('deleted', $video->id, $video->file);
	}

	private function assertCanManage(): void
	{
		if (!$this->user->isAllowed(Resource::BABYSITTER->value)) {
			$this->getPresenter()->error('Prístup zamietnutý', 403);
		}

		// Attached to a page that loaded no babysitter: there is nothing to list, play or upload to.
		if ($this->babysitterId <= 0) {
			$this->getPresenter()->error('Záznam neexistuje.', 404);
		}
	}

	private function assertCanDelete(): void
	{
		$this->assertCanManage();
		if (!$this->canDeleteVideos()) {
			$this->getPresenter()->error('Prístup zamietnutý', 403);
		}
	}

	private function canDeleteVideos(): bool
	{
		return $this->user->isAllowed(Resource::BABYSITTER_VIDEO_DELETE->value);
	}

	/**
	 * @param array<string, mixed> $context
	 */
	private function failUpload(Form $form, string $message, string $reason, ?FileUpload $upload = null, array $context = []): void
	{
		$this->logUploadFailure($reason, $message, $upload, $context);
		$form->addError($message);
		if ($this->getPresenter()->isAjax()) {
			$this->sendUploadError($message);
		}
	}

	private function sendUploadError(string $message, int $statusCode = 400): void
	{
		$this->getPresenter()->getHttpResponse()->setCode($statusCode);
		$this->getPresenter()->sendJson([
			'success' => false,
			'message' => $message,
		]);
	}

	private function getUploadFromForm(Form $form): ?FileUpload
	{
		$component = $form->getComponent('video', false);
		if (!$component instanceof UploadControl) {
			return null;
		}

		$value = $component->getValue();
		return $value instanceof FileUpload ? $value : null;
	}

	private function getUploadErrorMessage(FileUpload $upload): string
	{
		return match ($upload->getError()) {
			UPLOAD_ERR_OK => $this->getPostLimitErrorMessage() ?? 'Video sa nepodarilo nahrať.',
			UPLOAD_ERR_INI_SIZE => 'Video je väčšie ako serverový upload limit (' . ini_get('upload_max_filesize') . ').',
			UPLOAD_ERR_FORM_SIZE => 'Video je väčšie ako povolený limit formulára.',
			UPLOAD_ERR_PARTIAL => 'Video bolo nahraté iba čiastočne. Skúste upload zopakovať.',
			UPLOAD_ERR_NO_FILE => 'Vyberte video.',
			UPLOAD_ERR_NO_TMP_DIR => 'Server nemá dostupný dočasný priečinok pre upload.',
			UPLOAD_ERR_CANT_WRITE => 'Video sa nepodarilo zapísať na server.',
			UPLOAD_ERR_EXTENSION => 'Upload videa zastavilo PHP rozšírenie.',
			default => 'Video sa nepodarilo nahrať. Upload error code: ' . $upload->getError() . '.',
		};
	}

	private function getPostLimitErrorMessage(): ?string
	{
		$contentLength = (int) ($this->httpRequest->getHeader('Content-Length') ?? 0);
		$postMaxSize = Helpers::iniGetSize('post_max_size');
		if ($postMaxSize > 0 && $contentLength > $postMaxSize) {
			return 'Video je väčšie ako serverový POST limit (' . ini_get('post_max_size') . ').';
		}

		return null;
	}

	/**
	 * @param array<string, mixed> $context
	 */
	private function logUploadFailure(string $reason, string $message, ?FileUpload $upload = null, array $context = [], string $level = 'warning'): void
	{
		$logContext = [
			'reason' => $reason,
			'message' => $message,
			'babysitterId' => $this->babysitterId,
			'userId' => $this->user->getId(),
			'remoteAddress' => $this->httpRequest->getRemoteAddress(),
			'contentLength' => $this->httpRequest->getHeader('Content-Length'),
			'phpUploadMaxFilesize' => ini_get('upload_max_filesize'),
			'phpPostMaxSize' => ini_get('post_max_size'),
			'appMaxFileSizeBytes' => self::MAX_FILE_SIZE,
			'effectiveMaxFileSizeBytes' => $this->getEffectiveMaxFileSize(),
			'appMaxDurationSeconds' => self::MAX_DURATION_SECONDS,
		];

		if ($upload !== null) {
			$logContext += [
				'uploadErrorCode' => $upload->getError(),
				'uploadErrorName' => $this->getUploadErrorName($upload->getError()),
				'clientFilename' => $upload->getSanitizedName(),
				'clientSizeBytes' => $upload->getSize(),
				'clientContentType' => $upload->isOk() ? $upload->getContentType() : null,
			];
		}

		$this->logger->log($level, 'Babysitter video upload failed.', $logContext + $context);
	}

	private function getUploadErrorName(int $errorCode): string
	{
		return match ($errorCode) {
			UPLOAD_ERR_OK => 'UPLOAD_ERR_OK',
			UPLOAD_ERR_INI_SIZE => 'UPLOAD_ERR_INI_SIZE',
			UPLOAD_ERR_FORM_SIZE => 'UPLOAD_ERR_FORM_SIZE',
			UPLOAD_ERR_PARTIAL => 'UPLOAD_ERR_PARTIAL',
			UPLOAD_ERR_NO_FILE => 'UPLOAD_ERR_NO_FILE',
			UPLOAD_ERR_NO_TMP_DIR => 'UPLOAD_ERR_NO_TMP_DIR',
			UPLOAD_ERR_CANT_WRITE => 'UPLOAD_ERR_CANT_WRITE',
			UPLOAD_ERR_EXTENSION => 'UPLOAD_ERR_EXTENSION',
			default => 'UPLOAD_ERR_UNKNOWN',
		};
	}

	private function logVideoChange(string $action, int $videoId, VideoFile $file): void
	{
		try {
			$this->changeLogRepository->logChange([
				'context' => 'babysitter.video',
				'entityTable' => OpatrovatelkaTableMap::TABLE_NAME,
				'entityId' => $this->babysitterId,
				'fieldName' => 'video',
				'fieldLabel' => 'Video',
				'columnName' => null,
				'valueType' => 'file',
				'oldValueId' => $action === 'deleted' ? (string) $videoId : null,
				'oldValueLabel' => $action === 'deleted' ? $file->originalName : null,
				'newValueId' => $action === 'uploaded' ? (string) $videoId : null,
				'newValueLabel' => $action === 'uploaded' ? $file->originalName : null,
				'userId' => $this->user->isLoggedIn() && is_int($this->user->getId()) ? (int) $this->user->getId() : null,
				'metadata' => [
					'action' => $action,
					'video_id' => $videoId,
					'video_table' => BabysitterVideoTableMap::TABLE_NAME,
					'original_name' => $file->originalName,
					'stored_name' => $file->storedName,
					'extension' => $file->extension,
					'mime_type' => $file->mimeType,
					'size_bytes' => $file->sizeBytes,
					'duration_seconds' => $file->durationSeconds,
					'checksum_sha256' => $file->checksumSha256,
				],
			]);
		} catch (\Throwable $e) {
			$this->logger->error('Babysitter video change log failed.', [
				'action' => $action,
				'babysitterId' => $this->babysitterId,
				'videoId' => $videoId,
				'exceptionClass' => $e::class,
				'exceptionMessage' => $e->getMessage(),
			]);
		}
	}

	private function getEffectiveMaxFileSize(): int
	{
		$serverUploadLimit = $this->getServerUploadLimit();
		if ($serverUploadLimit <= 0) {
			return self::MAX_FILE_SIZE;
		}

		return min(self::MAX_FILE_SIZE, $serverUploadLimit);
	}

	private function getServerUploadLimit(): int
	{
		$uploadMaxSize = Helpers::iniGetSize('upload_max_filesize');
		$postMaxSize = Helpers::iniGetSize('post_max_size');
		if ($uploadMaxSize <= 0) {
			return $postMaxSize;
		}
		if ($postMaxSize <= 0) {
			return $uploadMaxSize;
		}

		return min($uploadMaxSize, $postMaxSize);
	}

	private function getVideoDir(): string
	{
		return $this->directoryProvider->getRootDir() . '/' . $this->storageDirProvider->getPrivateVideos() . '/' . self::DIR . '/' . $this->babysitterId;
	}

	private function getVideoPath(BabysitterVideoRow $video): string
	{
		return $this->getVideoDir() . '/' . basename($video->file->storedName);
	}

	/**
	 * @param list<BabysitterVideoRow> $videos
	 * @param callable(BabysitterVideoRow): string $describe
	 * @return array<int, string> ID of the video => what the table shows for it
	 */
	private function mapVideos(array $videos, callable $describe): array
	{
		$labels = [];
		foreach ($videos as $video) {
			$labels[$video->id] = $describe($video);
		}

		return $labels;
	}

	private function formatBytes(int $bytes, int $decimals = 0): string
	{
		return match (true) {
			$bytes >= 1_073_741_824 => number_format($bytes / 1_073_741_824, $decimals, ',', ' ') . ' GB',
			$bytes >= 1_048_576 => number_format($bytes / 1_048_576, $decimals, ',', ' ') . ' MB',
			$bytes >= 1024 => number_format($bytes / 1024, $decimals, ',', ' ') . ' kB',
			default => $bytes . ' B',
		};
	}

	private function formatDuration(?int $seconds): string
	{
		if ($seconds === null || $seconds <= 0) {
			return '-';
		}

		$hours = intdiv($seconds, 3600);
		$minutes = intdiv($seconds % 3600, 60);

		return $hours > 0
			? sprintf('%d:%02d:%02d', $hours, $minutes, $seconds % 60)
			: sprintf('%d:%02d', $minutes, $seconds % 60);
	}
}
