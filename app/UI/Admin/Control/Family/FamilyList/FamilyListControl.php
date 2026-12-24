<?php declare(strict_types=1);

namespace App\UI\Admin\Control\Family\FamilyList;

class FamilyListControl extends BaseFamilyListControl
{
	protected function getTemplateFile(): string
	{
		return __DIR__ . '/templates/FamilyListControl.latte';
	}
}
