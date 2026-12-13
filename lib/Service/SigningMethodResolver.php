<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Service;

use OCP\Authentication\Exceptions\ExpiredTokenException;
use OCP\Authentication\Exceptions\InvalidTokenException;
use OCP\Authentication\Exceptions\WipeTokenException;
use OCP\Authentication\Token\IProvider;
use OCP\Authentication\Token\IToken;
use OCP\ISession;
use OCP\IUserSession;
use OCP\Session\Exceptions\SessionNotAvailableException;
use OCP\User\Backend\IPasswordConfirmationBackend;

/**
 * Decides how the current user signs a protocol.
 *
 * Users who log in through OpenID Connect or SAML have no Nextcloud password,
 * and Nextcloud skips password confirmation for them. They sign with a declaration
 * and their typed name instead. The rules mirror Nextcloud's own (JSConfigHelper,
 * PasswordConfirmationMiddleware), so the password dialog is never shown to a
 * user who cannot answer it.
 */
class SigningMethodResolver {
	public const METHOD_PASSWORD = 'password';
	public const METHOD_DECLARATION = 'declaration';

	/** User backends Nextcloud core treats as unable to confirm a password. */
	private const NO_PASSWORD_BACKENDS = ['user_saml' => true, 'user_globalsiteselector' => true];

	public function __construct(
		private SettingsService $settings,
		private IUserSession $userSession,
		private ISession $session,
		private IProvider $tokenProvider,
	) {
	}

	/** @return self::METHOD_* */
	public function forCurrentUser(): string {
		if ($this->settings->getSigningMethod() === SettingsService::SIGNING_DECLARATION) {
			return self::METHOD_DECLARATION;
		}
		return $this->canConfirmPassword() ? self::METHOD_PASSWORD : self::METHOD_DECLARATION;
	}

	private function canConfirmPassword(): bool {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return false;
		}
		$backend = $user->getBackend();
		if ($backend instanceof IPasswordConfirmationBackend) {
			if (!$backend->canConfirmPassword($user->getUID())) {
				return false;
			}
		} elseif (isset(self::NO_PASSWORD_BACKENDS[$user->getBackendClassName()])) {
			return false;
		}
		try {
			$token = $this->tokenProvider->getToken($this->session->getId());
		} catch (SessionNotAvailableException|InvalidTokenException|ExpiredTokenException|WipeTokenException) {
			// Unknown, as in Nextcloud core: assume the password can be confirmed.
			return true;
		}
		$scope = $token->getScopeAsArray();
		return ($scope[IToken::SCOPE_SKIP_PASSWORD_VALIDATION] ?? false) !== true;
	}
}
