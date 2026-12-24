<?php declare(strict_types=1);

namespace Tests\Smoke;

use App\Model\Enum\UserRole\UserRole;
use App\Model\Table\CountryTableMap;
use App\Model\Table\TranslateTableMap;
use Dom\Element;
use Nette\Application\BadRequestException;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;
use Tests\Support\PHPUnit\HtmlReader;
use Tests\Support\PHPUnit\PresenterWorkflowTrait;

/**
 * Renders the countries and the translations of the profile with real rows.
 * PHPStan does not check names used in Latte, so a renamed property shows up only here.
 */
final class CountryRenderSmokeTest extends DatabaseTestCase
{
	use HtmlReader;
	use PresenterWorkflowTrait;

	protected function setUp(): void
	{
		parent::setUp();

		$this->loginAs(UserRole::ADMIN);
	}

	protected function tearDown(): void
	{
		$this->logout();

		parent::tearDown();
	}

	public function testActiveCountriesTheNewestFirst(): void
	{
		$id = TestDatabase::createCountry([CountryTableMap::COL_NAME => 'Bosna & Hercegovina', CountryTableMap::COL_IMAGE => 'ba.svg']);
		TestDatabase::createCountry([CountryTableMap::COL_NAME => 'Neaktívna', CountryTableMap::COL_ACTIVE => 0]);

		$rows = array_map(fn (Element $row): array => [
			...array_slice(array_map($this->text(...), $this->findAll($row, 'td')), 0, 2),
			$row->querySelector('img')?->getAttribute('src'),
			$row->querySelector('a')?->getAttribute('href'),
		], $this->findAll($this->renderDocument('Admin:Country'), 'table tbody tr'));

		self::assertSame([
			['1.', 'Bosna & Hercegovina', '/img/country/ba.svg', '/country/update/' . $id],
			['2.', 'Nemecko', null, '/country/update/2'],
			['3.', 'Slovensko', null, '/country/update/1'],
		], $rows);
	}

	public function testDetailFillsTheForm(): void
	{
		$id = TestDatabase::createCountry([
			CountryTableMap::COL_NAME => 'Bosna & Hercegovina',
			CountryTableMap::COL_GERMAN => 'Bosnien',
			CountryTableMap::COL_IMAGE => 'ba.svg',
		]);

		self::assertSame([(string) $id, 'Bosna & Hercegovina', 'Bosnien', '/img/country/ba.svg'], $this->readDetail($id));
		self::assertSame(['1', 'Slovensko', 'Slowakei', null], $this->readDetail(1));
	}

	public function testUnknownCountryIsNotFound(): void
	{
		$this->expectException(BadRequestException::class);
		$this->expectExceptionCode(404);

		$this->runPresenter('Admin:Country', ['action' => 'update', 'id' => 999_999]);
	}

	public function testTranslationsTheNewestFirst(): void
	{
		$firstId = TestDatabase::insert(TranslateTableMap::TABLE_NAME, [
			TranslateTableMap::COL_SLOVAK => 'Dobrý deň & ahoj',
			TranslateTableMap::COL_GERMAN => 'Guten Tag & "hallo"',
		]);
		$secondId = TestDatabase::insert(TranslateTableMap::TABLE_NAME, [
			TranslateTableMap::COL_SLOVAK => 'Ďakujem',
			TranslateTableMap::COL_GERMAN => '',
		]);

		$forms = array_map(fn (Element $form): array => [
			$form->getAttribute('id'),
			(string) $form->querySelector('input[name=id]')?->getAttribute('value'),
			$this->text($form->querySelector('label')),
			(string) $form->querySelector('input[name=german]')?->getAttribute('value'),
		], $this->findAll($this->renderDocument('Admin:Translation'), 'form.translation-update-form'));

		self::assertSame([
			['frm-translationForm-' . $secondId, (string) $secondId, 'Ďakujem', ''],
			['frm-translationForm-' . $firstId, (string) $firstId, 'Dobrý deň & ahoj', 'Guten Tag & "hallo"'],
		], $forms);
	}

	/**
	 * @return list<string|null> ID, name, translation, flag
	 */
	private function readDetail(int $id): array
	{
		$document = $this->renderDocument('Admin:Country', ['action' => 'update', 'id' => $id]);
		$form = $document->querySelector('form.country-update-form');
		self::assertNotNull($form);

		return [
			(string) $form->querySelector('input[name=id]')?->getAttribute('value'),
			(string) $form->querySelector('input[name=name]')?->getAttribute('value'),
			(string) $form->querySelector('input[name=german]')?->getAttribute('value'),
			$document->querySelector('img.rectangle')?->getAttribute('src'),
		];
	}
}
