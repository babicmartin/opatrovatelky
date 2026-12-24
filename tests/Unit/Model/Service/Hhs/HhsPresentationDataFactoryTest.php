<?php declare(strict_types=1);

namespace Tests\Unit\Model\Service\Hhs;

use App\Model\DTO\Babysitter\BabysitterDetail;
use App\Model\DTO\Hhs\HhsPresentationData;
use App\Model\Service\Hhs\HhsPresentationDataFactory;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Fixture\BabysitterPdfFixture;
use Tests\Support\PHPUnit\TestCase;

final class HhsPresentationDataFactoryTest extends TestCase
{
	public function testFilledProfile(): void
	{
		$positions = [['period' => '01.03.2026 – 14.03.2026', 'country' => 'Österreich', 'city' => 'Wien']];
		$babysitter = $this->babysitter([
			'image' => 'anna.jpg',
			'height' => '168',
			'weight' => '64.5',
			'profilShowContact' => 1,
			'hhsStartDate' => new DateTimeImmutable('2026-09-23'),
			'hhsNightWork' => 1,
			'hhsAdditionalNotes' => 'Poznámka',
			'hhsMonthlyCosts' => 3500.0,
			'hhsTravelCosts' => 1234.5,
			'hhsHolidaySupplement' => '75%/Tag',
			'hhsCreatedByName' => 'Autor',
			'hhsContactPhone' => '+421 900 111 222',
		]);

		self::assertEquals(new HhsPresentationData(
			fullName: 'Anna Musterfrau',
			birthday: '12.04.1985',
			city: 'Bratislava',
			phone: '+421900000000',
			availableFrom: '23.09.2026',
			assessment: 'Sehr zuverlaessig.',
			imageFilename: 'anna.jpg',
			smoker: 'Nichtraucher',
			drivingLicence: 'Klasse B',
			nightWork: 'Ja',
			height: '168 cm',
			weight: '64.5 kg',
			positions: $positions,
			notes: 'Poznámka',
			germanGrade: '2',
			otherLanguages: 'Englisch A2',
			monthlyCosts: '3500 €',
			travelCosts: '1234,50 €',
			holidayRate: '75%/Tag',
			author: 'Autor',
			contactPhone: '+421 900 111 222',
		), (new HhsPresentationDataFactory())->create($babysitter, 'Nichtraucher', 'Klasse B', $positions));
	}

	public function testUnfilledProfileGivesEmptyTexts(): void
	{
		$data = $this->create([
			'name' => 'Anna',
			'surname' => '',
			'birthday' => null,
			'height' => '',
			'weight' => '0',
			'languageSkillId' => 0,
		]);

		self::assertSame('Anna', $data->fullName);
		foreach ([
			$data->birthday, $data->availableFrom, $data->nightWork, $data->height, $data->weight, $data->notes,
			$data->germanGrade, $data->monthlyCosts, $data->travelCosts, $data->holidayRate, $data->author, $data->contactPhone,
		] as $value) {
			self::assertSame('', $value);
		}
	}

	/**
	 * An unfilled answer or amount is not a "no" or a zero.
	 */
	public function testNoAndZeroAreShown(): void
	{
		$data = $this->create(['hhsNightWork' => 0, 'hhsMonthlyCosts' => 0.0]);

		self::assertSame('Nein', $data->nightWork);
		self::assertSame('0 €', $data->monthlyCosts);
	}

	#[DataProvider('contactChoices')]
	public function testPhoneIsHandedOverOnlyWithTheConsent(int $profilShowContact, string $expected): void
	{
		self::assertSame($expected, $this->create(['profilShowContact' => $profilShowContact])->phone);
	}

	/**
	 * @return iterable<string, array{int, string}>
	 */
	public static function contactChoices(): iterable
	{
		yield 'shown' => [1, '+421900000000'];
		yield 'not filled in' => [0, ''];
		yield 'hidden' => [2, ''];
	}

	#[DataProvider('grades')]
	public function testLanguageLevelBecomesAGrade(int $languageSkillId, string $expected): void
	{
		self::assertSame($expected, $this->create(['languageSkillId' => $languageSkillId])->germanGrade);
	}

	/**
	 * @return iterable<int, array{int, string}>
	 */
	public static function grades(): iterable
	{
		foreach ([0 => '', 1 => '2', 2 => '2', 3 => '3', 4 => '5', 5 => '4', 6 => '3', 99 => ''] as $id => $grade) {
			yield [$id, $grade];
		}
	}

	/**
	 * @param array<string, mixed> $changes
	 */
	private function create(array $changes): HhsPresentationData
	{
		return (new HhsPresentationDataFactory())->create($this->babysitter($changes), '', '', []);
	}

	/**
	 * @param array<string, mixed> $changes
	 */
	private function babysitter(array $changes): BabysitterDetail
	{
		return new BabysitterDetail(...[...get_object_vars(BabysitterPdfFixture::data()->babysitter), ...$changes]);
	}
}
