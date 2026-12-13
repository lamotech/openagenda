<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import FullCalendar from '@fullcalendar/vue3'
import type { CalendarOptions, DatesSetArg, DateSelectArg, EventClickArg, EventInput, EventMountArg } from '@fullcalendar/core'
import allLocales from '@fullcalendar/core/locales-all'
import dayGridPlugin from '@fullcalendar/daygrid'
import interactionPlugin from '@fullcalendar/interaction'
import listPlugin from '@fullcalendar/list'
import multiMonthPlugin from '@fullcalendar/multimonth'
import timeGridPlugin from '@fullcalendar/timegrid'
import { getFirstDay, getLanguage } from '@nextcloud/l10n'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import { mdiChevronLeft, mdiChevronRight, mdiViewAgenda, mdiViewComfy, mdiViewDay, mdiViewModule, mdiViewWeek } from '@mdi/js'
import { useRouter } from 'vue-router'
import ErrorNote from './ErrorNote.vue'
import FormSelect from './FormSelect.vue'
import MeetingFormDialog from './MeetingFormDialog.vue'
import { get, toApiError, type ApiError } from '../api'
import { formatDateTime } from '../format'
import { can } from '../store'
import { t } from '../l10n'
import type { Committee, Meeting } from '../types'

/**
 * Meetings as a calendar (like the Nextcloud Calendar app) with day, week,
 * month, year and list views. The view and the shown date are kept in the URL
 * (?view=month&date=2026-12-01) so returning from a meeting restores them.
 *
 * With `committeeId` the calendar is fixed to that committee: the committee
 * filter is hidden and new meetings are created for it.
 */
const props = defineProps<{ committeeId?: string }>()

type ViewId = 'day' | 'week' | 'month' | 'year' | 'list'

const views: { id: ViewId, fcView: string, label: string, icon: string }[] = [
	{ id: 'day', fcView: 'timeGridDay', label: t('Day'), icon: mdiViewDay },
	{ id: 'week', fcView: 'timeGridWeek', label: t('Week'), icon: mdiViewWeek },
	{ id: 'month', fcView: 'dayGridMonth', label: t('Month'), icon: mdiViewModule },
	{ id: 'year', fcView: 'multiMonthYear', label: t('Year'), icon: mdiViewComfy },
	{ id: 'list', fcView: 'listMonth', label: t('List'), icon: mdiViewAgenda },
]
const VIEW_STORAGE_KEY = 'openagenda.meetings.view'

const router = useRouter()
const query = new URLSearchParams(window.location.search)
const initialView = (views.find(v => v.id === query.get('view'))
	?? views.find(v => v.id === window.localStorage.getItem(VIEW_STORAGE_KEY))
	?? views[2]) as typeof views[number]
const initialDate = /^\d{4}-\d{2}-\d{2}$/.test(query.get('date') ?? '') ? query.get('date') as string : undefined

const calendar = ref<InstanceType<typeof FullCalendar> | null>(null)
const view = ref<ViewId>(initialView.id)
const currentView = computed(() => views.find(v => v.id === view.value) ?? views[2])
const title = ref('')
const loading = ref(false)
const error = ref<ApiError | null>(null)
/** Time interval selected in the calendar for a new meeting (dialog open when set). */
const newMeeting = ref<{ startsAt: Date, endsAt: Date } | null>(null)

const committees = ref<{ value: string, label: string }[]>([])
const committeeId = ref(props.committeeId ?? '')
const statuses = [
	{ value: '', label: t('All statuses') },
	{ value: 'planned,agenda_preparation', label: t('Not yet sent out') },
	{ value: 'planned', label: t('Planned') },
	{ value: 'agenda_preparation', label: t('Agenda in preparation') },
	{ value: 'agenda_published', label: t('Agenda published') },
	{ value: 'in_progress', label: t('Meeting in progress') },
	{ value: 'completed', label: t('Completed') },
]
// The status filter can be given in the URL (?status=…), e.g. from the dashboard's key figures.
const status = ref(statuses.some(s => s.value === query.get('status')) ? query.get('status') as string : '')

/*
 * Each committee gets its own colour, like calendars in the Calendar app.
 * Colours are handed out in the order the committees were created, so every
 * committee has a distinct colour and existing colours do not change when a
 * new committee is added. All colours are dark enough for white text.
 */
const palette = ['#0082c9', '#c9302c', '#2d7d32', '#8e44ad', '#d35400', '#00796b', '#3949ab', '#ad1457', '#6d4c41', '#7b8a00', '#0277bd', '#5d4037']
const colors = new Map<string, string>()

function colorForIndex(index: number): string {
	if (index < palette.length) {
		return palette[index]
	}
	// Beyond the palette: spread hues by the golden angle.
	return `hsl(${Math.round((index * 137.508) % 360)}, 60%, 38%)`
}

function committeeColor(id: string): string {
	if (!colors.has(id)) {
		colors.set(id, colorForIndex(colors.size))
	}
	return colors.get(id) as string
}

// Committees (incl. inactive) are loaded before the first meetings so the colours are assigned in a stable order.
const committeesLoaded = get<Committee[]>('/committees').then((list) => {
	[...list]
		.sort((a, b) => (a.createdAt - b.createdAt) || String(a.id).localeCompare(String(b.id)))
		.forEach(c => committeeColor(c.id))
	committees.value = [{ value: '', label: t('All committees') }, ...list.map(c => ({ value: c.id, label: c.name }))]
}).catch((e) => {
	error.value = toApiError(e)
})

function api() {
	return calendar.value?.getApi()
}

async function fetchMeetings(info: { start: Date, end: Date }): Promise<EventInput[]> {
	await committeesLoaded
	error.value = null
	try {
		const meetings = await get<Meeting[]>('/meetings', {
			committeeId: committeeId.value || undefined,
			status: status.value || undefined,
			from: Math.floor(info.start.getTime() / 1000),
			to: Math.floor(info.end.getTime() / 1000) - 1,
		})
		return meetings.map((m) => ({
			id: m.id,
			title: m.committee.name + ' – ' + m.title,
			start: new Date(m.startsAt * 1000),
			end: m.endsAt ? new Date(m.endsAt * 1000) : undefined,
			backgroundColor: committeeColor(m.committee.id),
			borderColor: committeeColor(m.committee.id),
			textColor: '#fff',
			classNames: m.status === 'completed' ? ['oa-meeting--completed'] : [],
			extendedProps: { meeting: m },
		}))
	} catch (e) {
		error.value = toApiError(e)
		return []
	}
}

function onDatesSet(arg: DatesSetArg) {
	title.value = arg.view.title
	const date = arg.view.currentStart
	const iso = `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`
	const url = new URL(window.location.href)
	url.searchParams.set('view', view.value)
	url.searchParams.set('date', iso)
	if (status.value) {
		url.searchParams.set('status', status.value)
	} else {
		url.searchParams.delete('status')
	}
	// Keep vue-router's history state; a router navigation would remount the view.
	window.history.replaceState(window.history.state, '', url)
}

function onEventDidMount(arg: EventMountArg) {
	const m = arg.event.extendedProps.meeting
	// The selection placeholder (selectMirror) is also rendered as an event, without a meeting.
	if (arg.isMirror || !m) {
		return
	}
	arg.el.title = [
		m.committee.name + ' – ' + m.title,
		formatDateTime(m.startsAt) + (m.location ? ', ' + m.location : ''),
		m.statusLabel,
	].join('\n')
}

const HOUR = 60 * 60 * 1000
/** Start time used when a whole day is selected (month and year views). */
const DEFAULT_START_HOUR = 9

/**
 * A click or drag in the calendar opens the create dialog with the selected
 * interval. A single click on a time slot gives a one-hour meeting; a selected
 * day (no time) starts at 09:00.
 * @param arg the selection from FullCalendar
 */
function onSelect(arg: DateSelectArg) {
	let startsAt = arg.start
	let endsAt = arg.end
	if (arg.allDay) {
		startsAt = new Date(arg.start)
		startsAt.setHours(DEFAULT_START_HOUR, 0, 0, 0)
		endsAt = new Date(startsAt.getTime() + HOUR)
	} else if (endsAt.getTime() - startsAt.getTime() < HOUR) {
		endsAt = new Date(startsAt.getTime() + HOUR)
	}
	newMeeting.value = { startsAt, endsAt }
}

function closeNewMeeting() {
	newMeeting.value = null
	api()?.unselect()
}

function onMeetingCreated() {
	closeNewMeeting()
	api()?.refetchEvents()
}

function onEventClick(arg: EventClickArg) {
	arg.jsEvent.preventDefault()
	router.push({ name: 'meeting', params: { id: arg.event.id } })
}

const options: CalendarOptions = {
	plugins: [dayGridPlugin, timeGridPlugin, listPlugin, multiMonthPlugin, interactionPlugin],
	locales: allLocales,
	locale: getLanguage().replace('_', '-').toLowerCase(),
	firstDay: getFirstDay(),
	initialView: initialView.fcView,
	initialDate,
	headerToolbar: false,
	contentHeight: 'auto',
	views: {
		timeGridDay: { contentHeight: 640 },
		timeGridWeek: { contentHeight: 640 },
	},
	scrollTime: '07:00:00',
	allDaySlot: false,
	nowIndicator: true,
	navLinks: true,
	dayMaxEvents: true,
	eventDisplay: 'block',
	eventTimeFormat: { hour: '2-digit', minute: '2-digit', hour12: false },
	slotLabelFormat: { hour: '2-digit', minute: '2-digit', hour12: false },
	noEventsContent: t('No meetings in this period.'),
	events: (info, success) => {
		fetchMeetings(info).then(success)
	},
	loading: (isLoading: boolean) => {
		loading.value = isLoading
	},
	// Selecting a date/time creates a meeting (only for users who may create meetings).
	selectable: can('manageMeetings'),
	selectMirror: true,
	unselectAuto: false,
	select: onSelect,
	datesSet: onDatesSet,
	eventDidMount: onEventDidMount,
	eventClick: onEventClick,
	// A click on a day number (navLinks) opens that day in the day view.
	navLinkDayClick: (date: Date) => {
		view.value = 'day'
		api()?.changeView('timeGridDay', date)
	},
}

watch(view, (id) => {
	window.localStorage.setItem(VIEW_STORAGE_KEY, id)
	const target = views.find(v => v.id === id)
	if (target && api()?.view.type !== target.fcView) {
		api()?.changeView(target.fcView)
	}
})

watch([committeeId, status], () => {
	const url = new URL(window.location.href)
	if (status.value) {
		url.searchParams.set('status', status.value)
	} else {
		url.searchParams.delete('status')
	}
	window.history.replaceState(window.history.state, '', url)
	api()?.refetchEvents()
})
</script>

<template>
	<div>
		<div :class="$style.toolbar">
			<div :class="$style.navigation">
				<NcButton variant="tertiary" :aria-label="t('Previous period')" @click="api()?.prev()">
					<template #icon>
						<NcIconSvgWrapper :path="mdiChevronLeft" />
					</template>
				</NcButton>
				<NcButton @click="api()?.today()">
					{{ t('Today') }}
				</NcButton>
				<NcButton variant="tertiary" :aria-label="t('Next period')" @click="api()?.next()">
					<template #icon>
						<NcIconSvgWrapper :path="mdiChevronRight" />
					</template>
				</NcButton>
				<h3 :class="$style.title">
					{{ title }}
				</h3>
				<NcLoadingIcon v-if="loading" :size="20" />
			</div>
			<NcActions :menu-name="currentView.label" :aria-label="t('Select view')" force-name>
				<template #icon>
					<NcIconSvgWrapper :path="currentView.icon" />
				</template>
				<NcActionButton v-for="v in views"
					:key="v.id"
					v-model="view"
					type="radio"
					:value="v.id"
					close-after-click>
					<template #icon>
						<NcIconSvgWrapper :path="v.icon" />
					</template>
					{{ v.label }}
				</NcActionButton>
			</NcActions>
		</div>

		<div :class="$style.filters">
			<FormSelect v-if="!props.committeeId"
				v-model="committeeId"
				:label="t('Committee')"
				:options="committees" />
			<FormSelect v-model="status" :label="t('Status')" :options="statuses" />
		</div>
		<ErrorNote :error="error" />

		<div :class="$style.calendar">
			<FullCalendar ref="calendar" :options="options" />
		</div>
		<p v-if="can('manageMeetings')" :class="$style.hint">
			{{ t('Click or drag in the calendar to create a meeting at that time.') }}
		</p>

		<MeetingFormDialog v-if="newMeeting"
			:starts-at="newMeeting.startsAt"
			:ends-at="newMeeting.endsAt"
			:committee-id="committeeId"
			@saved="onMeetingCreated"
			@close="closeNewMeeting" />
	</div>
</template>

<style module>
.toolbar {
	display: flex;
	justify-content: space-between;
	align-items: center;
	flex-wrap: wrap;
	gap: 8px;
	margin-bottom: 8px;
}

.navigation {
	display: flex;
	align-items: center;
	gap: 4px;
}

.title {
	margin: 0 0 0 12px;
	font-size: 1.3em;
	text-transform: capitalize;
}

.filters {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
	gap: 12px;
	max-width: 640px;
	margin-bottom: 8px;
}

/* FullCalendar themed with Nextcloud variables (as the Calendar app does). */
.calendar {
	--fc-border-color: var(--color-border);
	--fc-page-bg-color: var(--color-main-background);
	--fc-neutral-bg-color: var(--color-background-dark);
	--fc-neutral-text-color: var(--color-text-maxcontrast);
	--fc-list-event-hover-bg-color: var(--color-background-hover);
	--fc-today-bg-color: var(--color-primary-element-light);
	--fc-now-indicator-color: var(--color-error);
	--fc-event-border-color: transparent;
	--fc-small-font-size: 0.85em;
	color: var(--color-main-text);
}

.calendar :global(.fc a) {
	color: inherit;
}

.calendar :global(.fc-event) {
	cursor: pointer;
}

.calendar :global(.fc-col-header-cell-cushion),
.calendar :global(.fc-daygrid-day-number),
.calendar :global(.fc-list-day-text),
.calendar :global(.fc-list-day-side-text) {
	text-transform: capitalize;
}

.calendar :global(.fc-day-today .fc-daygrid-day-number) {
	background: var(--color-primary-element);
	color: var(--color-primary-element-text);
	border-radius: var(--border-radius-pill, 16px);
	padding: 2px 8px;
	margin: 2px;
}

.calendar :global(.fc-multimonth-title) {
	text-transform: capitalize;
	font-size: 1.1em;
}

.hint {
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
}

.calendar :global(.fc-highlight) {
	background: var(--color-primary-element-light);
}

.calendar :global(.oa-meeting--completed) {
	opacity: 0.6;
}
</style>
