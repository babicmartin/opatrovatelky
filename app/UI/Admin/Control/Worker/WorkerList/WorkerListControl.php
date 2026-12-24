<?php declare(strict_types=1);

namespace App\UI\Admin\Control\Worker\WorkerList;

use App\UI\Admin\Control\Babysitter\BabysitterList\BaseBabysitterListControl;

class WorkerListControl extends BaseBabysitterListControl
{
	protected function getTemplateFile(): string
	{
		return __DIR__ . '/templates/WorkerListControl.latte';
	}
}
