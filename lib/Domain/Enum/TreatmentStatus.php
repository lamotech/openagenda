<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Domain\Enum;

use OCA\OpenAgenda\L10n;
use OCP\IL10N;

enum TreatmentStatus: string {
	case Pending = 'pending';
	case Decided = 'decided';
	case Forwarded = 'forwarded';

	/**
	 * @param IL10N|null $l defaults to the current user's language; pass L10n::records() for official records
	 */
	public function label(?IL10N $l = null): string {
		$l ??= L10n::get();
		return match ($this) {
			self::Pending => $l->t('Awaiting decision'),
			self::Decided => $l->t('Considered'),
			self::Forwarded => $l->t('Forwarded'),
		};
	}
}
