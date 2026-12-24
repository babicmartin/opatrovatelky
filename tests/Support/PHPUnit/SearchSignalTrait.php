<?php declare(strict_types=1);

namespace Tests\Support\PHPUnit;

use Nette\Application\IPresenterFactory;
use Nette\Application\Request as ApplicationRequest;
use Nette\Application\Responses\JsonResponse;
use Nette\Application\UI\Presenter;
use Nette\Http\Helpers;
use Nette\Http\IResponse;
use Nette\Http\Request as HttpRequest;
use Nette\Http\UrlScript;

/**
 * Sends the signal of the shared Search component the way the browser does.
 *
 * Host class must provide getContainer(): Nette\DI\Container (see ContainerTestCase) and call
 * removeSearchRequest() in tearDown().
 */
trait SearchSignalTrait
{
	/**
	 * @return array<string, mixed> decoded JSON
	 */
	protected function dispatchSearch(
		?int $type,
		string $term,
		string $presenterName = 'Admin:Home',
		string $signal = 'search-search',
	): array {
		$container = $this->getContainer();
		$container->removeService('http.request');
		$container->addService('http.request', new HttpRequest(
			new UrlScript('https://opatrovatelky.local/'),
			[],
			[],
			[Helpers::StrictCookieName => '1'],
			['X-Requested-With' => 'XMLHttpRequest'],
			'GET',
		));
		$container->getByType(IResponse::class)->setCode(IResponse::S200_OK);

		$presenter = $container->getByType(IPresenterFactory::class)->createPresenter($presenterName);
		self::assertInstanceOf(Presenter::class, $presenter);
		$presenter->autoCanonicalize = false;

		$response = $presenter->run(new ApplicationRequest($presenterName, 'GET', [
			'action' => 'default',
			Presenter::SignalKey => $signal,
			'search-type' => $type,
			'search-term' => $term,
		]));

		self::assertInstanceOf(JsonResponse::class, $response);
		$payload = $response->getPayload();
		self::assertIsArray($payload);

		return $payload;
	}

	protected function removeSearchRequest(): void
	{
		$this->getContainer()->removeService('http.request');
	}
}
