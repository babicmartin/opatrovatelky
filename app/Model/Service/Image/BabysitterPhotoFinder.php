<?php declare(strict_types=1);

namespace App\Model\Service\Image;

use App\Model\DataProvider\Directory\DirectoryProvider;
use App\Model\DataProvider\Directory\StorageDirProvider;

/**
 * Finds the photo of a babysitter or a worker by the file name stored in the record.
 *
 * Photos taken over from the old CRM are named by the ID of the person (`2.jpg`) and so are the old photos of users
 * in the folder where new photos of both are uploaded. The old folder of babysitters therefore goes first, otherwise
 * babysitter 2 would get the photo of user 2.
 */
final readonly class BabysitterPhotoFinder
{
	private const string OLD_PHOTOS_DIR = 'img/opatrovatelka';
	private const string EMPTY_IMAGE_PATH = 'img/empty.jpg';

	public function __construct(
		private DirectoryProvider $directoryProvider,
		private StorageDirProvider $storageDirProvider,
	) {
	}

	/**
	 * @return string|null path relative to the public folder, null when the person has no photo
	 */
	public function find(string $image): ?string
	{
		if ($image === '' || str_contains($image, '\\') || basename($image) !== $image) {
			return null;
		}

		foreach ([self::OLD_PHOTOS_DIR, $this->storageDirProvider->getUserImages()] as $directory) {
			$path = $directory . '/' . $image;
			if (is_file($this->directoryProvider->getRootDir() . '/www/' . $path)) {
				return $path;
			}
		}

		return null;
	}

	/**
	 * @return string path relative to the public folder, of the placeholder when the person has no photo
	 */
	public function findOrPlaceholder(string $image): string
	{
		return $this->find($image) ?? self::EMPTY_IMAGE_PATH;
	}
}
