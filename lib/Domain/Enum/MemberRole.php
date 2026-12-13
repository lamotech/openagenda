<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Domain\Enum;

use OCA\OpenAgenda\L10n;
use OCP\IL10N;

enum MemberRole: string {
	case Chair = 'chair';
	case ViceChair = 'vice_chair';
	case Member = 'member';
	case Substitute = 'substitute';

	/** Display order in member lists: chair, vice chair, members, substitutes. */
	public function rank(): int {
		return match ($this) {
			self::Chair => 1,
			self::ViceChair => 2,
			self::Member => 3,
			self::Substitute => 4,
		};
	}

	public function label(?IL10N $l = null): string {
		$l ??= L10n::get();
		return match ($this) {
			self::Chair => $l->t('Chair'),
			self::ViceChair => $l->t('Vice chair'),
			self::Member => $l->t('Member'),
			self::Substitute => $l->t('Substitute'),
		};
	}
}
