<?php declare(strict_types=1);

namespace Tests\Unit\Model\Security;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\Support\PHPUnit\TestCase;

/**
 * A script from a foreign server runs in the signed-in CRM. `integrity` makes the browser refuse a changed file (SEC-026).
 */
final class ExternalAssetIntegrityTest extends TestCase
{
	public function testEveryForeignScriptAndStylesheetIsPinnedByIntegrity(): void
	{
		$found = 0;
		$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
			dirname(__DIR__, 4) . '/app/UI',
			FilesystemIterator::SKIP_DOTS,
		));

		foreach ($files as $file) {
			if (!$file instanceof SplFileInfo || $file->getExtension() !== 'latte') {
				continue;
			}

			$source = (string) file_get_contents($file->getPathname());
			preg_match_all('~<(?:script|link)\b[^>]*\b(?:src|href)=["\']?(?:https?:)?//[^>]*>~i', $source, $tags);
			foreach ($tags[0] as $tag) {
				$found++;
				$message = $file->getPathname() . ': ' . $tag;
				self::assertMatchesRegularExpression('~\bintegrity="sha(?:256|384|512)-[A-Za-z0-9+/]+=*"~', $tag, $message);
				self::assertMatchesRegularExpression('~\bcrossorigin="anonymous"~', $tag, $message);
				self::assertDoesNotMatchRegularExpression('~\btype="module"~', $tag, $message . ' (integrity does not cover the files a module imports, keep it in www/assets/vendor)');
			}
		}

		self::assertGreaterThan(0, $found, 'No foreign file was found; the scan is broken.');
	}
}
