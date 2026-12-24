<?php declare(strict_types=1);

namespace App\UI\Admin\Control\Turnus\UnpaidInvoicesWidget;

use App\Model\Query\Turnus\UnpaidInvoiceQuery;
use Nette\Application\UI\Control;

class UnpaidInvoicesWidgetControl extends Control
{
	public function __construct(
		private readonly UnpaidInvoiceQuery $unpaidInvoiceQuery,
	) {
	}

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/templates/UnpaidInvoicesWidgetControl.latte');
		$template->unpaidInvoices = $this->unpaidInvoiceQuery->find();
		$template->render();
	}
}
