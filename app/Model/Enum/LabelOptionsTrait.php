<?php declare(strict_types=1);

namespace App\Model\Enum;

/**
 * Items for <select>. The host is a backed enum with label().
 */
trait LabelOptionsTrait
{
	/**
	 * @return array<string, string> value => label
	 */
	public static function options(): array
	{
		$options = [];
		foreach (self::cases() as $case) {
			$options[$case->value] = $case->label();
		}

		return $options;
	}
}
