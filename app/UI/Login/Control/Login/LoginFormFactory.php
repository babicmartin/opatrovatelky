<?php declare(strict_types = 1);

namespace App\UI\Login\Control\Login;

use App\Model\Form\DTO\Login\LoginForm\LoginFormDTO;
use App\Model\Form\Factory\BaseFormFactory;
use App\Model\Security\AdminAuthenticator;
use App\Model\Security\KnownDeviceCookie;
use App\Model\Security\LoginRateLimiter;
use App\Model\Security\LoginRateLimitUnavailableException;
use App\Model\Security\MediaAccessCookie;
use App\Model\Security\SecurityAuditLogger;
use Nette\Application\UI\Form;
use Nette\Http\IRequest;
use Nette\Http\Session;
use Nette\Security\AuthenticationException;
use Nette\Security\User;
use Nette\SmartObject;
use Psr\Log\LoggerInterface;

class LoginFormFactory
{
	use SmartObject;

	public function __construct(
		private readonly User $user,

		private readonly AdminAuthenticator $adminAuthenticator,
		private readonly LoggerInterface $logger,
		private readonly BaseFormFactory $baseFormFactory,
		private readonly Session $session,
		private readonly IRequest $httpRequest,
		private readonly LoginRateLimiter $loginRateLimiter,
		private readonly SecurityAuditLogger $securityAuditLogger,
		private readonly MediaAccessCookie $mediaAccessCookie,
		private readonly KnownDeviceCookie $knownDeviceCookie,
	) {	}

	public function create(): Form
	{
		$form = $this->baseFormFactory->create();

		$form->addText('email', 'Email')
			->setRequired('Email je povinný');
		$form->addPassword('password', 'Heslo')
			->setRequired('Heslo je povinné');
		$form->addSubmit('send', 'Prihlásiť');
		$form->onSuccess[] = [$this, 'onSuccess'];

		return $form;
	}

	public function onSuccess(Form $form, #[\SensitiveParameter] LoginFormDTO $formDTO): void
	{
		$email = trim($formDTO->getEmail());
		$ipAddress = $this->httpRequest->getRemoteAddress() ?? '';
		try {
			$this->tryLogin($form, $email, $formDTO->getPassword(), $ipAddress);
		} catch (LoginRateLimitUnavailableException $exception) {
			// Without the attempt counts nothing limits password guessing, so the login is refused.
			$form->addError('Prihlásenie sa nepodarilo');
			$this->securityAuditLogger->log('login_limit_unavailable', null, $email, [
				'error' => ($exception->getPrevious() ?? $exception)::class,
			]);
			$this->logger->error('Login refused because the rate limit is unavailable.');
		}
	}

	/**
	 * The application log names no e-mails, who tried to sign in is in the security audit log.
	 *
	 * @throws LoginRateLimitUnavailableException when the attempts cannot be read or this one cannot be stored
	 */
	private function tryLogin(Form $form, string $email, #[\SensitiveParameter] string $password, string $ipAddress): void
	{
		$deviceId = $this->knownDeviceCookie->findDeviceId($email);
		$blockedUntil = $this->loginRateLimiter->getBlockedUntil($email, $ipAddress, $deviceId);
		if ($blockedUntil !== null) {
			$form->addError('Prihlásenie sa nepodarilo');
			$this->securityAuditLogger->log('login_blocked', null, $email, [
				'blockedUntil' => $blockedUntil->format('Y-m-d H:i:s'),
			]);
			$this->logger->warning('Login blocked by rate limit.');
			return;
		}

		try {
			$identity = $this->adminAuthenticator->authenticate($email, $password);
		} catch (AuthenticationException) {
			$this->loginRateLimiter->recordFailure($email, $ipAddress, 'authentication_failed', $deviceId);
			$this->securityAuditLogger->log('login_failed', null, $email);
			$form->addError('Prihlásenie sa nepodarilo');
			$this->logger->warning('Login failed.');
			return;
		}

		// Stored before the user is signed in: an attempt that cannot be counted must not open the account.
		$this->loginRateLimiter->recordSuccess($email, $ipAddress);

		$this->user->setAuthenticator($this->adminAuthenticator);
		$this->user->login($identity);
		$this->session->regenerateId();
		$this->mediaAccessCookie->issue();
		$userId = $this->user->getId();
		if (is_int($userId)) {
			$this->knownDeviceCookie->issue($userId);
		}
		$this->securityAuditLogger->log('login_success', is_int($userId) ? $userId : null, $email);
	}

}
