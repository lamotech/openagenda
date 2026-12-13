import { getCanonicalLocale, translate, translatePlural } from '@nextcloud/l10n'

/**
 * Translation helpers bound to this app. Source strings are English;
 * translations live in l10n/<lang>.json (loaded by Nextcloud with the app scripts).
 * Placeholders are not HTML-escaped because Vue already escapes interpolated text.
 */
type Vars = Record<string, string | number>

const options = { escape: false, sanitize: false }

export function t(text: string, vars?: Vars): string {
	return translate('openagenda', text, vars, undefined, options)
}

export function n(singular: string, plural: string, count: number, vars?: Vars): string {
	return translatePlural('openagenda', singular, plural, count, vars, options)
}

/** BCP 47 locale of the current user (falls back to the browser), for Intl formatters. */
export const locale = getCanonicalLocale() || undefined
