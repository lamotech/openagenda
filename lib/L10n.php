<?php

declare(strict_types=1);

namespace OCA\OpenAgenda;

use OCA\OpenAgenda\AppInfo\Application;
use OCP\IL10N;
use OCP\L10N\IFactory;
use OCP\Server;

/**
 * Translation access for code that cannot take IL10N through dependency
 * injection (enums, domain rules, exceptions, mappers).
 *
 * Source strings are English; translations live in l10n/<lang>.json.
 *
 * - t()/get(): the current user's language, for UI texts and API messages.
 * - records(): the fixed language of official records (agenda snapshots,
 *   protocols, publications, journalized documents). These are hashed and
 *   archived, so their wording must not depend on who generated them.
 */
final class L10n {
	public const RECORDS_LANGUAGE = 'da';

	public static function get(): IL10N {
		return Server::get(IFactory::class)->get(Application::APP_ID);
	}

	public static function records(): IL10N {
		return Server::get(IFactory::class)->get(Application::APP_ID, self::RECORDS_LANGUAGE);
	}

	/**
	 * @param list<string|int> $parameters sprintf-style parameters
	 */
	public static function t(string $text, array $parameters = []): string {
		return self::get()->t($text, $parameters);
	}
}
