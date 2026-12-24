<?php declare(strict_types=1);

namespace App\Model\Repository;

use App\Model\Enum\Codelist\Codelist;
use Nette\Database\Explorer;

/**
 * Items of a <select> read from a codelist.
 */
final readonly class OptionRepository
{
	private const string ID_COLUMN = 'id';
	private const array EMPTY_OPTION = [0 => '---'];

	public function __construct(
		private Explorer $database,
	) {
	}

	/**
	 * @param bool $withEmpty starts with "---" (0), for a field that may stay unset
	 * @return array<int, string>
	 */
	public function findOptions(Codelist $codelist, bool $withEmpty = false): array
	{
		$options = $withEmpty ? self::EMPTY_OPTION : [];
		$labelColumn = $codelist->getLabelColumn();

		foreach ($this->database->table($codelist->getTable())->order($codelist->getOrder()) as $row) {
			$options[(int) $row->{self::ID_COLUMN}] = (string) $row->{$labelColumn};
		}

		return $options;
	}
}
