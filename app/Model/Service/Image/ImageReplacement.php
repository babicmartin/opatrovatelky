<?php declare(strict_types=1);

namespace App\Model\Service\Image;

/**
 * Whose image is being replaced and where it is stored. Paths are relative to the public folder.
 */
final readonly class ImageReplacement
{
	/**
	 * @param string $context context of the change log, for example `babysitter.image`
	 * @param string $directory folder for the new file
	 * @param string $filePrefix start of the new file name, for example `babysitter-5`
	 * @param string|null $currentPath the file used so far, null when the record has none
	 */
	public function __construct(
		public string $context,
		public string $entityTable,
		public int $entityId,
		public string $directory,
		public string $filePrefix,
		public ?string $currentPath,
	) {
	}
}
