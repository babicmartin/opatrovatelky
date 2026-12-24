<?php declare(strict_types=1);

namespace Tests\Support\PHPUnit;

use Dom\Element;
use Dom\HTMLDocument;

/**
 * Reads what the user sees from the rendered page: elements, their text and colour.
 *
 * Host class must use PresenterWorkflowTrait, which renders the page.
 */
trait HtmlReader
{
	/**
	 * @param array<string, mixed> $params
	 */
	protected function renderDocument(string $presenter, array $params = []): Element
	{
		$html = HTMLDocument::createFromString($this->renderPresenter($presenter, $params), LIBXML_NOERROR, 'UTF-8');
		self::assertNotNull($html->documentElement);

		return $html->documentElement;
	}

	/**
	 * @return list<Element>
	 */
	protected function findAll(Element $parent, string $selector): array
	{
		return array_values(iterator_to_array($parent->querySelectorAll($selector)));
	}

	protected function text(?Element $element): string
	{
		return trim((string) preg_replace('~\s+~u', ' ', (string) $element?->textContent));
	}

	protected function readColor(?Element $element): ?string
	{
		$style = (string) $element?->getAttribute('style');

		return preg_match('~(?:^|;)\s*background(?:-color)?:\s*([^;]+)~', $style, $match) === 1 ? trim($match[1]) : null;
	}
}
