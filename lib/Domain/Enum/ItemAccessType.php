<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Domain\Enum;

use OCA\OpenAgenda\L10n;
use OCP\IL10N;

enum ItemAccessType: string {
	/** Explicit read access to a closed item for a user who otherwise would not have it. */
	case Grant = 'grant';
	/** The user may not read the closed item, e.g. because of disqualification (inhabilitet). */
	case Exclude = 'exclude';

	public function label(?IL10N $l = null): string {
		$l ??= L10n::get();
		return match ($this) {
			self::Grant => $l->t('Access granted'),
			self::Exclude => $l->t('Excluded (disqualified)'),
		};
	}
}
