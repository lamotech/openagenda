<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Domain\Enum;

use OCA\OpenAgenda\L10n;
use OCP\IL10N;

enum ProtocolStatus: string {
	case Draft = 'draft';
	case Approved = 'approved';

	/**
	 * @param IL10N|null $l defaults to the current user's language; pass L10n::records() for official records
	 */
	public function label(?IL10N $l = null): string {
		$l ??= L10n::get();
		return match ($this) {
			self::Draft => $l->t('Draft'),
			self::Approved => $l->t('Approved'),
		};
	}
}
