<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Domain\Enum;

use OCA\OpenAgenda\L10n;
use OCP\IL10N;

enum DecisionType: string {
	case Approved = 'approved';
	case Rejected = 'rejected';
	case ApprovedWithAmendments = 'approved_with_amendments';
	case Postponed = 'postponed';
	case Referred = 'referred';

	/**
	 * @param IL10N|null $l defaults to the current user's language; pass L10n::records() for official records
	 */
	public function label(?IL10N $l = null): string {
		$l ??= L10n::get();
		return match ($this) {
			self::Approved => $l->t('Approved'),
			self::Rejected => $l->t('Rejected'),
			self::ApprovedWithAmendments => $l->t('Approved with amendments'),
			self::Postponed => $l->t('Postponed'),
			self::Referred => $l->t('Referred'),
		};
	}

	/** A decision text is mandatory because the type alone does not describe the outcome. */
	public function requiresText(): bool {
		return $this === self::ApprovedWithAmendments || $this === self::Referred;
	}

	/**
	 * Whether the case may be forwarded to another committee after this decision.
	 * A postponed item has not been treated and must be re-scheduled instead.
	 */
	public function allowsForwarding(): bool {
		return $this !== self::Postponed;
	}

	/** Concludes the political case when taken by the city council. */
	public function isConclusive(): bool {
		return in_array($this, [self::Approved, self::Rejected, self::ApprovedWithAmendments], true);
	}
}
