<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import NcActionRouter from '@nextcloud/vue/components/NcActionRouter'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import {
	mdiAlertCircleOutline,
	mdiCalendarCheckOutline,
	mdiCalendarMonthOutline,
	mdiCalendarPlus,
	mdiCheckCircleOutline,
	mdiChevronRight,
	mdiClipboardCheckOutline,
	mdiClockOutline,
	mdiDraw,
	mdiEarth,
	mdiFileDocumentEditOutline,
	mdiFileDocumentOutline,
	mdiFilePlusOutline,
	mdiPencilOutline,
	mdiPlus,
	mdiSendOutline,
	mdiServerNetwork,
	mdiUndoVariant,
} from '@mdi/js'
import type { RouteLocationRaw } from 'vue-router'
import ErrorNote from '../components/ErrorNote.vue'
import PageHeader from '../components/PageHeader.vue'
import StatusBadge from '../components/StatusBadge.vue'
import { get, toApiError, type ApiError } from '../api'
import { dateTile, dayKey, formatDate, formatFullDate, formatTime, relativeDay } from '../format'
import { can, session } from '../store'
import { n, t } from '../l10n'
import type { Dashboard, DashboardTask, Meeting } from '../types'

const LIST_LIMIT = 6

const data = ref<Dashboard | null>(null)
const loading = ref(true)
const error = ref<ApiError | null>(null)

onMounted(async () => {
	try {
		data.value = await get('/dashboard')
	} catch (e) {
		error.value = toApiError(e)
	} finally {
		loading.value = false
	}
})

const subtitle = computed(() => [session.me?.municipalityName, data.value ? formatFullDate(data.value.now) : null].filter(Boolean).join(' · '))

/* ---- Create menu: one primary button, content by permissions ---- */
const canCreateMeeting = computed(() => can('manageMeetings'))
const canCreateItem = computed(() => can('searchOpenCase'))

/* ---- Key figures ---- */
interface KpiView { id: string, count: number, label: string, icon: string, to: RouteLocationRaw }
const kpiDefinitions: Record<string, Omit<KpiView, 'id' | 'count'>> = {
	upcoming: { label: t('Upcoming meetings'), icon: mdiCalendarMonthOutline, to: { name: 'meetings', query: { view: 'list' } } },
	preparation: { label: t('In preparation'), icon: mdiPencilOutline, to: { name: 'meetings', query: { view: 'list', status: 'planned,agenda_preparation' } } },
	published: { label: t('Agendas sent out'), icon: mdiCalendarCheckOutline, to: { name: 'meetings', query: { view: 'list', status: 'agenda_published' } } },
	awaiting: { label: t('Awaiting approval'), icon: mdiClipboardCheckOutline, to: { name: 'items', query: { filter: 'awaiting' } } },
	drafts: { label: t('My drafts'), icon: mdiFileDocumentOutline, to: { name: 'items', query: { filter: 'mine', status: 'draft' } } },
	overdueFollowUps: { label: t('Overdue follow-ups'), icon: mdiAlertCircleOutline, to: { name: 'follow-ups', query: { filter: 'overdue' } } },
	myFollowUps: { label: t('My follow-ups'), icon: mdiCheckCircleOutline, to: { name: 'follow-ups', query: { filter: 'mine' } } },
}
const kpis = computed<KpiView[]>(() => (data.value?.kpis ?? [])
	.filter(k => kpiDefinitions[k.id])
	.map(k => ({ id: k.id, count: k.count, ...kpiDefinitions[k.id] })))

/* ---- Upcoming meetings, grouped by day ---- */
const meetingFilter = ref<'all' | 'preparation' | 'published'>('all')
const meetingFilters = [
	{ id: 'all', label: t('All') },
	{ id: 'preparation', label: t('Preparation') },
	{ id: 'published', label: t('Sent out') },
] as const
const filteredMeetings = computed<Meeting[]>(() => (data.value?.upcomingMeetings ?? []).filter((m) => {
	if (meetingFilter.value === 'preparation') return m.status === 'planned' || m.status === 'agenda_preparation'
	if (meetingFilter.value === 'published') return m.status === 'agenda_published' || m.status === 'in_progress'
	return true
}))
const meetingDays = computed(() => {
	const days: { key: string, tile: ReturnType<typeof dateTile>, meetings: Meeting[] }[] = []
	for (const meeting of filteredMeetings.value.slice(0, LIST_LIMIT)) {
		const key = dayKey(meeting.startsAt)
		const last = days[days.length - 1]
		if (last?.key === key) {
			last.meetings.push(meeting)
		} else {
			days.push({ key, tile: dateTile(meeting.startsAt), meetings: [meeting] })
		}
	}
	return days
})

/* ---- Tasks that need attention ---- */
interface TaskView { id: string, tone: string, icon: string, title: string, context: string, hint: string, to: RouteLocationRaw }
const toneIcon: Record<string, string> = { danger: mdiAlertCircleOutline, warning: mdiClockOutline, info: mdiClipboardCheckOutline, success: mdiCheckCircleOutline }
const showAllTasks = ref(false)

function meetingLink(task: DashboardTask, tab = 'agenda'): RouteLocationRaw {
	return { name: 'meeting', params: { id: task.meeting!.id }, hash: '#tab-' + tab }
}

function describe(task: DashboardTask): TaskView {
	const now = data.value!.now
	// Which fields a task has depends on its kind (see DashboardService).
	const meeting = task.meeting!
	const item = task.item!
	const dueAt = task.dueAt ?? 0
	const context = task.meeting ? task.meeting.committeeName + ' – ' + task.meeting.title : ''
	const meetingDate = task.meeting ? t('Meeting {date}', { date: relativeDay(task.meeting.startsAt, now) }) : ''
	const deadline = task.dueAt ? relativeDay(task.dueAt, now) : ''
	const base = { id: task.id, tone: task.tone, icon: toneIcon[task.tone] ?? mdiAlertCircleOutline, context }
	switch (task.kind) {
	case 'meeting_not_completed':
		return { ...base, title: t('Meeting not completed'), hint: t('The meeting date has passed ({date})', { date: formatDate(meeting.startsAt) }), to: meetingLink(task) }
	case 'send_out_overdue':
		return { ...base, icon: mdiSendOutline, title: t('Deadline for sending out exceeded'), hint: t('Overdue since {date}', { date: formatDate(dueAt) }), to: meetingLink(task) }
	case 'send_out_due':
		return { ...base, icon: mdiSendOutline, title: t('Deadline for sending out is approaching'), hint: t('Send out by {date}', { date: deadline }), to: meetingLink(task) }
	case 'agenda_changed':
		return { ...base, icon: mdiSendOutline, title: t('Changes to the agenda have not been sent out'), hint: meetingDate, to: meetingLink(task) }
	case 'items_awaiting_approval':
		return { ...base, title: n('%n agenda item awaits approval', '%n agenda items await approval', task.count ?? 0), hint: meetingDate, to: meetingLink(task) }
	case 'protocol_not_approved':
		return { ...base, icon: mdiFileDocumentEditOutline, title: task.protocolExists ? t('Decision protocol awaits approval') : t('Decision protocol has not been generated'), hint: t('Meeting held {date}', { date: formatDate(meeting.startsAt) }), to: meetingLink(task, 'protocol') }
	case 'protocol_signature':
		return { ...base, icon: mdiDraw, title: t('Sign the decision protocol'), hint: t('Version {version} approved {date}', { version: task.version ?? '?', date: formatDate(task.approvedAt ?? 0) }), to: meetingLink(task, 'protocol') }
	case 'ready_to_publicize':
		return { ...base, icon: mdiEarth, title: t('Decision protocol ready to be made public'), hint: t('Ready'), to: meetingLink(task, 'publication') }
	case 'journalization_failed':
		return { ...base, title: t('Journalization in OpenCase failed'), hint: t('Try again from the decision protocol'), to: meetingLink(task, 'protocol') }
	case 'item_returned':
		return { ...base, icon: mdiUndoVariant, title: t('Returned: {item}', { item: item.title }), hint: t('Reason: {reason}', { reason: task.reason ?? '' }), to: { name: 'item', params: { id: item.id } } }
	case 'submission_overdue':
		return { ...base, title: t('Submission deadline exceeded: {item}', { item: item.title }), hint: t('Overdue since {date}', { date: formatDate(dueAt) }), to: { name: 'item', params: { id: item.id } } }
	case 'submission_due':
		return { ...base, title: t('Submission deadline is approaching: {item}', { item: item.title }), hint: t('Submit by {date}', { date: deadline }), to: { name: 'item', params: { id: item.id } } }
	case 'agenda_new':
		return { ...base, icon: mdiFileDocumentOutline, title: t('New agenda'), hint: meetingDate, to: meetingLink(task) }
	case 'agenda_updated':
		return { ...base, icon: mdiFileDocumentOutline, title: t('Agenda changed (version {version})', { version: task.version ?? '?' }), hint: meetingDate, to: meetingLink(task) }
	case 'opencase_unavailable':
		return { ...base, icon: mdiServerNetwork, title: t('OpenCase is not available'), hint: t('The OpenCase app is not enabled on this server.'), to: { name: 'settings' } }
	default:
		return { ...base, title: task.kind, hint: '', to: { name: 'dashboard' } }
	}
}
const tasks = computed<TaskView[]>(() => (data.value?.attention ?? []).map(describe))
const visibleTasks = computed(() => showAllTasks.value ? tasks.value : tasks.value.slice(0, LIST_LIMIT))
</script>

<template>
	<div :class="$style.page">
		<PageHeader :title="t('Overview')" :subtitle="subtitle">
			<NcActions v-if="canCreateMeeting || canCreateItem"
				:menu-name="t('Create')"
				variant="primary"
				force-menu
				force-name>
				<template #icon>
					<NcIconSvgWrapper :path="mdiPlus" />
				</template>
				<NcActionRouter v-if="canCreateMeeting" :to="{ name: 'meeting-new' }" :name="t('New meeting')">
					<template #icon>
						<NcIconSvgWrapper :path="mdiCalendarPlus" />
					</template>
					{{ t('Plan a committee or city council meeting') }}
				</NcActionRouter>
				<NcActionRouter v-if="canCreateItem" :to="{ name: 'opencase' }" :name="t('New agenda item')">
					<template #icon>
						<NcIconSvgWrapper :path="mdiFilePlusOutline" />
					</template>
					{{ t('Create an item from an OpenCase case') }}
				</NcActionRouter>
			</NcActions>
		</PageHeader>
		<ErrorNote :error="error" />
		<NcLoadingIcon v-if="loading" :size="44" />
		<template v-else-if="data">
			<!-- Key figures -->
			<nav :class="$style.kpis" :aria-label="t('Key figures')">
				<router-link v-for="kpi in kpis"
					:key="kpi.id"
					:to="kpi.to"
					:class="[$style.card, $style.kpi]">
					<NcIconSvgWrapper :path="kpi.icon" :size="20" :class="$style.kpiIcon" />
					<span :class="$style.kpiCount">{{ kpi.count }}</span>
					<span :class="$style.kpiLabel">{{ kpi.label }}</span>
					<span :class="$style.more">{{ t('Show overview') }} →</span>
				</router-link>
			</nav>

			<div :class="$style.columns">
				<!-- Left: upcoming meetings -->
				<section :class="[$style.card, $style.meetings]">
					<header :class="$style.cardHeader">
						<h3>{{ t('Upcoming meetings') }}</h3>
						<router-link :to="{ name: 'meetings' }"
							:class="$style.iconLink"
							:title="t('Meeting calendar')"
							:aria-label="t('Meeting calendar')">
							<NcIconSvgWrapper :path="mdiCalendarMonthOutline" :size="20" />
						</router-link>
					</header>
					<div :class="$style.filters" role="group" :aria-label="t('Filter meetings')">
						<button v-for="f in meetingFilters"
							:key="f.id"
							type="button"
							:class="[$style.filter, { [$style.filterActive]: meetingFilter === f.id }]"
							:aria-pressed="meetingFilter === f.id"
							@click="meetingFilter = f.id">
							{{ f.label }}
						</button>
					</div>
					<p v-if="!meetingDays.length" :class="$style.empty">
						{{ t('No upcoming meetings.') }}
					</p>
					<ol :class="$style.days">
						<li v-for="day in meetingDays" :key="day.key" :class="$style.day">
							<div :class="$style.tile" aria-hidden="true">
								<span :class="$style.tileWeekday">{{ day.tile.weekday }}</span>
								<span :class="$style.tileDay">{{ day.tile.day }}</span>
								<span :class="$style.tileMonth">{{ day.tile.month }}</span>
							</div>
							<ul :class="$style.dayMeetings">
								<li v-for="m in day.meetings" :key="m.id">
									<router-link :to="{ name: 'meeting', params: { id: m.id } }" :class="$style.row">
										<span :class="$style.rowMain">
											<span :class="$style.muted">{{ m.committee.name }} · {{ t('at {time}', { time: formatTime(m.startsAt) }) }}</span>
											<strong :class="$style.rowTitle">{{ m.title }}</strong>
											<span :class="$style.visuallyHidden">{{ formatDate(m.startsAt) }}</span>
										</span>
										<StatusBadge :status="m.status" :label="m.statusLabel" />
										<NcIconSvgWrapper :path="mdiChevronRight" :size="20" :class="$style.chevron" />
									</router-link>
								</li>
							</ul>
						</li>
					</ol>
					<router-link :to="{ name: 'meetings', query: { view: 'list' } }" :class="$style.footerLink">
						{{ t('See all meetings') }} →
					</router-link>
				</section>

				<!-- Right: work -->
				<div :class="$style.side">
					<section :class="$style.card">
						<header :class="$style.cardHeader">
							<h3>{{ t('Needs attention') }}</h3>
							<span v-if="tasks.length" :class="$style.count">{{ tasks.length }}</span>
						</header>
						<p v-if="!tasks.length" :class="$style.upToDate">
							<NcIconSvgWrapper :path="mdiCheckCircleOutline" :size="20" :class="$style.toneSuccess" />
							<span>
								<strong>{{ t('You are up to date') }}</strong><br>
								<span :class="$style.muted">{{ t('Nothing needs your attention right now.') }}</span>
							</span>
						</p>
						<ul :class="$style.list">
							<li v-for="task in visibleTasks" :key="task.id">
								<router-link :to="task.to" :class="[$style.row, $style.task]">
									<span :class="[$style.taskIcon, $style['tone-' + task.tone]]">
										<NcIconSvgWrapper :path="task.icon" :size="20" />
									</span>
									<span :class="$style.rowMain">
										<strong :class="$style.rowTitle">{{ task.title }}</strong>
										<span v-if="task.context" :class="$style.muted">{{ task.context }}</span>
										<span v-if="task.hint" :class="[$style.hint, $style['toneText-' + task.tone]]">{{ task.hint }}</span>
									</span>
									<NcIconSvgWrapper :path="mdiChevronRight" :size="20" :class="$style.chevron" />
								</router-link>
							</li>
						</ul>
						<button v-if="tasks.length > LIST_LIMIT"
							type="button"
							:class="$style.footerLink"
							@click="showAllTasks = !showAllTasks">
							{{ showAllTasks ? t('Show fewer') : t('Show all ({count})', { count: tasks.length }) }}
						</button>
					</section>

					<section v-if="data.myItemsTotal" :class="$style.card">
						<header :class="$style.cardHeader">
							<h3>{{ t('My agenda items') }}</h3>
						</header>
						<ul :class="$style.list">
							<li v-for="i in data.myItems" :key="i.id">
								<router-link :to="{ name: 'item', params: { id: i.id } }" :class="$style.row">
									<span :class="$style.rowMain">
										<strong :class="$style.rowTitle">{{ i.title }}</strong>
										<span :class="$style.muted">{{ i.meeting.committeeName }} · {{ formatDate(i.meeting.startsAt) }}</span>
									</span>
									<StatusBadge :status="i.status" :label="i.statusLabel" />
								</router-link>
							</li>
						</ul>
						<router-link :to="{ name: 'items', query: { filter: 'mine' } }" :class="$style.footerLink">
							{{ t('See all my items') }} →
						</router-link>
					</section>

					<section v-if="data.recentDecisions.length" :class="$style.card">
						<header :class="$style.cardHeader">
							<h3>{{ t('Recent decisions') }}</h3>
						</header>
						<ul :class="$style.list">
							<li v-for="d in data.recentDecisions" :key="d.itemId + d.decision.decidedAt">
								<router-link :to="{ name: 'item', params: { id: d.itemId } }" :class="$style.row">
									<span :class="$style.rowMain">
										<strong :class="$style.rowTitle">{{ d.itemTitle }}</strong>
										<span :class="$style.muted">{{ d.meeting.committeeName }} · {{ formatDate(d.meeting.startsAt) }}</span>
									</span>
									<StatusBadge :status="d.decision.type === 'rejected' ? 'rejected' : 'decided'" :label="d.decision.label" />
								</router-link>
							</li>
						</ul>
					</section>

					<section v-if="data.system" :class="$style.card">
						<header :class="$style.cardHeader">
							<h3>{{ t('System status') }}</h3>
						</header>
						<dl :class="$style.system">
							<dt>{{ t('OpenCase integration') }}</dt>
							<dd>
								<StatusBadge :status="data.system.openCaseAvailable ? 'approved' : 'failed'"
									:label="data.system.openCaseSimulated ? t('Simulated (demo data)') : data.system.openCaseAvailable ? t('Connected') : t('Not available')" />
							</dd>
							<dt>{{ t('Failed journalizations') }}</dt>
							<dd>
								<StatusBadge :status="data.system.failedJournalizations ? 'failed' : 'approved'"
									:label="String(data.system.failedJournalizations)" />
							</dd>
						</dl>
						<router-link v-if="can('configure')" :to="{ name: 'settings' }" :class="$style.footerLink">
							{{ t('Settings') }} →
						</router-link>
					</section>
				</div>
			</div>
		</template>
	</div>
</template>

<style module>
.page {
	--oa-gap: 20px;
}

.card {
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	background: var(--color-main-background);
	padding: 14px 16px;
}

.cardHeader {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 8px;
	margin-bottom: 8px;
}

.cardHeader h3 {
	margin: 0;
	font-size: 1.15em;
	font-weight: bold;
}

/* Key figures */
.kpis {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
	gap: 16px;
	margin-bottom: var(--oa-gap);
}

.kpi {
	display: flex;
	flex-direction: column;
	gap: 2px;
	color: inherit;
	transition: border-color 0.1s ease, background-color 0.1s ease;
}

.kpi:hover,
.kpi:focus-visible {
	border-color: var(--color-primary-element);
	background: var(--color-background-hover);
}

.kpiIcon {
	color: var(--color-primary-element);
	margin-bottom: 4px;
	justify-content: flex-start !important;
}

.kpiCount {
	font-size: 1.9em;
	font-weight: bold;
	line-height: 1.2;
}

.kpiLabel {
	font-weight: 600;
}

.more {
	margin-top: 6px;
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
}

/* Two columns, 60/40; one column on narrow screens */
.columns {
	display: grid;
	grid-template-columns: minmax(0, 3fr) minmax(0, 2fr);
	gap: var(--oa-gap);
	align-items: start;
}

.side {
	display: flex;
	flex-direction: column;
	gap: var(--oa-gap);
}

@media (max-width: 1024px) {
	.columns {
		grid-template-columns: minmax(0, 1fr);
	}
}

/* Meeting filter pills */
.filters {
	display: flex;
	gap: 4px;
	margin-bottom: 8px;
}

.filter {
	border: none;
	margin: 0;
	min-height: 0;
	padding: 4px 12px;
	border-radius: var(--border-radius-pill, 16px);
	background: transparent;
	color: var(--color-text-maxcontrast);
	font-weight: normal;
	cursor: pointer;
}

.filter:hover {
	background: var(--color-background-hover);
}

.filterActive,
.filterActive:hover {
	background: var(--color-primary-element-light);
	color: var(--color-primary-element-light-text);
	font-weight: 600;
}

/* Upcoming meetings grouped by day */
.days,
.dayMeetings,
.list {
	list-style: none;
	margin: 0;
	padding: 0;
}

.day {
	display: flex;
	gap: 12px;
	padding: 8px 0;
	border-top: 1px solid var(--color-border);
}

.day:first-child {
	border-top: none;
}

.tile {
	flex: 0 0 52px;
	height: 60px;
	margin-top: 4px;
	display: flex;
	flex-direction: column;
	align-items: center;
	justify-content: center;
	border-radius: var(--border-radius-large);
	background: var(--color-background-hover);
	line-height: 1.15;
}

.tileWeekday,
.tileMonth {
	font-size: 0.75em;
	text-transform: uppercase;
	color: var(--color-text-maxcontrast);
}

.tileDay {
	font-size: 1.4em;
	font-weight: bold;
}

.dayMeetings {
	flex: 1 1 auto;
	min-width: 0;
}

/* Clickable rows */
.row {
	display: flex;
	align-items: center;
	gap: 10px;
	padding: 8px;
	margin: 0 -8px;
	border-radius: var(--border-radius-large);
	color: inherit;
}

.row:hover,
.row:focus-visible {
	background: var(--color-background-hover);
}

.list > li + li {
	border-top: 1px solid var(--color-border);
}

.rowMain {
	flex: 1 1 auto;
	min-width: 0;
	display: flex;
	flex-direction: column;
	gap: 1px;
}

.rowTitle {
	overflow-wrap: anywhere;
}

.chevron {
	flex: 0 0 auto;
	color: var(--color-text-maxcontrast);
}

.muted {
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
}

/* Tasks */
.task {
	align-items: flex-start;
}

.taskIcon {
	flex: 0 0 auto;
	display: flex;
	align-items: center;
	justify-content: center;
	width: 34px;
	height: 34px;
	border-radius: var(--border-radius-large);
	background: var(--color-background-hover);
}

.hint {
	font-size: 0.85em;
	font-weight: 600;
}

.tone-danger,
.toneText-danger {
	color: var(--color-error-text, var(--color-error));
}

.tone-warning,
.toneText-warning {
	color: var(--color-warning-text, var(--color-warning));
}

.tone-info,
.toneText-info {
	color: var(--color-info-text, var(--color-primary-element));
}

.tone-success,
.toneText-success,
.toneSuccess {
	color: var(--color-success-text, var(--color-success));
}

.count {
	min-width: 22px;
	padding: 0 7px;
	border-radius: var(--border-radius-pill, 16px);
	background: var(--color-primary-element);
	color: var(--color-primary-element-text);
	font-size: 0.85em;
	font-weight: bold;
	text-align: center;
}

.upToDate {
	display: flex;
	align-items: flex-start;
	gap: 10px;
	margin: 4px 0;
}

.empty {
	color: var(--color-text-maxcontrast);
	margin: 8px 0;
}

/* Footer links */
.footerLink {
	display: block;
	width: 100%;
	margin: 8px 0 0;
	padding: 8px 0 0;
	min-height: 0;
	border: none;
	border-top: 1px solid var(--color-border);
	border-radius: 0;
	background: none;
	text-align: center;
	color: var(--color-text-maxcontrast);
	font-weight: normal;
	cursor: pointer;
}

.footerLink:hover,
.footerLink:focus-visible {
	color: var(--color-main-text);
	text-decoration: underline;
}

.iconLink {
	display: flex;
	color: var(--color-text-maxcontrast);
}

.iconLink:hover {
	color: var(--color-main-text);
}

/* System status */
.system {
	display: grid;
	grid-template-columns: 1fr auto;
	gap: 6px 12px;
	margin: 0;
}

.system dd {
	margin: 0;
	text-align: end;
}

.visuallyHidden {
	position: absolute;
	width: 1px;
	height: 1px;
	overflow: hidden;
	clip: rect(0 0 0 0);
	white-space: nowrap;
}
</style>
