<?php declare(strict_types=1);

namespace App\UI\Admin\Form;

use App\Model\Form\Factory\BaseFormFactory;
use Nette\Application\UI\Form;

final readonly class ConfirmedRestoreFormFactory
{
	public function __construct(
		private BaseFormFactory $baseFormFactory,
	) {
	}

	/** @param callable(): void $onSuccess */
	public function create(string $confirmMessage, callable $onSuccess): Form
	{
		return $this->baseFormFactory->createConfirmed(
			'restore',
			'Obnoviť',
			'btn btn-outline-success btn-sm',
			$confirmMessage,
			'Potvrdenie obnovenia je neplatné.',
			$onSuccess,
		);
	}
}
