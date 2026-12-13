<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Service;

use OCA\OpenAgenda\Db\CommitteeMemberMapper;
use OCA\OpenAgenda\Db\Meeting;
use OCA\OpenAgenda\Db\MeetingMapper;
use OCA\OpenAgenda\Db\Protocol;
use OCA\OpenAgenda\Db\ProtocolMapper;
use OCA\OpenAgenda\Db\ProtocolSignature;
use OCA\OpenAgenda\Db\ProtocolSignatureMapper;
use OCA\OpenAgenda\Domain\Actor;
use OCA\OpenAgenda\Domain\ContentHasher;
use OCA\OpenAgenda\Domain\Enum\ProtocolStatus;
use OCA\OpenAgenda\Domain\Exception\ConflictException;
use OCA\OpenAgenda\Domain\Exception\InvalidTransitionException;
use OCA\OpenAgenda\Domain\Exception\ValidationException;
use OCA\OpenAgenda\Domain\Uuid;
use OCA\OpenAgenda\L10n;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\Exception as DbException;
use OCP\IUserManager;

/**
 * Electronic signing of approved protocols ("underskrift af beslutningsprotokollen").
 *
 * A member of the meeting's committee signs the latest approved version with
 * their Nextcloud login, confirmed in one of two ways (SigningMethodResolver):
 * - password: the controller requires the password to be entered for the
 *   request (strict password confirmation);
 * - declaration: for logins without a Nextcloud password (OpenID Connect, SAML),
 *   the user confirms a declaration and types their full name, and the request
 *   names the content hash of the version they saw (signByDeclaration()).
 * The signature
 * stores the protocol's content hash, so it is visibly invalid should the stored
 * protocol ever differ from what was signed. Signatures cannot be withdrawn.
 *
 * This is an internal electronic signature, not a qualified signature (eIDAS)
 * or MitID.
 */
class ProtocolSignatureService {
	public function __construct(
		private ProtocolSignatureMapper $signatures,
		private ProtocolMapper $protocols,
		private MeetingMapper $meetings,
		private CommitteeMemberMapper $members,
		private AuthorizationService $auth,
		private AuditService $audit,
		private IUserManager $userManager,
		private ITimeFactory $timeFactory,
		private NotificationService $notifications,
	) {
	}

	/**
	 * Sign with a declaration: $confirmed is the ticked declaration, $typedName the
	 * user's full name as typed, and $contentHash the hash of the version shown to
	 * the user (so a version the user has not seen cannot be signed).
	 */
	public function signByDeclaration(Actor $actor, string $protocolUuid, bool $confirmed, string $typedName, string $contentHash): ProtocolSignature {
		$userId = $actor->requireUserId();
		// Access, membership and version first, so that e.g. a non-member is told so.
		$this->requireCanSign($actor, $protocolUuid, $contentHash);
		$errors = [];
		if (!$confirmed) {
			$errors['confirmed'] = L10n::t('Confirm the declaration to sign the protocol.');
		}
		$expected = $this->userManager->getDisplayName($userId) ?? $userId;
		if (self::normalizeName($typedName) === '' || self::normalizeName($typedName) !== self::normalizeName($expected)) {
			$errors['typedName'] = L10n::t('Type your full name as it is shown in Nextcloud: %s', [$expected]);
		}
		if ($errors !== []) {
			throw new ValidationException($errors);
		}
		return $this->sign($actor, $protocolUuid, SigningMethodResolver::METHOD_DECLARATION, $contentHash);
	}

	/**
	 * Checks everything but the confirmation: access, membership, the version and
	 * (if given) the content hash the signer saw, and that the user has not signed.
	 *
	 * @return array{0: Protocol, 1: Meeting}
	 */
	private function requireCanSign(Actor $actor, string $protocolUuid, ?string $expectedHash): array {
		$this->auth->require($this->auth->policy()->canReadProtocol($actor), L10n::t('You do not have access to protocols.'));
		$userId = $actor->requireUserId();
		$protocol = $this->protocols->findByUuid($protocolUuid);
		$meeting = $this->meetings->findById($protocol->getMeetingId());
		$this->auth->require(
			$this->members->isMemberOn($meeting->getCommitteeId(), $userId, $meeting->localDate()),
			L10n::t('Only those who were members of the committee at the meeting can sign the protocol.'),
		);
		$this->requireSignable($protocol);
		if ($expectedHash !== null && !hash_equals($protocol->getContentHash(), $expectedHash)) {
			throw new ConflictException(L10n::t('The protocol has changed since you opened it. Reload the page and read it again before signing.'));
		}
		if ($this->signatures->findForUser($protocol->getId(), $userId) !== null) {
			throw new ConflictException(L10n::t('You have already signed this protocol.'));
		}
		return [$protocol, $meeting];
	}

	/**
	 * Names are compared without regard to case, accents' composition or spacing.
	 */
	public static function normalizeName(string $name): string {
		if (class_exists(\Normalizer::class)) {
			$name = \Normalizer::normalize($name, \Normalizer::FORM_C) ?: $name;
		}
		return mb_strtolower(trim((string)preg_replace('/\s+/u', ' ', $name)));
	}

	/**
	 * @param string $method SigningMethodResolver::METHOD_*: how the signer was confirmed
	 * @param string|null $expectedHash the content hash the signer saw; null = not checked
	 */
	public function sign(Actor $actor, string $protocolUuid, string $method = SigningMethodResolver::METHOD_PASSWORD, ?string $expectedHash = null): ProtocolSignature {
		[$protocol, $meeting] = $this->requireCanSign($actor, $protocolUuid, $expectedHash);
		$userId = $actor->requireUserId();

		$signature = new ProtocolSignature();
		$signature->setUuid(Uuid::v4());
		$signature->setProtocolId($protocol->getId());
		$signature->setUserId($userId);
		$signature->setDisplayName(mb_substr($this->userManager->getDisplayName($userId) ?? $userId, 0, 255));
		$signature->setContentHash($protocol->getContentHash());
		$signature->setSignedAt($this->timeFactory->getTime());
		$signature->setMethod($method);
		try {
			$signature = $this->signatures->insert($signature);
		} catch (DbException $e) {
			if ($e->getReason() === DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				throw new ConflictException(L10n::t('You have already signed this protocol.'));
			}
			throw $e;
		}
		$this->audit->record($actor, 'protocol.signed', 'protocol', $protocol->getUuid(), $meeting->getUuid(), [
			'version' => $protocol->getVersion(),
			'contentHash' => $protocol->getContentHash(),
			'method' => $method,
		]);
		$this->notifications->protocolSigned($userId, $meeting);
		return $signature;
	}

	/**
	 * Approved protocols the actor should still sign: the latest approved version of
	 * meetings of the actor's committees, approved since $since and not yet signed
	 * by the actor. Most recently approved first.
	 *
	 * @return list<array{meeting: \OCA\OpenAgenda\Db\Meeting, protocol: Protocol}>
	 */
	public function pendingFor(Actor $actor, int $since, int $limit = 20): array {
		if ($actor->userId === null || !$this->auth->policy()->canReadProtocol($actor)) {
			return [];
		}
		$pending = [];
		foreach ($this->members->findByUser($actor->userId) as $membership) {
			foreach ($this->meetings->findFiltered($membership->getCommitteeId(), [\OCA\OpenAgenda\Domain\Enum\MeetingStatus::Completed->value], null, null, 'DESC', 25) as $meeting) {
				$protocol = $this->protocols->findLatestApproved($meeting->getId());
				if (!$membership->isActiveOn($meeting->localDate()) || $protocol === null || ($protocol->getApprovedAt() ?? 0) < $since
					|| $this->signatures->findForUser($protocol->getId(), $actor->userId) !== null
					|| !ContentHasher::verify($protocol->getContentArray(), $protocol->getContentHash())) {
					continue;
				}
				$pending[] = ['meeting' => $meeting, 'protocol' => $protocol];
			}
		}
		usort($pending, static fn (array $a, array $b) => ($b['protocol']->getApprovedAt() ?? 0) <=> ($a['protocol']->getApprovedAt() ?? 0));
		return array_slice($pending, 0, $limit);
	}

	/**
	 * Signature status of a protocol for the UI.
	 *
	 * @return array{signable: bool, canSign: bool, signed: bool, signatures: list<array>, members: list<array>, signerName: ?string}
	 */
	public function status(Actor $actor, Protocol $protocol): array {
		$meeting = $this->meetings->findById($protocol->getMeetingId());
		$signatures = $this->signatures->findByProtocol($protocol->getId());
		$byUser = [];
		foreach ($signatures as $signature) {
			$byUser[$signature->getUserId()] = $signature;
		}
		$members = [];
		$isMember = false;
		// Those who were members on the day of the meeting sign.
		foreach ($this->members->findActiveOn($meeting->getCommitteeId(), $meeting->localDate()) as $member) {
			$uid = $member->getUserId();
			$isMember = $isMember || $uid === $actor->userId;
			$members[] = [
				'userId' => $uid,
				'displayName' => $this->userManager->getDisplayName($uid) ?? $uid,
				'signed' => isset($byUser[$uid]),
			];
		}
		$signable = $this->isSignable($protocol);
		$signed = $actor->userId !== null && isset($byUser[$actor->userId]);
		return [
			'signable' => $signable,
			'canSign' => $signable && $isMember && !$signed,
			'signed' => $signed,
			'signatures' => array_map(fn (ProtocolSignature $s) => [
				'id' => $s->getUuid(),
				'userId' => $s->getUserId(),
				'displayName' => $s->getDisplayName(),
				'signedAt' => $s->getSignedAt(),
				'method' => self::methodOf($s),
				'valid' => $this->isValid($protocol, $s),
			], $signatures),
			'members' => $members,
			// The name to type when signing by declaration.
			'signerName' => $actor->userId === null ? null : ($this->userManager->getDisplayName($actor->userId) ?? $actor->userId),
		];
	}

	/**
	 * Signatures in the form the PDF renderer uses.
	 *
	 * @return list<array{name: string, signedAt: int, method: string, valid: bool}>
	 */
	public function forDocument(Protocol $protocol): array {
		return array_map(fn (ProtocolSignature $s) => [
			'name' => $s->getDisplayName(),
			'signedAt' => $s->getSignedAt(),
			'method' => self::methodOf($s),
			'valid' => $this->isValid($protocol, $s),
		], $this->signatures->findByProtocol($protocol->getId()));
	}

	/** Signatures from before v0.13 have no method: they were confirmed with the password. */
	private static function methodOf(ProtocolSignature $signature): string {
		return $signature->getMethod() ?? SigningMethodResolver::METHOD_PASSWORD;
	}

	/** Valid = the signed hash is the protocol's hash, and the stored content still matches it. */
	public function isValid(Protocol $protocol, ProtocolSignature $signature): bool {
		return hash_equals($protocol->getContentHash(), $signature->getContentHash())
			&& ContentHasher::verify($protocol->getContentArray(), $protocol->getContentHash());
	}

	private function isSignable(Protocol $protocol): bool {
		if ($protocol->getStatus() !== ProtocolStatus::Approved->value) {
			return false;
		}
		// A newer draft (a correction in progress) does not block signing; a newer approved version does.
		$latest = $this->protocols->findLatestApproved($protocol->getMeetingId());
		return $latest !== null && $latest->getId() === $protocol->getId();
	}

	private function requireSignable(Protocol $protocol): void {
		if ($protocol->getStatus() !== ProtocolStatus::Approved->value) {
			throw new InvalidTransitionException(L10n::t('Only an approved protocol can be signed.'));
		}
		if (!$this->isSignable($protocol)) {
			throw new InvalidTransitionException(L10n::t('A newer approved version of the protocol exists. Sign the latest version.'));
		}
		if (!ContentHasher::verify($protocol->getContentArray(), $protocol->getContentHash())) {
			throw new ConflictException(L10n::t('The protocol content does not match its hash and cannot be signed.'));
		}
	}
}
