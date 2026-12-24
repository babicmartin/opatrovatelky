<?php declare(strict_types=1);

namespace App\UI\Admin;

/**
 * Reads the filter of a log from its address.
 */
trait AuditFilterPresenterTrait
{
	/**
	 * What the form shows again after it is sent. Anything but a text (`?q[]=x`) counts as not set.
	 *
	 * @return array<string, string> name => text; '' when the filter is not set
	 */
	private function readFilterTexts(string ...$names): array
	{
		$texts = [];
		foreach ($names as $name) {
			$value = $this->getHttpRequest()->getQuery($name);
			$texts[$name] = is_string($value) ? trim($value) : '';
		}

		return $texts;
	}

	/**
	 * @param array<string, string> $texts
	 * @return array<string, string> only the filters that are set
	 */
	private function removeEmptyFilters(array $texts): array
	{
		return array_filter($texts, static fn (string $text): bool => $text !== '');
	}

	private function parseUserId(string $text): ?int
	{
		return ctype_digit($text) ? (int) $text : null;
	}
}
