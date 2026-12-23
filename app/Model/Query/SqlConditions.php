<?php declare(strict_types=1);

namespace App\Model\Query;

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

	public function toLiteral(): SqlLiteral
	{
		return new SqlLiteral($this->conditions === [] ? '1 = 1' : implode(' AND ', $this->conditions), $this->params);
	}
}
