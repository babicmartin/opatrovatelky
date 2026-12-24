<?php declare(strict_types=1);

namespace App\Model\Repository;

use App\Model\DTO\Translation\TranslationRow;
use App\Model\Table\TranslateTableMap;
use Nette\Database\Table\ActiveRow;

class TranslateRepository extends BaseRepository
{
	protected function getTableName(): string
	{
		return TranslateTableMap::TABLE_NAME;
	}

	/**
	 * The newest first.
	 *
	 * @return list<TranslationRow>
	 */
	public function findRows(): array
	{
		$rows = $this->findAll()
			->order(TranslateTableMap::COL_ID . ' DESC')
			->fetchAll();

		return array_map(static fn (ActiveRow $row): TranslationRow => new TranslationRow(
			id: (int) $row->{TranslateTableMap::COL_ID},
			slovak: (string) $row->{TranslateTableMap::COL_SLOVAK},
			german: (string) $row->{TranslateTableMap::COL_GERMAN},
		), array_values($rows));
	}
}
