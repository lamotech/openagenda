<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Domain\Enum;

use OCA\OpenAgenda\L10n;
use OCP\IL10N;

enum PoliticalCaseStatus: string {
	case Open = 'open';
	case Decided = 'decided';

	/**
	 * @param IL10N|null $l defaults to the current user's language; pass L10n::records() for official records
	 * @psalm-api
	 */
	public function label(?IL10N $l = null): string {
		$l ??= L10n::get();
		return match ($this) {
			self::Open => $l->t('Open'),
			self::Decided => $l->t('Decided'),
		};
	}
}
