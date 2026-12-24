<?php declare(strict_types=1);

namespace App\Model\Query;

use DateTimeInterface;
use Nette\Database\SqlLiteral;

/**
 * Collects WHERE conditions joined by AND together with their parameters.
 * Columns come from TableMap constants, values always go through a placeholder.
 */
final class SqlConditions
{
	/** @var list<literal-string> */
	private array $conditions = [];

	/** @var list<mixed> */
	private array $params = [];

	/**
	 * @param literal-string $condition
	 */
	public function add(string $condition, mixed ...$params): static
	{
		$this->conditions[] = $condition;
		$this->params = [...$this->params, ...array_values($params)];

		return $this;
	}

	/**
	 * Adds nothing when the filter is not set (null or an empty string).
	 *
	 * @param literal-string $column
	 */
	public function equalIfSet(string $column, int|string|null $value): static
	{
		return $value === null || $value === '' ? $this : $this->add($column . ' = ?', $value);
	}

	/**
	 * @param literal-string $column
	 */
	public function startsWithIfSet(string $column, ?string $prefix): static
	{
		return $prefix === null || $prefix === '' ? $this : $this->add($column . ' LIKE ?', $prefix . '%');
	}

	/**
	 * Any of the columns contains the text.
	 *
	 * @param non-empty-list<literal-string> $columns
	 */
	public function containsIfSet(array $columns, ?string $text): static
	{
		return $text === null || $text === '' ? $this : $this->add(
			'(' . implode(' OR ', array_map(static fn (string $column): string => $column . ' LIKE ?', $columns)) . ')',
			...array_fill(0, count($columns), '%' . $text . '%'),
		);
	}

	/**
	 * Both days are included, whatever the time in the column.
	 *
	 * @param literal-string $column
	 */
	public function betweenDaysIfSet(string $column, ?DateTimeInterface $from, ?DateTimeInterface $to): static
	{
		if ($from !== null) {
			$this->add($column . ' >= ?', $from->format('Y-m-d 00:00:00'));
		}
		if ($to !== null) {
			$this->add($column . ' <= ?', $to->format('Y-m-d 23:59:59'));
		}

		return $this;
	}

	public function toLiteral(): SqlLiteral
	{
		return new SqlLiteral($this->conditions === [] ? '1 = 1' : implode(' AND ', $this->conditions), $this->params);
	}
}
