<?php declare(strict_types=1);

namespace Tests\E2E;

use App\Model\Enum\UserRole\UserRole;
use App\Model\Table\UserTableMap;
use Dom\HTMLDocument;
use Nette\Neon\Neon;
use Psr\Http\Message\ResponseInterface;
use Tests\Support\Database\TestDatabase;
use Tests\Support\Http\TestWebClient;
use Tests\Support\PHPUnit\DatabaseTestCase;

final class SecurityHeadersHttpTest extends DatabaseTestCase
{
	private TestWebClient $web;


	protected function setUp(): void
	{
		parent::setUp();
		TestDatabase::createUser([UserTableMap::COL_PERMISSION => UserRole::CEO->getPermissionId()]);
		$this->web = new TestWebClient();
	}


	protected function tearDown(): void
	{
		if (isset($this->web)) {
			$this->web->stop();
		}
		parent::tearDown();
	}


	public function testLoginPageAndAdministrationSendTheSecurityHeaders(): void
	{
		$this->assertSecurityHeaders($this->web->get('/login/'));

		self::assertSame(303, $this->web->login('test.user@example.test', 'secret123!')->getStatusCode());
		$this->assertSecurityHeaders($this->web->get('/change-log'));
	}


	public function testProductionTellsTheBrowserToUseHttpsOnly(): void
	{
		$config = Neon::decodeFile(dirname(__DIR__, 2) . '/config/production/setup.neon');

		self::assertSame('max-age=31536000', $config['http']['headers']['Strict-Transport-Security'] ?? null);
	}


	private function assertSecurityHeaders(ResponseInterface $response): void
	{
		self::assertSame(200, $response->getStatusCode());
		self::assertStringNotContainsString('Nette', $response->getHeaderLine('X-Powered-By'));
		self::assertSame('DENY', $response->getHeaderLine('X-Frame-Options'));

		$policy = $this->readPolicy($response);
		self::assertSame(["'self'"], $policy['default-src'] ?? null);
		self::assertSame(["'self'"], $policy['connect-src'] ?? null);
		self::assertSame(["'self'"], $policy['form-action'] ?? null);
		self::assertSame(["'none'"], $policy['object-src'] ?? null);
		self::assertSame(["'none'"], $policy['base-uri'] ?? null);
		self::assertSame(["'none'"], $policy['frame-ancestors'] ?? null);

		// A foreign server used by the page but missing in the policy would be blocked by the browser.
		$html = HTMLDocument::createFromString((string) $response->getBody(), LIBXML_NOERROR, 'UTF-8');
		foreach (['script-src' => ['script[src]', 'src'], 'style-src' => ['link[rel=stylesheet]', 'href']] as $directive => [$selector, $attribute]) {
			$sources = $policy[$directive] ?? [];
			self::assertNotContains('*', $sources);
			self::assertNotContains("'unsafe-eval'", $sources);
			foreach ($html->querySelectorAll($selector) as $element) {
				$url = $element->getAttribute($attribute) ?? '';
				if (preg_match('~^https?://[^/]+~', $url, $matches)) {
					self::assertContains($matches[0], $sources, $directive . ' does not allow ' . $url);
				}
			}
		}
	}


	/** @return array<string, list<string>> */
	private function readPolicy(ResponseInterface $response): array
	{
		$policy = [];
		foreach (explode(';', $response->getHeaderLine('Content-Security-Policy')) as $directive) {
			$parts = preg_split('~\s+~', trim($directive), -1, PREG_SPLIT_NO_EMPTY);
			if (is_array($parts) && $parts !== []) {
				$policy[array_shift($parts)] = $parts;
			}
		}

		return $policy;
	}
}
