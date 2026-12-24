<?php declare(strict_types=1);

namespace App\UI\Admin\Form\UserManagement\UserProfileUpdate;

use App\Model\Enum\Acl\Resource;
use App\Model\Form\DTO\Admin\UserManagement\UserProfileUpdate\UserEmailUpdateForm;
use App\Model\Form\DTO\Admin\UserManagement\UserProfileUpdate\UserPasswordUpdateForm;
use App\Model\Form\Factory\BaseFormFactory;
use Nette\Application\ForbiddenRequestException;
use Nette\Application\UI\Form;
use Nette\Security\User;
use Nette\Utils\ArrayHash;
use Nette\Utils\Strings;

final class UserProfileUpdateFormFactory
{
	/** Width of sany_users.email. Production shortens a longer value without an error and the owner could not sign in. */
	private const int EMAIL_MAX_LENGTH = 100;

	public function __construct(
		private readonly BaseFormFactory $baseFormFactory,
		private readonly User $user,
	) {
	}

	/**
	 * Saved field by field, which also logs who changed what (SEC-021).
	 * The own e-mail is not among the fields, it is changed by createEmailForm() with the current password (SEC-020).
	 *
	 * @param array<string, mixed> $user
	 */
	public function createProfileForm(array $user, bool $ownProfile): Form
	{
		$form = $this->baseFormFactory->createAutosave('user-profile-update-form', (int) $user['id']);

		$form->addText('name', 'Meno')
			->setDefaultValue((string) $user['name'])
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');
		$form->addText('secondName', 'Priezvisko')
			->setDefaultValue((string) $user['secondName'])
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');
		$form->addText('acronym', 'Skratka')
			->setDefaultValue((string) $user['acronym'])
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');
		if (!$ownProfile) {
			$form->addEmail('email', 'Email')
				->setDefaultValue((string) $user['email'])
				->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');
		}
		$form->addText('color', 'Farba pozadia skratky')
			->setDefaultValue((string) $user['color'])
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');

		return $form;
	}

	/**
	 * Saved field by field, which also logs who changed what (SEC-021).
	 *
	 * @param array<string, mixed> $user
	 * @param array<int, string> $permissionOptions
	 * @param array<int, string> $activeOptions
	 */
	public function createAccessForm(array $user, array $permissionOptions, array $activeOptions): Form
	{
		if (!$this->user->isAllowed(Resource::USER_MANAGEMENT->value)) {
			throw new ForbiddenRequestException('Prístup zamietnutý.');
		}

		$form = $this->baseFormFactory->createAutosave('user-access-update-form', (int) $user['id']);

		$form->addSelect('permission', 'Práva', $permissionOptions)
			->setDefaultValue((int) $user['permission'])
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addSelect('active', 'Status', $activeOptions)
			->setDefaultValue((int) $user['active'])
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');

		return $form;
	}

	/** @param callable(Form, UserEmailUpdateForm): void $onSuccess */
	public function createEmailForm(string $email, callable $onSuccess): Form
	{
		$form = $this->baseFormFactory->create();
		$form->addEmail('email', 'Email')
			->setRequired('Zadajte e-mail.')
			->addRule(Form::MaxLength, 'E-mail môže mať najviac %d znakov.', self::EMAIL_MAX_LENGTH)
			->setDefaultValue($email)
			->setHtmlAttribute('autocomplete', 'email')
			->setHtmlAttribute('class', 'form-control updateInput');
		$this->addCurrentPasswordControl($form);
		$form->addSubmit('save', 'Zmeniť e-mail')
			->setHtmlAttribute('class', 'btn btn-success btn-sm');

		$form->onSuccess[] = static function (Form $form, ArrayHash $values) use ($onSuccess): void {
			$onSuccess($form, new UserEmailUpdateForm((string) $values->email, (string) $values->currentPassword));
		};
		return $form;
	}

	/** @param callable(Form, UserPasswordUpdateForm): void $onSuccess */
	public function createPasswordForm(callable $onSuccess): Form
	{
		$form = $this->baseFormFactory->create();
		$this->addCurrentPasswordControl($form);
		$this->addNewPasswordControls($form, 'Zmeniť heslo');

		$form->onSuccess[] = static function (Form $form, ArrayHash $values) use ($onSuccess): void {
			$onSuccess($form, new UserPasswordUpdateForm((string) $values->password, (string) $values->currentPassword));
		};
		return $form;
	}

	/** @param callable(Form, string): void $onSuccess */
	public function createPasswordResetForm(callable $onSuccess): Form
	{
		$form = $this->baseFormFactory->create();
		$this->addNewPasswordControls($form, 'Resetovať heslo');

		$form->onSuccess[] = static function (Form $form, ArrayHash $values) use ($onSuccess): void {
			$onSuccess($form, (string) $values->password);
		};
		return $form;
	}

	private function addCurrentPasswordControl(Form $form): void
	{
		$form->addPassword('currentPassword', 'Aktuálne heslo')
			->setRequired('Zadajte aktuálne heslo.')
			->setHtmlAttribute('autocomplete', 'current-password')
			->setHtmlAttribute('class', 'form-control updateInput');
	}

	private function addNewPasswordControls(Form $form, string $submitLabel): void
	{
		$minimumLength = 8;
		$requirements = [
			[
				'validator' => Form::MinLength,
				'argument' => $minimumLength,
				'label' => "Aspoň $minimumLength znakov",
				'error' => 'Heslo musí mať aspoň %d znakov.',
			],
			[
				'validator' => Form::Pattern,
				'argument' => '.*[0-9].*',
				'label' => 'Aspoň jedna číslica (0–9)',
				'error' => 'Heslo musí obsahovať aspoň jednu číslicu.',
			],
			[
				'validator' => Form::Pattern,
				'argument' => '.*[^A-Za-z0-9].*',
				'label' => 'Aspoň jeden špeciálny znak, napr. !, ? alebo @',
				'error' => 'Heslo musí obsahovať aspoň jeden špeciálny znak.',
			],
		];
		$password = $form->addPassword('password', 'Nové heslo')
			->setRequired('Zadajte heslo.')
			->setOption('requirements', $requirements)
			->setHtmlAttribute('data-password-options', ['trimCharacters' => Strings::TrimCharacters])
			->setHtmlAttribute('autocomplete', 'new-password')
			->setHtmlAttribute('class', 'form-control updateInput');
		foreach ($requirements as $requirement) {
			$password->addRule($requirement['validator'], $requirement['error'], $requirement['argument']);
		}
		$form->addPassword('passwordRepeat', 'Zopakovať heslo')
			->setRequired('Zopakujte heslo.')
			->addRule(Form::Equal, 'Heslá sa nezhodujú.', $form['password'])
			->setHtmlAttribute('autocomplete', 'new-password')
			->setHtmlAttribute('class', 'form-control updateInput');
		$form->addSubmit('save', $submitLabel)
			->setHtmlAttribute('class', 'btn btn-success btn-sm');
	}

	/**
	 * @param callable(Form, ArrayHash): void $onSuccess
	 */
	public function createImageForm(callable $onSuccess): Form
	{
		$form = $this->baseFormFactory->create();
		$form->getElementPrototype()->setAttribute('enctype', 'multipart/form-data');

		$form->addUpload('image', 'Obrázok')
			->setRequired('Vyberte obrázok.')
			->addRule(Form::Image, 'Iba obrázky typu .png, .jpg');
		$form->addSubmit('save', 'Nahrať')
			->setHtmlAttribute('class', 'btn btn-success btn-sm');

		$form->onSuccess[] = $onSuccess;

		return $form;
	}
}
