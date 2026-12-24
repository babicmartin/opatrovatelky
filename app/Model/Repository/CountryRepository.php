<?php declare(strict_types=1);

namespace App\Model\Repository;

use App\Model\DTO\Country\CountryDetail;
use App\Model\Table\CountryTableMap;
use Nette\Database\Table\ActiveRow;

class CountryRepository extends BaseRepository
{
	protected function getTableName(): string
	{
		return CountryTableMap::TABLE_NAME;
	}

	/**
	 * Active countries, the newest first.
	 *
	 * @return list<CountryDetail>
	 */
	public function findActive(): array
	{
		$rows = $this->findAll()
			->where(CountryTableMap::COL_ACTIVE, 1)
			->order(CountryTableMap::COL_ID . ' DESC')
			->fetchAll();

		return array_map($this->createDetail(...), array_values($rows));
	}

	/**
	 * An inactive country is found too.
	 */
	public function find(int $id): ?CountryDetail
	{
		$row = $this->getItem($id);

		return $row === null ? null : $this->createDetail($row);
	}

	public function createEmpty(): int
	{
		$row = $this->insert([
			CountryTableMap::COL_NAME => '',
			CountryTableMap::COL_GERMAN => '',
			CountryTableMap::COL_IMAGE => '',
			CountryTableMap::COL_ACTIVE => 1,
		]);

		if (!$row instanceof ActiveRow) {
			throw new \RuntimeException('Krajinu sa nepodarilo vytvoriť.');
		}

		return (int) $row->{CountryTableMap::COL_ID};
	}

	public function updateImage(int $id, string $image): void
	{
		$this->update($id, [
			CountryTableMap::COL_IMAGE => $image,
		]);
	}

	private function createDetail(ActiveRow $row): CountryDetail
	{
		return new CountryDetail(
			id: (int) $row->{CountryTableMap::COL_ID},
			name: (string) $row->{CountryTableMap::COL_NAME},
			german: (string) $row->{CountryTableMap::COL_GERMAN},
			image: (string) $row->{CountryTableMap::COL_IMAGE},
		);
	}
}
