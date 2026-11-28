<?php declare(strict_types=1);

namespace App\UI\Admin\Form\MissingRegistry;

use App\Model\DTO\MissingRegistry\MissingRegistryInput;
use App\Model\Enum\MissingRegistry\MissingType;
use App\Model\Form\Factory\BaseFormFactory;
use App\Model\Service\MissingRegistry\MissingRegistryWriteService;
use App\Model\Utils\Date\DateService;
use App\Model\Utils\Time\TimeService;
use DateTimeImmutable;
use Nette\Application\UI\Form;
use Nette\Utils\ArrayHash;

/**
 * Forms of the dialog in the team absence calendar. One form serves every record, so the record
 * is named by the hidden `id`; the receiver must load it through MissingRegistryWriteService,
 * which checks that the current user may change it.
 */
final readonly class MissingCalendarFormFactory
{
	private const string TIME_PATTERN = '([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?';

	public function __construct(
		private BaseFormFactory $baseFormFactory,
		private DateService $dateService,
		private TimeService $timeService,
	) {
	}

	/**
	 * @param array<int, string>|null $userOptions null: the record always belongs to the current user
	 * @param bool $canManageDoctorNote false: the form has no doctor's paper checkbox at all
	 * @param ?DateTimeImmutable $earliestDate first day the user may pick (a hint for the browser, the server decides)
	 * @param callable(Form, int, MissingRegistryInput): void $onSuccess form, record id (0 = new record), values
	 */
	public function createEntryForm(
		?array $userOptions,
		bool $canManageDoctorNote,
		?DateTimeImmutable $earliestDate,
		callable $onSuccess,
	): Form {
		$form = $this->baseFormFactory->create();

		$form->addHidden('id', '0')
			->addRule($form::Pattern, 'Neplatný záznam.', '\d{1,9}');
		if ($userOptions !== null) {
			$form->addSelect('userId', 'Kto', $userOptions)
				->setRequired('Vyberte, koho sa neprítomnosť týka.')
				->setHtmlAttribute('class', 'form-select');
		}
		$dateFrom = $form->addText('dateFrom', 'Od')
			->setHtmlType('date')
			->setRequired('Zadajte dátum „Od“.')
			->setHtmlAttribute('class', 'form-control');
		if ($earliestDate !== null) {
			$dateFrom->setHtmlAttribute('min', $earliestDate->format('Y-m-d'));
		}
		$form->addText('dateTo', 'Do')
			->setHtmlType('date')
			->setHtmlAttribute('class', 'form-control');
		$form->addText('timeFrom', 'Čas od')
			->setHtmlType('time')
			->setHtmlAttribute('class', 'form-control')
			->addCondition($form::Filled)
				->addRule($form::Pattern, 'Čas „Od“ nie je platný.', self::TIME_PATTERN);
		$form->addText('timeTo', 'Čas do')
			->setHtmlType('time')
			->setHtmlAttribute('class', 'form-control')
			->addCondition($form::Filled)
				->addRule($form::Pattern, 'Čas „Do“ nie je platný.', self::TIME_PATTERN);
		$form->addCheckboxList('types', 'Typ', MissingType::options())
			->setRequired('Vyberte aspoň jeden typ.');
		if ($canManageDoctorNote) {
			$form->addCheckbox('doctorNoteDelivered', 'Doklad od lekára odovzdaný');
		}
		$form->addTextArea('notice', 'Poznámka')
			->setMaxLength(MissingRegistryWriteService::MAX_NOTICE_LENGTH)
			->setHtmlAttribute('rows', 3)
			->setHtmlAttribute('class', 'form-control');
		$form->addSubmit('save', 'Uložiť')
			->setHtmlAttribute('class', 'btn btn-success');

		$form->onSuccess[] = function (Form $form, ArrayHash $values) use ($onSuccess): void {
			$dateFrom = $this->dateService->tryCreateFromUserInput((string) $values->dateFrom);
			$dateTo = $this->dateService->tryCreateFromUserInput((string) $values->dateTo);
			if ($dateFrom === null || ((string) $values->dateTo !== '' && $dateTo === null)) {
				$form->addError('Dátum nie je platný.');

				return;
			}
			$timeFrom = $this->timeService->tryCreateTimeOfDay((string) $values->timeFrom);
			$timeTo = $this->timeService->tryCreateTimeOfDay((string) $values->timeTo);
			if (((string) $values->timeFrom !== '' && $timeFrom === null) || ((string) $values->timeTo !== '' && $timeTo === null)) {
				$form->addError('Čas nie je platný.');

				return;
			}

			$onSuccess($form, (int) $values->id, new MissingRegistryInput(
				isset($values->userId) ? (int) $values->userId : null,
				$dateFrom,
				$dateTo,
				array_map(MissingType::from(...), array_values((array) $values->types)),
				(string) $values->notice,
				$timeFrom,
				$timeTo,
				isset($values->doctorNoteDelivered) ? (bool) $values->doctorNoteDelivered : null,
			));
		};

		return $form;
	}

	/**
	 * @param callable(int): void $onSuccess record id
	 */
	public function createDeleteForm(callable $onSuccess): Form
	{
		$form = $this->baseFormFactory->create();

		$form->addHidden('id', '0')
			->addRule($form::Pattern, 'Neplatný záznam.', '\d{1,9}');
		$form->addSubmit('delete', 'Odstrániť');

		$form->onSuccess[] = static function (Form $form, ArrayHash $values) use ($onSuccess): void {
			$onSuccess((int) $values->id);
		};

		return $form;
	}
}
