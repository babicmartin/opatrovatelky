<?php declare(strict_types=1);

namespace Tests\Integration\Service;

use App\Model\Service\Hhs\HhsPresentationService;
use App\Model\Service\Pdf\BabysitterPdfService;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\TranslateTableMap;
use Nette\Utils\FileSystem;
use Nette\Utils\Image;
use Nette\Utils\ImageColor;
use Nette\Utils\ImageType;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;
use ZipArchive;

/**
 * Old photos of babysitters and of users have the same names (`2.jpg`). The files sent to a client
 * must contain the babysitter (green here), never the colleague with the same number (red).
 */
final class BabysitterPhotoExportTest extends DatabaseTestCase
{
	private int $id;

	/** @var list<string> */
	private array $files = [];

	private string $babysitterPhoto;

	private string $userPhoto;

	protected function setUp(): void
	{
		parent::setUp();
		$name = 'export-test-' . bin2hex(random_bytes(6)) . '.jpg';
		$this->babysitterPhoto = $this->createPhoto('img/opatrovatelka/' . $name, ImageColor::rgb(0, 200, 0));
		$this->userPhoto = $this->createPhoto('img/users/' . $name, ImageColor::rgb(200, 0, 0));
		$this->id = TestDatabase::createBabysitter([
			OpatrovatelkaTableMap::COL_ID => random_int(1_000_000, 1_000_000_000),
			OpatrovatelkaTableMap::COL_IMAGE => $name,
		]);
	}

	protected function tearDown(): void
	{
		foreach ($this->files as $file) {
			FileSystem::delete($file);
		}
		parent::tearDown();
	}

	public function testPdfContainsThePhotoOfTheBabysitter(): void
	{
		foreach (range(1, 28) as $id) {
			TestDatabase::insert(TranslateTableMap::TABLE_NAME, [
				TranslateTableMap::COL_ID => $id,
				TranslateTableMap::COL_SLOVAK => 'SK-' . $id,
				TranslateTableMap::COL_GERMAN => 'DE-' . $id,
			]);
		}
		$service = $this->getContainer()->getByType(BabysitterPdfService::class);
		$this->files[] = $path = $service->getAbsolutePath($this->id);

		$service->generate($this->id);

		// mPDF stores a JPEG as it is
		$pdf = FileSystem::read($path);
		self::assertTrue(str_contains($pdf, $this->babysitterPhoto), 'The PDF must contain the photo of the babysitter.');
		self::assertFalse(str_contains($pdf, $this->userPhoto), 'The PDF must not contain the photo of the user.');
	}

	public function testHhsPresentationContainsThePhotoOfTheBabysitter(): void
	{
		$service = $this->getContainer()->getByType(HhsPresentationService::class);
		$this->files[] = $service->getAbsolutePath($this->id);

		$zip = new ZipArchive;
		self::assertTrue($zip->open($service->generate($this->id)) === true);
		$photo = $zip->getFromName('ppt/media/hhs-profile.jpeg');
		$zip->close();

		self::assertIsString($photo);
		$image = Image::fromString($photo);
		$color = $image->colorsForIndex((int) $image->colorAt(intdiv($image->getWidth(), 2), intdiv($image->getHeight(), 2)));
		self::assertGreaterThan(150, $color['green']);
		self::assertLessThan(50, $color['red']);
	}

	private function createPhoto(string $relativePath, ImageColor $color): string
	{
		$path = dirname(__DIR__, 3) . '/www/' . $relativePath;
		$contents = Image::fromBlank(40, 40, $color)->toString(ImageType::JPEG);
		FileSystem::write($path, $contents);
		$this->files[] = $path;

		return $contents;
	}
}
