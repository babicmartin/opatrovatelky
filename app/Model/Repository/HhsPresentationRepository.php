<?php declare(strict_types=1);

namespace App\Model\Repository;

use App\Model\DTO\Hhs\HhsPresentationData;
use App\Model\Enum\Turnus\TurnusStatus;
use App\Model\Table\SelectDrivingLicenceTableMap;
use App\Model\Table\SelectSmokerTableMap;
use DateTimeImmutable;
use DateTimeInterface;
use Nette\Database\Explorer;
use Nette\Database\Row;

final readonly class HhsPresentationRepository
{
	public function __construct(
		private BabysitterRepository $babysitters,
		private Explorer $database,
	) {
	}


	public function find(int $id, DateTimeImmutable $generatedAt): ?HhsPresentationData
	{
		$babysitter = $this->babysitters->find($id);
		if ($babysitter === null || !$babysitter->isBabysitter()) {
			return null;
		}

		return new HhsPresentationData(
			fullName: trim($babysitter->name . ' ' . $babysitter->surname),
			birthday: $babysitter->birthday?->format('d.m.Y') ?? '',
			city: $babysitter->city,
			phone: $babysitter->profilShowContact === 1 ? $babysitter->phone : '',
			availableFrom: $babysitter->hhsStartDate?->format('d.m.Y') ?? '',
			assessment: $babysitter->ratingAgency,
			imageFilename: $babysitter->image,
			smoker: $this->germanLabel(SelectSmokerTableMap::TABLE_NAME, $babysitter->smokerId),
			drivingLicence: $this->germanLabel(SelectDrivingLicenceTableMap::TABLE_NAME, $babysitter->drivingLicenceId),
			nightWork: match ($babysitter->hhsNightWork) {
				1 => 'Ja',
				0 => 'Nein',
				default => '',
			},
			height: (float) $babysitter->height > 0 ? $babysitter->height . ' cm' : '',
			weight: (float) $babysitter->weight > 0 ? $babysitter->weight . ' kg' : '',
			positions: $this->findPositions($id, $generatedAt),
			notes: (string) $babysitter->hhsAdditionalNotes,
			germanGrade: match ($babysitter->languageSkillId) {
				1, 2 => '2',
				3, 6 => '3',
				5 => '4',
				4 => '5',
				default => '',
			},
			otherLanguages: $babysitter->languageSkillsOther,
			monthlyCosts: $this->formatEuros($babysitter->hhsMonthlyCosts),
			travelCosts: $this->formatEuros($babysitter->hhsTravelCosts),
			holidayRate: (string) $babysitter->hhsHolidaySupplement,
			author: (string) $babysitter->hhsCreatedByName,
			contactPhone: (string) $babysitter->hhsContactPhone,
		);
	}


	private function germanLabel(string $table, int $id): string
	{
		return (string) ($this->database->table($table)->get($id)->german ?? '');
	}


	private function formatEuros(?float $amount): string
	{
		if ($amount === null) {
			return '';
		}

		return str_replace(',00 €', ' €', number_format($amount, 2, ',', '') . ' €');
	}


	/** @return list<array{period: string, country: string, city: string}> */
	private function findPositions(int $id, DateTimeImmutable $generatedAt): array
	{
		$rows = $this->database->query(
			'SELECT t.date_from, t.date_to, f.city, c.german AS country
			FROM sn_turnus t
			LEFT JOIN sn_families f ON f.id = t.family_id
			LEFT JOIN sn_country c ON c.id = f.state
			WHERE t.babysitter_id = ? AND t.deleted = 0 AND t.status = ?
				AND t.date_to > ? AND t.date_to <= ?
			ORDER BY t.date_to DESC, t.id DESC LIMIT 2',
			$id,
			TurnusStatus::FINISHED,
			'0001-01-01',
			$generatedAt->format('Y-m-d'),
		)->fetchAll();

		return array_map(static function (Row $row): array {
			$period = [];
			foreach ([$row->date_from, $row->date_to] as $date) {
				if ($date instanceof DateTimeInterface) {
					$period[] = $date->format('d.m.Y');
				}
			}

			return ['period' => implode(' – ', $period), 'country' => (string) $row->country, 'city' => (string) $row->city];
		}, $rows);
	}
}
