<?php declare(strict_types=1);

namespace Tests\Unit\Model\Service\Turnus;

use App\Model\Service\Turnus\TurnusInvoicePaymentStatusService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PHPUnit\TestCase;

final class TurnusInvoicePaymentStatusServiceTest extends TestCase
{
	/**
	 * @return iterable<string, array{int, int, int, int, bool}>
	 */
	public static function turnuses(): iterable
	{
		foreach ([0, 1, 2, 4, 6] as $invoiceStatusId) {
			yield "invoice status $invoiceStatusId" => [$invoiceStatusId, 10, 1, 2, true];
		}
		foreach ([3, 5] as $invoiceStatusId) {
			yield "paid invoice, status $invoiceStatusId" => [$invoiceStatusId, 10, 1, 2, false];
		}
		yield 'turnus without a status' => [1, 0, 1, 2, false];
		yield 'cancelled turnus' => [1, 30, 1, 2, false];
		foreach ([21, 22, 23, 107, 111, 358] as $babysitterId) {
			yield "ignored babysitter $babysitterId" => [1, 10, $babysitterId, 2, false];
		}
		yield 'Austria' => [1, 10, 1, 3, true];
		yield 'Slovakia' => [1, 10, 1, 1, false];
		yield 'family without a country' => [1, 10, 1, 0, false];
	}

	#[DataProvider('turnuses')]
	public function testIsInvoiceUnpaid(int $invoiceStatusId, int $turnusStatusId, int $babysitterId, int $familyCountryId, bool $expected): void
	{
		self::assertSame($expected, (new TurnusInvoicePaymentStatusService())->isInvoiceUnpaid(
			invoiceStatusId: $invoiceStatusId,
			turnusStatusId: $turnusStatusId,
			babysitterId: $babysitterId,
			familyCountryId: $familyCountryId,
		));
	}
}
