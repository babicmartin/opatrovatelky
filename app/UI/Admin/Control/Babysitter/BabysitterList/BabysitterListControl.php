<?php declare(strict_types=1);

namespace App\UI\Admin\Control\Babysitter\BabysitterList;

class BabysitterListControl extends BaseBabysitterListControl
{
	protected function getTemplateFile(): string
	{
		return __DIR__ . '/templates/BabysitterListControl.latte';
	}
}
