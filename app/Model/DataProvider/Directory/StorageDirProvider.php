<?php declare(strict_types=1);

namespace App\Model\DataProvider\Directory;

final readonly class StorageDirProvider
{
	public function __construct(
		private string $userImages,
		private string $userImagesEmpty,
		private string $countryImages,
		private string $documents,
		private string $privateDocuments,
		private string $privateVideos,
		private string $replacedImages,
		private string $documentTypeImages,
		private string $babysitterPdf,
	) {
	}

	public function getUserImages(): string
	{
		return $this->userImages;
	}

	public function getUserImagesEmpty(): string
	{
		return $this->userImagesEmpty;
	}

	public function getCountryImages(): string
	{
		return $this->countryImages;
	}

	public function getDocuments(): string
	{
		return $this->documents;
	}

	public function getPrivateDocuments(): string
	{
		return $this->privateDocuments;
	}

	public function getPrivateVideos(): string
	{
		return $this->privateVideos;
	}

	/** Images replaced by a new one, kept outside the public folder for a limited time. */
	public function getReplacedImages(): string
	{
		return $this->replacedImages;
	}

	public function getDocumentTypeImages(): string
	{
		return $this->documentTypeImages;
	}

	public function getBabysitterPdf(): string
	{
		return $this->babysitterPdf;
	}
}
