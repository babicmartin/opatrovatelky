<?php declare(strict_types=1);

namespace App\UI\Admin\MissingRegistry;

use App\Model\Enum\Acl\Resource;
use App\UI\Admin\AdminPresenter;
use App\UI\Admin\Control\MissingRegistry\MissingCalendar\MissingCalendarPresenterTrait;

/**
 * Absence registry: only the team calendar. The old list (MissingRegistryListControl) is disconnected
 * since 2026-11-28; its address leads to the calendar and its autosave context is not allowed here.
 */
class MissingRegistryPresenter extends AdminPresenter
{
	use MissingCalendarPresenterTrait;

	protected function getResource(): string
	{
		return Resource::MISSING->value;
	}

	/**
	 * The old list is no longer offered; bookmarks of `/missing-registry` open the calendar.
	 */
	public function actionDefault(): void
	{
		$this->redirect('calendar');
	}

	/**
	 * Team calendar of one month; without parameters the current month.
	 */
	public function actionCalendar(?int $year = null, ?int $month = null): void
	{
		$this->prepareMissingCalendar();
	}
}
