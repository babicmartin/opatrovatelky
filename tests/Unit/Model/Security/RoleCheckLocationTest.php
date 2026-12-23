<?php declare(strict_types=1);

namespace Tests\Unit\Model\Security;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\Support\PHPUnit\TestCase;

/**
 * The rights of a role are written only in AuthorizatorFactory::ROLE_RESOURCES. A check of the role's name
 * elsewhere would not follow a change of that table and AuthorizatorFactoryTest would not see it.
 */
final class RoleCheckLocationTest extends TestCase
{
	public function testNothingInTheApplicationAsksForARoleByName(): void
	{
		$scanned = 0;
		$found = [];
		$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
			dirname(__DIR__, 4) . '/app',
			FilesystemIterator::SKIP_DOTS,
		));

		foreach ($files as $file) {
			if (!$file instanceof SplFileInfo || !in_array($file->getExtension(), ['php', 'latte'], true)) {
				continue;
			}

			$scanned++;
			if (str_contains((string) file_get_contents($file->getPathname()), 'isInRole(')) {
				$found[] = $file->getPathname();
			}
		}

		self::assertGreaterThan(0, $scanned, 'No file was scanned; the test is broken.');
		self::assertSame([], $found, 'Add a Resource to AuthorizatorFactory::ROLE_RESOURCES and ask isAllowed().');
	}
}
