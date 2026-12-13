<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Service;

use OCA\OpenAgenda\AppInfo\Application;
use OCA\OpenAgenda\Domain\Exception\ValidationException;
use OCA\OpenAgenda\Domain\Role;
use OCA\OpenAgenda\L10n;
use OCA\OpenAgenda\OpenCase\OpenCaseAdapterFactory;
use OCP\IAppConfig;

/**
 * App configuration: municipality name, the mapping from roles to Nextcloud groups
 * and the deadlines used for reminders on the dashboard.
 */
class SettingsService {
	public const KEY_MUNICIPALITY = 'municipality_name';
	public const DEFAULT_MUNICIPALITY = 'Demo Kommune (fiktiv)';
	public const KEY_NOTIFY_EMAIL = 'notify_email';
	public const KEY_MEMBER_ATTACHMENT_ACCESS = 'attachments_member_access';
	public const KEY_ITEM_NUMBERING = 'item_numbering';

	/** Item numbers start at 1 on every agenda. */
	public const NUMBERING_MEETING = 'meeting';
	/** Item numbers run on across the committee's meetings and start at 1 every calendar year. */
	public const NUMBERING_COMMITTEE_YEAR = 'committee_year';
	/** Item numbers run on across all of the committee's meetings. */
	public const NUMBERING_COMMITTEE = 'committee';
	public const NUMBERING_SCHEMES = [self::NUMBERING_MEETING, self::NUMBERING_COMMITTEE_YEAR, self::NUMBERING_COMMITTEE];
	public const KEY_SIGNING_METHOD = 'signing_method';
	/** Password where the user can confirm one, otherwise declaration (SSO logins). */
	public const SIGNING_AUTO = 'auto';
	/** Every user signs with a declaration and their typed name. */
	public const SIGNING_DECLARATION = 'declaration';
	public const SIGNING_METHODS = [self::SIGNING_AUTO, self::SIGNING_DECLARATION];

	/** Deadlines in whole days before the meeting; 0 turns the reminder off. */
	public const DEADLINE_DEFAULTS = [
		'submissionDays' => 14,
		'sendOutDays' => 7,
	];
	private const DEADLINE_KEYS = [
		'submissionDays' => 'deadline_submission_days',
		'sendOutDays' => 'deadline_send_out_days',
	];

	/**
	 * Reminders (Nextcloud notifications), in whole days; 0 turns the reminder off.
	 *  - meetingDays: before a meeting whose agenda has been sent out (committee members)
	 *  - deadlineDays: before the submission and send-out deadlines and a follow-up's due date
	 *  - signatureDays: after a protocol was approved, to members who have not signed it
	 */
	public const REMINDER_DEFAULTS = [
		'meetingDays' => 1,
		'deadlineDays' => 2,
		'signatureDays' => 3,
	];
	private const REMINDER_KEYS = [
		'meetingDays' => 'reminder_meeting_days',
		'deadlineDays' => 'reminder_deadline_days',
		'signatureDays' => 'reminder_signature_days',
	];
	private const REMINDER_MAX_DAYS = 30;

	/** @var array<string, string> role => default group id */
	public const DEFAULT_GROUPS = [
		'admin' => 'openagenda_admins',
		'secretary' => 'openagenda_secretaries',
		'caseworker' => 'openagenda_caseworkers',
		'politician' => 'openagenda_politicians',
	];

	public function __construct(
		private IAppConfig $appConfig,
		private OpenCaseAdapterFactory $adapterFactory,
	) {
	}

	/** Direct e-mail to committee members (in addition to Nextcloud notifications). Off by default. */
	public function isEmailNotificationEnabled(): bool {
		return $this->appConfig->getValueBool(Application::APP_ID, self::KEY_NOTIFY_EMAIL, false);
	}

	/**
	 * Committee members may download non-confidential attachments of items sent out
	 * to them without their own OpenCase read access. Off by default.
	 */
	public function isMemberAttachmentAccessEnabled(): bool {
		return $this->appConfig->getValueBool(Application::APP_ID, self::KEY_MEMBER_ATTACHMENT_ACCESS, false);
	}

	/** How agenda items are numbered: one of NUMBERING_SCHEMES. */
	public function getItemNumbering(): string {
		$value = $this->appConfig->getValueString(Application::APP_ID, self::KEY_ITEM_NUMBERING, self::NUMBERING_MEETING);
		return in_array($value, self::NUMBERING_SCHEMES, true) ? $value : self::NUMBERING_MEETING;
	}

	/** How protocols are signed: one of SIGNING_METHODS. */
	public function getSigningMethod(): string {
		$value = $this->appConfig->getValueString(Application::APP_ID, self::KEY_SIGNING_METHOD, self::SIGNING_AUTO);
		return in_array($value, self::SIGNING_METHODS, true) ? $value : self::SIGNING_AUTO;
	}

	public function getMunicipalityName(): string {
		return $this->appConfig->getValueString(Application::APP_ID, self::KEY_MUNICIPALITY, self::DEFAULT_MUNICIPALITY);
	}

	public function getGroupForRole(Role $role): string {
		return $this->appConfig->getValueString(Application::APP_ID, 'group_' . $role->value, self::DEFAULT_GROUPS[$role->value]);
	}

	/** Days before the meeting by which caseworkers should have submitted their items. */
	public function getSubmissionDeadlineDays(): int {
		return $this->deadline('submissionDays');
	}

	/** Days before the meeting by which the secretariat should have sent out the agenda. */
	public function getSendOutDeadlineDays(): int {
		return $this->deadline('sendOutDays');
	}

	/** @return array{meetingDays: int, deadlineDays: int, signatureDays: int} */
	public function getReminderDays(): array {
		$result = [];
		foreach (self::REMINDER_KEYS as $key => $configKey) {
			$result[$key] = max(0, min(self::REMINDER_MAX_DAYS, $this->appConfig->getValueInt(Application::APP_ID, $configKey, self::REMINDER_DEFAULTS[$key])));
		}
		/** @var array{meetingDays: int, deadlineDays: int, signatureDays: int} $result */
		return $result;
	}

	private function deadline(string $key): int {
		return $this->appConfig->getValueInt(Application::APP_ID, self::DEADLINE_KEYS[$key], self::DEADLINE_DEFAULTS[$key]);
	}

	public function getAll(): array {
		$groups = [];
		foreach (Role::cases() as $role) {
			$groups[$role->value] = $this->getGroupForRole($role);
		}
		return [
			'municipalityName' => $this->getMunicipalityName(),
			'groups' => $groups,
			'deadlines' => [
				'submissionDays' => $this->getSubmissionDeadlineDays(),
				'sendOutDays' => $this->getSendOutDeadlineDays(),
			],
			'reminders' => $this->getReminderDays(),
			'notifications' => [
				'email' => $this->isEmailNotificationEnabled(),
			],
			'attachments' => [
				'memberAccess' => $this->isMemberAttachmentAccessEnabled(),
			],
			'itemNumbering' => $this->getItemNumbering(),
			'signingMethod' => $this->getSigningMethod(),
			'openCase' => [
				'adapter' => $this->adapterFactory->configured(),
				'available' => $this->adapterFactory->isOpenCaseAvailable(),
				'version' => $this->adapterFactory->openCaseVersion(),
				'publicInsightLevels' => $this->appConfig->getValueString(Application::APP_ID, 'opencase_public_insight_levels', ''),
				'journalCategoryId' => $this->appConfig->getValueString(Application::APP_ID, 'opencase_journal_category_id', '3'),
				'journalDocumentType' => $this->appConfig->getValueString(Application::APP_ID, 'opencase_journal_document_type', 'Referat'),
			],
		];
	}

	/**
	 * @param array{municipalityName?: mixed, groups?: mixed, deadlines?: mixed, reminders?: mixed, openCase?: mixed, notifications?: mixed, attachments?: mixed, itemNumbering?: mixed, signingMethod?: mixed} $data
	 */
	public function update(array $data): array {
		$errors = [];
		if (array_key_exists('municipalityName', $data)) {
			$name = is_string($data['municipalityName']) ? trim($data['municipalityName']) : '';
			if ($name === '' || mb_strlen($name) > 255) {
				$errors['municipalityName'] = L10n::t('The municipality name is required (max. 255 characters).');
			}
		}
		$groups = [];
		if (array_key_exists('groups', $data)) {
			if (!is_array($data['groups'])) {
				$errors['groups'] = L10n::t('Invalid group configuration.');
			} else {
				foreach (Role::cases() as $role) {
					if (!array_key_exists($role->value, $data['groups'])) {
						continue;
					}
					$gid = is_string($data['groups'][$role->value]) ? trim($data['groups'][$role->value]) : '';
					if ($gid === '' || mb_strlen($gid) > 64) {
						$errors['groups.' . $role->value] = L10n::t('The group name is required (max. 64 characters).');
					}
					$groups[$role->value] = $gid;
				}
			}
		}
		$deadlines = [];
		if (array_key_exists('deadlines', $data)) {
			$given = is_array($data['deadlines']) ? $data['deadlines'] : [];
			foreach (self::DEADLINE_KEYS as $key => $configKey) {
				if (!array_key_exists($key, $given)) {
					continue;
				}
				$value = $given[$key];
				$valid = is_int($value) || (is_string($value) && ctype_digit($value));
				if (!$valid || (int)$value < 0 || (int)$value > 365) {
					$errors['deadlines.' . $key] = L10n::t('Enter a number of days between 0 and 365.');
					continue;
				}
				$deadlines[$configKey] = (int)$value;
			}
		}
		$reminders = [];
		if (array_key_exists('reminders', $data)) {
			$given = is_array($data['reminders']) ? $data['reminders'] : [];
			foreach (self::REMINDER_KEYS as $key => $configKey) {
				if (!array_key_exists($key, $given)) {
					continue;
				}
				$value = $given[$key];
				$valid = is_int($value) || (is_string($value) && ctype_digit($value));
				if (!$valid || (int)$value < 0 || (int)$value > self::REMINDER_MAX_DAYS) {
					$errors['reminders.' . $key] = L10n::t('Enter a number of days between 0 and %s.', [(string)self::REMINDER_MAX_DAYS]);
					continue;
				}
				$reminders[$configKey] = (int)$value;
			}
		}
		$openCase = [];
		if (array_key_exists('openCase', $data)) {
			$oc = is_array($data['openCase']) ? $data['openCase'] : [];
			if (array_key_exists('adapter', $oc)) {
				if (!in_array($oc['adapter'], [OpenCaseAdapterFactory::ADAPTER_MOCK, OpenCaseAdapterFactory::ADAPTER_OPENCASE], true)) {
					$errors['openCase.adapter'] = L10n::t('Unknown OpenCase adapter.');
				} elseif ($oc['adapter'] === OpenCaseAdapterFactory::ADAPTER_OPENCASE && !$this->adapterFactory->isOpenCaseAvailable()) {
					$errors['openCase.adapter'] = L10n::t('The OpenCase app is not enabled on this server.');
				} else {
					$openCase[OpenCaseAdapterFactory::CONFIG_KEY] = $oc['adapter'];
				}
			}
			if (array_key_exists('publicInsightLevels', $oc)) {
				$levels = trim((string)$oc['publicInsightLevels']);
				if ($levels !== '' && preg_match('/^[1-4](\s*,\s*[1-4])*$/', $levels) !== 1) {
					$errors['openCase.publicInsightLevels'] = L10n::t('Enter insight levels as a comma-separated list of numbers 1-4 (or leave empty).');
				} else {
					$openCase['opencase_public_insight_levels'] = preg_replace('/\s+/', '', $levels);
				}
			}
			if (array_key_exists('journalCategoryId', $oc)) {
				if (!ctype_digit((string)$oc['journalCategoryId'])) {
					$errors['openCase.journalCategoryId'] = L10n::t('The document category must be a number.');
				} else {
					$openCase['opencase_journal_category_id'] = (string)$oc['journalCategoryId'];
				}
			}
			if (array_key_exists('journalDocumentType', $oc)) {
				$type = trim((string)$oc['journalDocumentType']);
				if ($type === '' || mb_strlen($type) > 64) {
					$errors['openCase.journalDocumentType'] = L10n::t('The document type is required (max. 64 characters).');
				} else {
					$openCase['opencase_journal_document_type'] = $type;
				}
			}
		}
		$notifyEmail = null;
		if (array_key_exists('notifications', $data)) {
			$given = is_array($data['notifications']) ? $data['notifications'] : [];
			if (array_key_exists('email', $given)) {
				if (!is_bool($given['email'])) {
					$errors['notifications.email'] = L10n::t('Invalid value.');
				} else {
					$notifyEmail = $given['email'];
				}
			}
		}
		$memberAccess = null;
		if (array_key_exists('attachments', $data)) {
			$given = is_array($data['attachments']) ? $data['attachments'] : [];
			if (array_key_exists('memberAccess', $given)) {
				if (!is_bool($given['memberAccess'])) {
					$errors['attachments.memberAccess'] = L10n::t('Invalid value.');
				} else {
					$memberAccess = $given['memberAccess'];
				}
			}
		}
		$itemNumbering = null;
		if (array_key_exists('itemNumbering', $data)) {
			if (!in_array($data['itemNumbering'], self::NUMBERING_SCHEMES, true)) {
				$errors['itemNumbering'] = L10n::t('Invalid value.');
			} else {
				$itemNumbering = $data['itemNumbering'];
			}
		}
		$signingMethod = null;
		if (array_key_exists('signingMethod', $data)) {
			if (!in_array($data['signingMethod'], self::SIGNING_METHODS, true)) {
				$errors['signingMethod'] = L10n::t('Invalid value.');
			} else {
				$signingMethod = $data['signingMethod'];
			}
		}
		if ($errors !== []) {
			throw new ValidationException($errors);
		}
		if ($signingMethod !== null) {
			$this->appConfig->setValueString(Application::APP_ID, self::KEY_SIGNING_METHOD, $signingMethod);
		}
		if ($itemNumbering !== null) {
			$this->appConfig->setValueString(Application::APP_ID, self::KEY_ITEM_NUMBERING, $itemNumbering);
		}
		if ($notifyEmail !== null) {
			$this->appConfig->setValueBool(Application::APP_ID, self::KEY_NOTIFY_EMAIL, $notifyEmail);
		}
		if ($memberAccess !== null) {
			$this->appConfig->setValueBool(Application::APP_ID, self::KEY_MEMBER_ATTACHMENT_ACCESS, $memberAccess);
		}
		foreach ($deadlines + $reminders as $key => $value) {
			$this->appConfig->setValueInt(Application::APP_ID, $key, $value);
		}
		foreach ($openCase as $key => $value) {
			$this->appConfig->setValueString(Application::APP_ID, $key, $value);
		}
		if (isset($name)) {
			$this->appConfig->setValueString(Application::APP_ID, self::KEY_MUNICIPALITY, $name);
		}
		foreach ($groups as $role => $gid) {
			$this->appConfig->setValueString(Application::APP_ID, 'group_' . $role, $gid);
		}
		return $this->getAll();
	}

	public function setMunicipalityName(string $name): void {
		$this->appConfig->setValueString(Application::APP_ID, self::KEY_MUNICIPALITY, $name);
	}
}
