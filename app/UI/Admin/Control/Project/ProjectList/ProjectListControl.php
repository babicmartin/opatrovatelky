<?php declare(strict_types=1);

namespace App\UI\Admin\Control\Project\ProjectList;

use App\UI\Admin\Control\Family\FamilyList\BaseFamilyListControl;

class ProjectListControl extends BaseFamilyListControl
{
	protected function getTemplateFile(): string
	{
		return __DIR__ . '/templates/ProjectListControl.latte';
	}
}
