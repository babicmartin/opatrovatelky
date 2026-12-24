<?php declare(strict_types=1);

namespace App\Model\DTO\Pdf;

use App\Model\DTO\Babysitter\BabysitterDetail;

final readonly class BabysitterPdfData
{
	/**
	 * @param list<array{id:int,german:string}> $diseases
	 * @param list<int> $selectedDiseaseIds
	 * @param array<int, array{slovak:string,german:string}> $translations indexed by translation row id
	 */
	public function __construct(
		public BabysitterDetail $babysitter,
		public string $countryName,
		public string $smokerGerman,
		public string $allergyGerman,
		public string $driverLicenceGerman,
		public string $readyDriveGerman,
		public string $educationGerman,
		public string $courseGerman,
		public string $languageGerman,
		public int $languageStars,
		public array $diseases,
		public array $selectedDiseaseIds,
		public array $translations,
	) {
	}
}
