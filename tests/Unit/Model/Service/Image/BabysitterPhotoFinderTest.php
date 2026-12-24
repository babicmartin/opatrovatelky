<?php declare(strict_types=1);

namespace Tests\Unit\Model\Service\Image;

use App\Model\DataProvider\Directory\DirectoryProvider;
use App\Model\DataProvider\Directory\StorageDirProvider;
use App\Model\Service\Image\BabysitterPhotoFinder;
use Nette\Utils\FileSystem;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PHPUnit\TestCase;

final class BabysitterPhotoFinderTest extends TestCase
{
	private string $root;
	private BabysitterPhotoFinder $finder;

	protected function setUp(): void
	{
		parent::setUp();
		$this->root = sys_get_temp_dir() . '/photo-finder-' . bin2hex(random_bytes(6));
		FileSystem::write($this->root . '/www/img/opatrovatelka/2.jpg', 'babysitter 2');
		FileSystem::write($this->root . '/www/img/users/2.jpg', 'user 2');
		FileSystem::write($this->root . '/www/img/users/babysitter-7-abc.jpg', 'babysitter 7');
		FileSystem::write($this->root . '/secret.jpg', 'outside');
		$this->finder = new BabysitterPhotoFinder(
			new DirectoryProvider('', '', '', $this->root, ''),
			new StorageDirProvider(
				userImages: 'img/users',
				userImagesEmpty: 'img/users/empty.jpg',
				countryImages: 'img/country',
				documents: '',
				privateDocuments: '',
				privateVideos: '',
				replacedImages: '',
				documentTypeImages: '',
				babysitterPdf: '',
			),
		);
	}

	protected function tearDown(): void
	{
		FileSystem::delete($this->root);
		parent::tearDown();
	}

	/** @return array<string, array{string, ?string}> */
	public static function images(): array
	{
		return [
			'the same name as the photo of a user' => ['2.jpg', 'img/opatrovatelka/2.jpg'],
			'photo uploaded in this application' => ['babysitter-7-abc.jpg', 'img/users/babysitter-7-abc.jpg'],
			'no photo' => ['', null],
			'missing file' => ['3.jpg', null],
			'path outside the folder' => ['../../../secret.jpg', null],
			'Windows path outside the folder' => ['..\\..\\..\\secret.jpg', null],
		];
	}

	#[DataProvider('images')]
	public function testFind(string $image, ?string $expected): void
	{
		self::assertSame($expected, $this->finder->find($image));
		self::assertSame($expected ?? 'img/empty.jpg', $this->finder->findOrPlaceholder($image));
	}
}
