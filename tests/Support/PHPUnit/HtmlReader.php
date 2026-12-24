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

	protected function readLink(?Element $element): ?string
	{
		return $element?->querySelector('a')?->getAttribute('href');
	}

	/**
	 * @return array<string, string> controls of the form in the order of the page, without those Nette adds itself
	 */
	protected function readForm(Element $document, string $name): array
	{
		$form = $document->querySelector('form#frm-' . $name);
		self::assertNotNull($form, $name);

		$values = ['id' => (string) $form->querySelector('input[name=id]')?->getAttribute('value')];
		foreach ($this->findAll($form, 'input[type=text], input[type=date], input[type=tel], select, textarea') as $control) {
			$values[(string) $control->getAttribute('name')] = match (strtolower($control->localName)) {
				'select' => (string) $control->querySelector('option[selected]')?->getAttribute('value'),
				'textarea' => (string) $control->textContent,
				default => (string) $control->getAttribute('value'),
			};
		}

		return $values;
	}

	/**
	 * @return list<array{string, string|null}> label of the page and its address, null for the current one
	 */
	protected function readPages(Element $document): array
	{
		return array_map(
			fn (Element $page): array => [$this->text($page), $page->getAttribute('href')],
			$this->findAll($document, '.pagination .page-link'),
		);
	}
}
