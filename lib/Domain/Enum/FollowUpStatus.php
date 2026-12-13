<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Domain\Enum;

use OCA\OpenAgenda\L10n;
use OCP\IL10N;

enum FollowUpStatus: string {
	case Open = 'open';
	case InProgress = 'in_progress';
	case Done = 'done';
	case Cancelled = 'cancelled';

	public function isActive(): bool {
		return $this === self::Open || $this === self::InProgress;
	}

	public function label(?IL10N $l = null): string {
		$l ??= L10n::get();
		return match ($this) {
			self::Open => $l->t('Not started'),
			self::InProgress => $l->t('In progress'),
			self::Done => $l->t('Done'),
			self::Cancelled => $l->t('Cancelled'),
		};
	}

	/** @return list<string> */
	public static function active(): array {
		return [self::Open->value, self::InProgress->value];
	}
}
