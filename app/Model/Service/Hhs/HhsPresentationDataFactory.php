<?php declare(strict_types=1);

namespace App\Model\Service\Hhs;

use App\Model\DTO\Babysitter\BabysitterDetail;
use App\Model\DTO\Hhs\HhsPresentationData;

/**
 * Turns the stored profile into the German texts of the HHS presentation. An unfilled value is an empty text.
 */
final readonly class HhsPresentationDataFactory
{
	/**
	 * @param string $smoker German label
	 * @param string $drivingLicence German label
	 * @param list<array{period: string, country: string, city: string}> $positions
	 */
	public function create(
		BabysitterDetail $babysitter,
		string $smoker,
		string $drivingLicence,
		array $positions,
	): HhsPresentationData {
		return new HhsPresentationData(
			fullName: trim($babysitter->name . ' ' . $babysitter->surname),
			birthday: $babysitter->birthday?->format('d.m.Y') ?? '',
			city: $babysitter->city,
			phone: $babysitter->profilShowContact === 1 ? $babysitter->phone : '',
			availableFrom: $babysitter->hhsStartDate?->format('d.m.Y') ?? '',
			assessment: $babysitter->ratingAgency,
			imageFilename: $babysitter->image,
			smoker: $smoker,
			drivingLicence: $drivingLicence,
			nightWork: match ($babysitter->hhsNightWork) {
				1 => 'Ja',
				0 => 'Nein',
				default => '',
			},
			height: $this->formatMeasure($babysitter->height, 'cm'),
			weight: $this->formatMeasure($babysitter->weight, 'kg'),
			positions: $positions,
			notes: (string) $babysitter->hhsAdditionalNotes,
			germanGrade: $this->convertToGrade($babysitter->languageSkillId),
			otherLanguages: $babysitter->languageSkillsOther,
			monthlyCosts: $this->formatEuros($babysitter->hhsMonthlyCosts),
			travelCosts: $this->formatEuros($babysitter->hhsTravelCosts),
			holidayRate: (string) $babysitter->hhsHolidaySupplement,
			author: (string) $babysitter->hhsCreatedByName,
			contactPhone: (string) $babysitter->hhsContactPhone,
		);
	}

	private function formatMeasure(string $value, string $unit): string
	{
		return (float) $value > 0 ? $value . ' ' . $unit : '';
	}

	private function formatEuros(?float $amount): string
	{
		if ($amount === null) {
			return '';
		}

		return str_replace(',00 €', ' €', number_format($amount, 2, ',', '') . ' €');
	}

	/**
	 * Level of German from the codelist as the grade used by HHS.
	 */
	private function convertToGrade(int $languageSkillId): string
	{
		return match ($languageSkillId) {
			1, 2 => '2',
			3, 6 => '3',
			5 => '4',
			4 => '5',
			default => '',
		};
	}
}
