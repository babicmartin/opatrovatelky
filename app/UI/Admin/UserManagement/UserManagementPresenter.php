<?php declare(strict_types=1);

namespace App\UI\Admin\UserManagement;

use App\Model\DataProvider\Directory\StorageDirProvider;
use App\Model\Enum\Codelist\Codelist;
use App\Model\Form\DTO\Admin\UserManagement\UserProfileUpdate\UserEmailUpdateForm;
use App\Model\Form\DTO\Admin\UserManagement\UserProfileUpdate\UserPasswordUpdateForm;
use App\Model\Repository\OptionRepository;
use App\Model\Repository\UserRepository;
use App\Model\Security\AccountPasswordService;
use App\Model\Security\Authorization\UserAccessPolicy;
use App\Model\Service\Audit\ChangeAuditLogger;
use App\Model\Service\Autosave\AutosaveFieldUpdateService;
use App\Model\Service\Image\ImageReplacement;
use App\Model\Service\Image\ImageReplacementService;
use App\Model\Service\Image\InvalidImageException;
use App\Model\Table\UserTableMap;
use App\Model\Utils\Validator\ColorValidator;
use App\UI\Admin\AdminPresenter;
use App\UI\Admin\Form\UserManagement\UserProfileUpdate\UserProfileUpdateFormFactory;
use Nette\Application\UI\Form;
use Nette\Database\Table\ActiveRow;
use Nette\Forms\Controls\TextInput;
use Nette\Http\FileUpload;
use Nette\Security\Passwords;
use Nette\Security\SimpleIdentity;
use Nette\Utils\ArrayHash;
use Nette\Utils\Random;

final class UserManagementPresenter extends AdminPresenter
{
	private ?ActiveRow $currentUserRow = null;
	private ?int $editableUserId = null;

	public function __construct(
		private readonly UserRepository $userRepository,
		private readonly OptionRepository $optionRepository,
		private readonly UserProfileUpdateFormFactory $userProfileUpdateFormFactory,
		private readonly Passwords $passwords,
		private readonly AccountPasswordService $accountPasswords,
		private readonly StorageDirProvider $storageDirProvider,
		private readonly ImageReplacementService $imageReplacementService,
		private readonly ChangeAuditLogger $changeAuditLogger,
		private readonly UserAccessPolicy $policy,
		private readonly ColorValidator $colorValidator,
		private readonly AutosaveFieldUpdateService $fieldUpdateService,
	) {
		parent::__construct();
	}

	protected function startup(): void
	{
		parent::startup();

		if (!$this->getUser()->isLoggedIn() || !is_int($this->getUser()->getId())) {
			$this->redirect('@login');
		}
	}

	public function actionDefault(): void
	{
		if (!$this->policy->canManageUsers()) {
			$this->error('Prístup zamietnutý', 403);
		}

		$users = array_map(
			fn (array $row): array => ['color' => $this->colorValidator->colorOrEmpty($row['color'])] + $row,
			$this->userRepository->findManagementRows(),
		);
		$this->template->users = $users;
		$this->template->editableUserIds = array_values(array_map(
			fn (array $row): int => $row['id'],
			array_filter($users, fn (array $row): bool => $this->policy->canEditProfile($row['id'], $row['permission'])),
		));
		$this->template->userImagesPath = $this->storageDirProvider->getUserImages();
		$this->template->emptyUserImagePath = $this->storageDirProvider->getUserImagesEmpty();
		$this->template->canCreateUser = $this->policy->canManageUsers();
	}

	public function actionUpdate(?int $id = null): void
	{
		$user = $this->getCurrentUserRow();
		$userId = (int) $user->{UserTableMap::COL_ID};
		$permission = (int) $user->{UserTableMap::COL_PERMISSION};
		if (!$this->policy->canEditProfile($userId, $permission)) {
			$this->error('Prístup zamietnutý', 403);
		}

		$image = (string) ($user->{UserTableMap::COL_IMAGE} ?? '');

		$this->template->profileUser = $this->createUserTemplateData($user);
		$this->template->ownProfile = $this->policy->isOwnAccount($userId);
		$this->template->canEditAccess = $this->policy->canEditAccess($permission);
		$this->template->imagePath = $image !== ''
			? $this->storageDirProvider->getUserImages() . '/' . $image
			: $this->storageDirProvider->getUserImagesEmpty();
	}

	public function handleCreate(): void
	{
		$this->redirect('default');
	}

	protected function createComponentUserProfileUpdateForm(): Form
	{
		return $this->userProfileUpdateFormFactory->createProfileForm(
			$this->createUserTemplateData($this->getCurrentUserRow()),
			$this->policy->isOwnAccount($this->getEditableUserId()),
		);
	}

	protected function createComponentUserEmailUpdateForm(): Form
	{
		if (!$this->policy->isOwnAccount($this->getEditableUserId())) {
			$this->error('Prístup zamietnutý', 403);
		}

		return $this->userProfileUpdateFormFactory->createEmailForm(
			(string) $this->getCurrentUserRow()->{UserTableMap::COL_EMAIL},
			$this->userEmailUpdateFormSucceeded(...),
		);
	}

	protected function createComponentCreateUserForm(): Form
	{
		if (!$this->policy->canManageUsers()) {
			$this->error('Prístup zamietnutý', 403);
		}

		return $this->createConfirmedCreateForm(
			'Pridať nového užívateľa',
			'Naozaj chcete vytvoriť nového užívateľa?',
			$this->createUserFormSucceeded(...),
			'',
		);
	}

	protected function createComponentUserAccessUpdateForm(): Form
	{
		$user = $this->getCurrentUserRow();
		$permission = (int) $user->{UserTableMap::COL_PERMISSION};
		if (!$this->policy->canEditAccess($permission)) {
			$this->error('Prístup zamietnutý', 403);
		}

		return $this->userProfileUpdateFormFactory->createAccessForm(
			$this->createUserTemplateData($user),
			$this->userRepository->findPermissionOptions($this->policy->canManageAdmins()),
			$this->optionRepository->findOptions(Codelist::USER_ACTIVITY),
		);
	}

	protected function createComponentUserPasswordUpdateForm(): Form
	{
		if (!$this->policy->canChangeOwnPassword($this->getEditableUserId())) {
			$this->error('Prístup zamietnutý', 403);
		}

		return $this->userProfileUpdateFormFactory->createPasswordForm(
			$this->userPasswordUpdateFormSucceeded(...),
		);
	}

	protected function createComponentUserPasswordResetForm(): Form
	{
		$this->requirePasswordResetPermission();
		return $this->userProfileUpdateFormFactory->createPasswordResetForm($this->userPasswordResetFormSucceeded(...));
	}

	protected function createComponentUserImageUpdateForm(): Form
	{
		return $this->userProfileUpdateFormFactory->createImageForm(
			$this->userImageUpdateFormSucceeded(...),
		);
	}

	private function createUserFormSucceeded(Form $form): void
	{
		if (!$this->policy->canManageUsers()) {
			$this->error('Prístup zamietnutý', 403);
		}

		$id = $this->userRepository->createEmptyUser($this->passwords->hash(Random::generate(24)));
		$this->changeAuditLogger->logCreated('user.profile', UserTableMap::TABLE_NAME, $id, 'Používateľ');
		$this->redirect('update', $id);
	}

	private function userEmailUpdateFormSucceeded(Form $form, UserEmailUpdateForm $values): void
	{
		$userId = $this->getEditableUserId();
		if (!$this->policy->isOwnAccount($userId)) {
			$this->error('Prístup zamietnutý', 403);
		}

		// The password first: without it the answer must not tell whether another account has the e-mail.
		if (!$this->accountPasswords->isCurrentPassword($userId, $values->currentPassword)) {
			$this->addControlError($form, 'currentPassword', 'Aktuálne heslo nie je správne.');
			return;
		}

		if (!$this->fieldUpdateService->saveField('user.profile', $userId, 'email', $values->email)) {
			$this->addControlError($form, 'email', 'E-mail nie je platný alebo ho už má iný účet.');
			return;
		}

		$this->flashMessage('E-mail bol zmenený. Pri ďalšom prihlásení použite nový.', 'success');
		$this->redirect('this');
	}

	private function addControlError(Form $form, string $name, string $message): void
	{
		$control = $form[$name];
		assert($control instanceof TextInput);
		$control->addError($message);
	}

	private function userPasswordUpdateFormSucceeded(Form $form, UserPasswordUpdateForm $values): void
	{
		$userId = $this->getEditableUserId();
		$identity = $this->getUser()->getIdentity();
		if (!$identity instanceof SimpleIdentity || !$this->policy->canChangeOwnPassword($userId)) {
			$this->error('Prístup zamietnutý', 403);
		}

		$version = $this->accountPasswords->changeOwnPassword($userId, $values->currentPassword, $values->getPassword());
		if ($version === null) {
			$this->addControlError($form, 'currentPassword', 'Aktuálne heslo nie je správne.');
			return;
		}

		$data = $identity->getData();
		$data['sessionVersion'] = $version;
		$this->getUser()->login(new SimpleIdentity($userId, $identity->getRoles(), $data));
		$this->flashMessage('Heslo bolo zmenené. Ostatné zariadenia sa musia znova prihlásiť.', 'success');
		$this->redirect('this');
	}

	private function userPasswordResetFormSucceeded(Form $form, #[\SensitiveParameter] string $newPassword): void
	{
		$permission = $this->requirePasswordResetPermission();
		$actorId = $this->getUser()->getId();
		if (!is_int($actorId) || !$this->accountPasswords->resetPassword($actorId, $this->getEditableUserId(), $permission, $newPassword)) {
			$form->addError('Účet sa medzičasom zmenil. Obnovte stránku.');
			return;
		}

		$this->flashMessage('Heslo bolo resetované. Používateľ sa musí znova prihlásiť.', 'success');
		$this->redirect('this');
	}

	private function requirePasswordResetPermission(): int
	{
		$userId = $this->getEditableUserId();
		$permission = (int) $this->getCurrentUserRow()->{UserTableMap::COL_PERMISSION};
		if (!$this->policy->canResetPassword($userId, $permission)) {
			$this->error('Prístup zamietnutý', 403);
		}
		return $permission;
	}

	private function userImageUpdateFormSucceeded(Form $form, ArrayHash $values): void
	{
		$userId = $this->getEditableUserId();
		$user = $this->getCurrentUserRow();
		if (!$this->policy->canEditProfile($userId, (int) $user->{UserTableMap::COL_PERMISSION})) {
			$this->error('Prístup zamietnutý', 403);
		}

		$upload = $values->image;
		assert($upload instanceof FileUpload);
		$directory = $this->storageDirProvider->getUserImages();
		$image = (string) ($user->{UserTableMap::COL_IMAGE} ?? '');

		try {
			$this->imageReplacementService->replace($upload, new ImageReplacement(
				context: 'user.image',
				entityTable: UserTableMap::TABLE_NAME,
				entityId: $userId,
				directory: $directory,
				filePrefix: 'user-' . $userId,
				currentPath: $image === '' ? null : $directory . '/' . $image,
			), function (string $fileName) use ($userId): void {
				$this->userRepository->updateImage($userId, $fileName);
			});
		} catch (InvalidImageException $e) {
			$form->addError($e->getMessage());
			return;
		}

		$this->flashMessage('Obrázok bol nahraný.', 'success');
		$this->redirect('this');
	}

	protected function validateAutosavePartialRequest(string $context, int $entityId): void
	{
		parent::validateAutosavePartialRequest($context, $entityId);

		$user = $this->userRepository->findById($entityId);
		if (!$user instanceof ActiveRow) {
			$this->sendAutosavePartialError(404, 'Používateľ neexistuje.');
			return;
		}

		$permission = (int) $user->{UserTableMap::COL_PERMISSION};
		if ($context === 'user.access') {
			if (!$this->policy->canEditAccess($permission)) {
				$this->sendAutosavePartialError(403, 'Prístup zamietnutý.');
			}
			$request = $this->getHttpRequest();
			if ($request->getPost('__autosave_field') === 'permission') {
				$value = $request->getPost('__autosave_value');
				// AutosaveFieldUpdateService then refuses a number that is no role.
				if (!is_string($value) || !ctype_digit($value) || !$this->policy->canAssignPermission((int) $value)) {
					$this->sendAutosavePartialError(403, 'Prístup zamietnutý.');
				}
			}
			return;
		}

		if ($context === 'user.profile' && !$this->policy->canEditProfile($entityId, $permission)) {
			$this->sendAutosavePartialError(403, 'Prístup zamietnutý.');
		}

		// The form for the own e-mail asks for the current password, a request sent by hand must not avoid it.
		if (
			$context === 'user.profile'
			&& $this->getHttpRequest()->getPost('__autosave_field') === 'email'
			&& $this->policy->isOwnAccount($entityId)
		) {
			$this->sendAutosavePartialError(403, 'Vlastný e-mail sa mení iba s aktuálnym heslom.');
		}
	}

	private function getEditableUserId(): int
	{
		if ($this->editableUserId !== null) {
			return $this->editableUserId;
		}

		if (!$this->getUser()->isLoggedIn() || !is_int($this->getUser()->getId())) {
			$this->error('Prístup zamietnutý', 403);
		}

		$id = $this->getParameter('id');
		$userId = is_numeric($id) ? (int) $id : $this->getUser()->getId();
		if ($this->userRepository->findById($userId) === null) {
			$this->error('Používateľ neexistuje.', 404);
		}

		return $this->editableUserId = $userId;
	}

	private function getCurrentUserRow(): ActiveRow
	{
		if ($this->currentUserRow !== null) {
			return $this->currentUserRow;
		}

		$user = $this->userRepository->findById($this->getEditableUserId());
		if (!$user instanceof ActiveRow) {
			$this->error('Používateľ neexistuje.', 404);
		}

		return $this->currentUserRow = $user;
	}

	/**
	 * @return array{id:int,name:string,secondName:string,acronym:string,email:string,color:string,permission:int,active:int}
	 */
	private function createUserTemplateData(ActiveRow $user): array
	{
		return [
			'id' => (int) $user->{UserTableMap::COL_ID},
			'name' => (string) $user->{UserTableMap::COL_NAME},
			'secondName' => (string) $user->{UserTableMap::COL_SECOND_NAME},
			'acronym' => (string) $user->{UserTableMap::COL_ACRONYM},
			'email' => (string) $user->{UserTableMap::COL_EMAIL},
			'color' => (string) $user->{UserTableMap::COL_COLOR},
			'permission' => (int) $user->{UserTableMap::COL_PERMISSION},
			'active' => (int) $user->{UserTableMap::COL_ACTIVE},
		];
	}
}
