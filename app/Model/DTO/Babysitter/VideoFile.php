<?php declare(strict_types=1);

namespace App\Model\DTO\Babysitter;

/**
 * Stored file of a video.
 */
final readonly class VideoFile
{
	/**
	 * @param string $originalName name the user uploaded it under
	 * @param string $storedName name on the disk
	 */
	public function __construct(
		public string $originalName,
		public string $storedName,
		public string $extension,
		public string $mimeType,
		public int $sizeBytes,
		public ?int $durationSeconds,
		public string $checksumSha256,
	) {
	}
}
