<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Domain\Enum;

use OCA\OpenAgenda\L10n;
use OCP\IL10N;

/**
 * Approval workflow for agenda items: draft -> submitted -> approved -> published.
 * A secretary may reject a submitted item (back to draft) or reopen an approved,
 * not yet published item (back to draft).
 */
enum AgendaItemStatus: string {
	case Draft = 'draft';
	case Submitted = 'submitted';
	case Approved = 'approved';
	case Published = 'published';

	/**
	 * @param IL10N|null $l defaults to the current user's language; pass L10n::records() for official records
	 */
	public function label(?IL10N $l = null): string {
		$l ??= L10n::get();
		return match ($this) {
			self::Draft => $l->t('Draft'),
			self::Submitted => $l->t('Submitted'),
			self::Approved => $l->t('Approved'),
			self::Published => $l->t('Published'),
		};
	}

	/** @return list<self> */
	public function allowedTransitions(): array {
		return match ($this) {
			self::Draft => [self::Submitted],
			self::Submitted => [self::Approved, self::Draft],
			self::Approved => [self::Published, self::Draft],
			self::Published => [],
		};
	}

	public function canTransitionTo(self $target): bool {
		return in_array($target, $this->allowedTransitions(), true);
	}

	/** Can be included on a published agenda. */
	public function isReadyForAgenda(): bool {
		return $this === self::Approved || $this === self::Published;
	}
}
