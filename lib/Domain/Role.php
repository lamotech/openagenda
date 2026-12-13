<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Domain;

use OCA\OpenAgenda\L10n;

enum Role: string {
	case Admin = 'admin';
	case Secretary = 'secretary';
	case Caseworker = 'caseworker';
	case Politician = 'politician';

	public function label(): string {
		$l = L10n::get();
		return match ($this) {
			self::Admin => $l->t('Administrator'),
			self::Secretary => $l->t('Secretariat'),
			self::Caseworker => $l->t('Caseworker'),
			self::Politician => $l->t('Politician'),
		};
	}
}
