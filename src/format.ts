import { locale, t } from './l10n'

const dateTimeFormat = new Intl.DateTimeFormat(locale, { dateStyle: 'long', timeStyle: 'short', timeZone: 'Europe/Copenhagen' })
const dateFormat = new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeZone: 'Europe/Copenhagen' })

export function formatDateTime(ts?: number | null): string {
	return ts ? dateTimeFormat.format(new Date(ts * 1000)) : '–'
}

export function formatDate(ts?: number | null): string {
	return ts ? dateFormat.format(new Date(ts * 1000)) : '–'
}

const TZ = 'Europe/Copenhagen'
const fullDateFormat = new Intl.DateTimeFormat(locale, { dateStyle: 'full', timeZone: TZ })
const timeFormat = new Intl.DateTimeFormat(locale, { hour: '2-digit', minute: '2-digit', timeZone: TZ })
const weekdayFormat = new Intl.DateTimeFormat(locale, { weekday: 'short', timeZone: TZ })
const monthFormat = new Intl.DateTimeFormat(locale, { month: 'short', timeZone: TZ })
const dayFormat = new Intl.DateTimeFormat(locale, { day: 'numeric', timeZone: TZ })
const dayKeyFormat = new Intl.DateTimeFormat('en-CA', { year: 'numeric', month: '2-digit', day: '2-digit', timeZone: TZ })
const relativeFormat = new Intl.RelativeTimeFormat(locale, { numeric: 'auto' })

/**
 * E.g. "torsdag den 3. december 2026".
 * @param ts timestamp in seconds
 */
export function formatFullDate(ts: number): string {
	return fullDateFormat.format(new Date(ts * 1000))
}

/**
 * Time of day, e.g. "13.00".
 * @param ts timestamp in seconds
 */
export function formatTime(ts: number): string {
	return timeFormat.format(new Date(ts * 1000))
}

/**
 * Parts for a date tile: short weekday, day of month and short month (without trailing dots).
 * @param ts timestamp in seconds
 */
export function dateTile(ts: number): { weekday: string, day: string, month: string } {
	const date = new Date(ts * 1000)
	const clean = (text: string) => text.replace(/\.$/, '')
	return { weekday: clean(weekdayFormat.format(date)), day: clean(dayFormat.format(date)), month: clean(monthFormat.format(date)) }
}

/**
 * Calendar day (YYYY-MM-DD, Danish time) for grouping.
 * @param ts timestamp in seconds
 */
export function dayKey(ts: number): string {
	return dayKeyFormat.format(new Date(ts * 1000))
}

/**
 * The day relative to today: "i dag", "i morgen", "i går", "om 3 dage", "for 2 dage siden".
 * @param ts timestamp in seconds
 * @param now current time in seconds
 */
export function relativeDay(ts: number, now: number): string {
	const days = Math.round((Date.parse(dayKey(ts)) - Date.parse(dayKey(now))) / 86400000)
	return relativeFormat.format(days, 'day')
}

export const decisionTypes = [
	{ value: 'approved', label: t('Approved') },
	{ value: 'approved_with_amendments', label: t('Approved with amendments') },
	{ value: 'rejected', label: t('Rejected') },
	{ value: 'postponed', label: t('Postponed') },
	{ value: 'referred', label: t('Referred') },
]

export const committeeTypes = [
	{ value: 'standing_committee', label: t('Standing committee') },
	{ value: 'finance_committee', label: t('Finance committee') },
	{ value: 'city_council', label: t('City council') },
	{ value: 'special_committee', label: t('Special committee') },
]

export const auditLabels: Record<string, string> = {
	'committee.created': t('Committee created'),
	'committee.updated': t('Committee changed'),
	'committee.deleted': t('Committee deleted'),
	'meeting.created': t('Meeting created'),
	'meeting.updated': t('Meeting changed'),
	'meeting.deleted': t('Meeting deleted'),
	'meeting.status_changed': t('Meeting status changed'),
	'political_case.created': t('Political case created'),
	'agenda_item.created': t('Agenda item created'),
	'agenda_item.updated': t('Agenda item changed'),
	'agenda_item.deleted': t('Agenda item deleted'),
	'agenda_item.submitted': t('Submitted for approval'),
	'agenda_item.approved': t('Approved'),
	'agenda_item.rejected': t('Item rejected'),
	'agenda_item.published': t('Published'),
	'agenda_item.reordered': t('Order changed'),
	'agenda_item.forwarded': t('Forwarded to another committee'),
	'agenda.published': t('Agenda published'),
	'decision.registered': t('Decision registered'),
	'decision.changed': t('Decision changed'),
	'protocol.generated': t('Protocol generated'),
	'protocol.approved': t('Protocol approved'),
	'protocol.signed': t('Protocol signed'),
	'follow_up.created': t('Follow-up created'),
	'follow_up.updated': t('Follow-up changed'),
	'follow_up.status_changed': t('Follow-up status changed'),
	'follow_up.deleted': t('Follow-up deleted'),
	'protocol.journalized': t('Journalized in OpenCase'),
	'protocol.journalization_failed': t('Journalization failed'),
	'publication.published': t('Made public'),
	'publication.withdrawn': t('Publication withdrawn'),
	'committee_member.added': t('Committee member added'),
	'committee_member.removed': t('Committee member removed'),
	'item_access.granted': t('Access granted to item'),
	'item_access.excluded': t('User excluded from item'),
	'item_access.revoked': t('Access rule removed'),
	'politician.added': t('Politician registered'),
	'politician.removed': t('Politician removed'),
	'politician.party_changed': t('Party changed'),
	'calendar.link_created': t('Calendar link created'),
	'calendar.link_renewed': t('Calendar link renewed'),
	'calendar.link_revoked': t('Calendar link turned off'),
	'attachment.downloaded': t('Attachment opened'),
}

/**
 * Datetime-local string (local time) <-> Date helpers for forms.
 * @param date Date to serialise (or null)
 */
export function toIso(date: Date | null): string | null {
	return date ? date.toISOString() : null
}

/**
 * Label of a decision type in the user's language. Records (snapshots,
 * protocols, publications) store the label in the records language, so the
 * UI translates by type and falls back to the stored label.
 * @param type decision type
 * @param fallback stored label
 */
export function decisionLabel(type?: string | null, fallback?: string | null): string {
	return decisionTypes.find(d => d.value === type)?.label ?? fallback ?? ''
}
