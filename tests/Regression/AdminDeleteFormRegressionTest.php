<?php declare(strict_types=1);

namespace Tests\Regression;

use App\Model\Enum\UserRole\UserRole;
use App\Model\Table\ChangeLogTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\StatusFaTableMap;
use App\Model\Table\TurnusTableMap;
use Dom\HTMLDocument;
use Nette\Application\BadRequestException;
use Nette\Application\Responses\RedirectResponse;
use Nette\Application\Responses\TextResponse;
use Nette\Application\UI\Presenter;
use Nette\Utils\Json;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\ConfirmedFormWorkflowTrait;
use Tests\Support\PHPUnit\DatabaseTestCase;

final class AdminDeleteFormRegressionTest extends DatabaseTestCase
{
	use ConfirmedFormWorkflowTrait;

	/**
	 * The administrator deletes here, so the only actor without the permission is a guest: scenario 'signed out'.
	 * Which role may delete a family is covered by FamilyDeleteAccessContractTest; a turnus may be deleted by every role.
	 * The list of Admin:MissingRegistry was covered here too until it was disconnected on 2026-11-28;
	 * the delete of the team calendar is covered by MissingRegistryAccessContractTest.
	 *
	 * @return iterable<string, array{string, string}>
	 */
	public static function deleteRequests(): iterable
	{
		foreach (['Admin:Turnus', 'Admin:Family'] as $presenter) {
			foreach (['confirmed POST', 'legacy GET', 'form GET', 'cross-site POST', 'invalid token', 'signed out'] as $scenario) {
				yield $presenter . ' / ' . $scenario => [$presenter, $scenario];
			}
		}
	}

	#[DataProvider('deleteRequests')]
	public function testDeleteForm(string $presenter, string $scenario): void
	{
		$userId = $this->loginAs(UserRole::ADMIN);
		[$table, $deleted, $context, $formId, $create] = match ($presenter) {
			'Admin:Turnus' => [TurnusTableMap::TABLE_NAME, TurnusTableMap::COL_DELETED, 'turnus.update', 'frm-deleteTurnusForm', TestDatabase::createTurnus(...)],
			'Admin:Family' => [FamilyTableMap::TABLE_NAME, FamilyTableMap::COL_DELETED, 'family.shortInfo', 'frm-deleteFamilyForm', TestDatabase::createFamily(...)],
			default => self::fail('Unknown page ' . $presenter),
		};
		$controlId = $create();
		$id = $create();
		$params = ['action' => 'update', 'id' => $id];
		$legacy = [Presenter::SignalKey => 'delete', 'familyId' => $id];

		$rows = $this->getDatabase()->table($table);
		$target = $rows->get($id);
		$control = $rows->get($controlId);
		self::assertNotNull($target);
		self::assertNotNull($control);
		$targetBefore = $target->toArray();
		$controlBefore = $control->toArray();
		self::assertSame(0, (int) $targetBefore[$deleted]);
		$logs = $this->getDatabase()->table(ChangeLogTableMap::TABLE_NAME);
		$auditCount = $logs->count('*');
		$html = $this->renderPresenter($presenter, $params);
		self::assertStringNotContainsString('do=' . $legacy[Presenter::SignalKey], $html);
		$post = $this->readDeleteForm($html, $formId);
		$method = 'POST';

		switch ($scenario) {
			case 'legacy GET':
				$method = 'GET';
				$params += $legacy;
				$post = [];
				break;
			case 'form GET':
				$method = 'GET';
				$params += [Presenter::SignalKey => $post['_do']] + $post;
				$post = [];
				break;
			case 'invalid token':
				$post['_token_'] = 'invalid';
				break;
			case 'signed out':
				$this->logout();
				break;
		}

		try {
			$response = $this->runFormRequest($presenter, $method, $params, $post, sameSite: $scenario !== 'cross-site POST');
			if ($scenario === 'form GET') {
				self::assertInstanceOf(TextResponse::class, $response);
			} else {
				self::assertContains($scenario, ['confirmed POST', 'cross-site POST', 'signed out']);
				self::assertInstanceOf(RedirectResponse::class, $response);
				if ($scenario === 'signed out') {
					self::assertStringEndsWith('/login/', (string) parse_url($response->getUrl(), PHP_URL_PATH));
				}
			}
		} catch (BadRequestException $exception) {
			self::assertContains($scenario, ['legacy GET', 'invalid token']);
			self::assertSame(403, $exception->getCode());
		}

		self::assertEquals($controlBefore, $rows->get($controlId)?->toArray());
		if ($scenario !== 'confirmed POST') {
			self::assertEquals($targetBefore, $rows->get($id)?->toArray());
			self::assertSame($auditCount, $logs->count('*'));
			return;
		}

		self::assertEquals(array_replace($targetBefore, [$deleted => 1]), $rows->get($id)?->toArray());
		self::assertSame($auditCount + 1, $logs->count('*'));
		$log = $logs->order(ChangeLogTableMap::COL_ID . ' DESC')->fetch();
		self::assertNotNull($log);
		self::assertSame($context, $log->{ChangeLogTableMap::COL_CONTEXT});
		self::assertSame($table, $log->{ChangeLogTableMap::COL_ENTITY_TABLE});
		self::assertSame($id, (int) $log->{ChangeLogTableMap::COL_ENTITY_ID});
		self::assertSame($userId, (int) $log->{ChangeLogTableMap::COL_USER_ID});
		self::assertJsonStringEqualsJsonString('{"action":"deleted"}', (string) $log->{ChangeLogTableMap::COL_METADATA});

		try {
			$this->runFormRequest($presenter, 'POST', $params, $post);
			self::fail('The deleted row must no longer be available.');
		} catch (BadRequestException $exception) {
			self::assertSame(404, $exception->getCode());
		}
		self::assertSame($auditCount + 1, $logs->count('*'));
	}

	/** @return iterable<string, array{int, string, string}> */
	public static function turnusInvoices(): iterable
	{
		$question = 'Naozaj chcete odstrániť turnus?';
		foreach ([0 => 'without a status', 1 => 'status 1', 3 => 'status 3', 5 => 'status 5'] as $status => $name) {
			yield 'invoice ' . $name => [$status, 'PF-1', $question];
		}
		foreach ([2, 4, 6] as $status) {
			yield 'invoice status ' . $status => [$status, 'PF-1', 'Turnus má faktúru v stave Stav ' . $status . ', predfaktúra PF-1. ' . $question];
		}
		yield 'without a number' => [4, ' ', 'Turnus má faktúru v stave Stav 4, predfaktúra bez čísla. ' . $question];
		yield 'number with quotes and a tag' => [4, '"\');alert(1)</b>', 'Turnus má faktúru v stave Stav 4, predfaktúra "\');alert(1)</b>. ' . $question];
	}

	#[DataProvider('turnusInvoices')]
	public function testTurnusConfirmationNamesTheInvoiceThatWaitsForPayment(int $status, string $number, string $message): void
	{
		$this->loginAs(UserRole::DEALER_JUNIOR);
		foreach ([2, 3, 4, 5, 6] as $id) {
			TestDatabase::insert(StatusFaTableMap::TABLE_NAME, [StatusFaTableMap::COL_ID => $id, StatusFaTableMap::COL_STATUS => 'Stav ' . $id]);
		}
		$id = TestDatabase::createTurnus([TurnusTableMap::COL_INVOICE_STATUS => $status, TurnusTableMap::COL_PREINVOICE_NUMBER => $number]);

		$html = $this->renderPresenter('Admin:Turnus', ['action' => 'update', 'id' => $id]);

		$button = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8')->querySelector('#frm-deleteTurnusForm [name="delete"]');
		self::assertSame('return confirm(' . Json::encode($message) . ');', $button?->getAttribute('onclick'));
		// The question does not stop anybody from deleting.
		self::assertInstanceOf(RedirectResponse::class, $this->runFormRequest('Admin:Turnus', 'POST', ['action' => 'update', 'id' => $id], $this->readDeleteForm($html, 'frm-deleteTurnusForm')));
		self::assertSame(1, (int) $this->getDatabase()->table(TurnusTableMap::TABLE_NAME)->get($id)?->{TurnusTableMap::COL_DELETED});
	}

	protected function tearDown(): void
	{
		$this->logout();
		$this->getContainer()->removeService('http.request');
		parent::tearDown();
	}
}
