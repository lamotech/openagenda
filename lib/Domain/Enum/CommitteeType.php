<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Domain\Enum;

use OCA\OpenAgenda\L10n;
use OCP\IL10N;

enum CommitteeType: string {
	case StandingCommittee = 'standing_committee';
	case FinanceCommittee = 'finance_committee';
	case CityCouncil = 'city_council';
	case SpecialCommittee = 'special_committee';

	/**
	 * @param IL10N|null $l defaults to the current user's language; pass L10n::records() for official records
	 */
	public function label(?IL10N $l = null): string {
		$l ??= L10n::get();
		return match ($this) {
			self::StandingCommittee => $l->t('Standing committee'),
			self::FinanceCommittee => $l->t('Finance committee'),
			self::CityCouncil => $l->t('City council'),
			self::SpecialCommittee => $l->t('Special committee'),
		};
	}
}
