<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActionLink from '@nextcloud/vue/components/NcActionLink'
import NcActionRouter from '@nextcloud/vue/components/NcActionRouter'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcActionSeparator from '@nextcloud/vue/components/NcActionSeparator'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import {
	mdiAlertCircleOutline,
	mdiCalendarExport,
	mdiCheckCircleOutline,
	mdiDeleteOutline,
	mdiEarth,
	mdiFileDocumentCheckOutline,
	mdiFileDocumentOutline,
	mdiFormatListNumbered,
	mdiGavel,
	mdiHistory,
	mdiInformationOutline,
	mdiPencilOutline,
	mdiPlus,
	mdiSendOutline,
	mdiSwapHorizontal,
} from '@mdi/js'
import AgendaItemList from '../components/AgendaItemList.vue'
import AgendaPublishDialog from '../components/AgendaPublishDialog.vue'
import AuditList from '../components/AuditList.vue'
import DecisionPanel from '../components/DecisionPanel.vue'
import ErrorNote from '../components/ErrorNote.vue'
import PillTabs, { type PillTab } from '../components/PillTabs.vue'
import PageHeader from '../components/PageHeader.vue'
import ProtocolPanel from '../components/ProtocolPanel.vue'
import PublicationPanel from '../components/PublicationPanel.vue'
import SnapshotPanel from '../components/SnapshotPanel.vue'
import StatusBadge from '../components/StatusBadge.vue'
import { del, get, post, toApiError, type ApiError } from '../api'
import { formatDateTime } from '../format'
import { generateUrl } from '@nextcloud/router'
import { n, t } from '../l10n'
import type { AgendaItem, MeetingDetail } from '../types'

const props = defineProps<{ id: string }>()
const router = useRouter()
const data = ref<MeetingDetail | null>(null)
const error = ref<ApiError | null>(null)
const busy = ref(false)
const TAB_IDS = ['agenda', 'treatment', 'snapshots', 'protocol', 'publication', 'audit']
// The selected tab is kept in the URL hash (#tab-…), as on cases in OpenCase.
const hashTab = window.location.hash.replace('#tab-', '')
const tab = ref(TAB_IDS.includes(hashTab) ? hashTab : 'agenda')
watch(tab, (id) => {
	window.history.replaceState(window.history.state, '', '#tab-' + id)
})
const notice = ref('')
const publishing = ref(false)

const items = computed<AgendaItem[]>(() => data.value?.items ?? [])
const publishedItems = computed(() => items.value.filter(i => i.status === 'published'))
const tabs = computed<PillTab[]>(() => [
	{ id: 'agenda', label: t('Agenda'), icon: mdiFormatListNumbered, count: items.value.length || null },
	{ id: 'treatment', label: t('Meeting proceedings'), icon: mdiGavel, count: publishedItems.value.length || null },
	{ id: 'snapshots', label: t('Published versions'), icon: mdiSendOutline, count: data.value?.snapshots.length || null },
	...(data.value?.permissions.readProtocol ? [{ id: 'protocol', label: t('Decision protocol'), icon: mdiFileDocumentCheckOutline }] : []),
	{ id: 'publication', label: t('Publication'), icon: mdiEarth },
	...(data.value?.permissions.readAudit ? [{ id: 'audit', label: t('Audit log'), icon: mdiHistory }] : []),
])
// A tab from the URL that this user cannot see (e.g. protocol) falls back to the agenda.
watch(tabs, (list) => {
	if (data.value && !list.some(item => item.id === tab.value)) {
		tab.value = 'agenda'
	}
})

const status = computed<string>(() => data.value?.meeting.status ?? '')
const latestSnapshot = computed(() => data.value?.snapshots[0] ?? null)
const countByStatus = (s: string) => items.value.filter(i => i.status === s).length
const transition = (target: string) => data.value?.permissions.changeStatus
	? data.value.meeting.manualTransitions.find(tr => tr.status === target) ?? null
	: null

/**
 * The single next step in the political process, given the meeting's status and
 * what the user may do. Only this action is shown as a primary button.
 */
type PrimaryAction = 'add' | 'publish' | 'start' | 'continue' | 'protocol' | 'publicize' | null
const primary = computed<PrimaryAction>(() => {
	if (!data.value) return null
	const p = data.value.permissions
	const state = data.value.state
	switch (status.value) {
	case 'planned':
	case 'agenda_preparation':
		if (p.publishAgenda && countByStatus('approved') + countByStatus('submitted') > 0) return 'publish'
		return p.createItem ? 'add' : null
	case 'agenda_published':
		if (p.publishAgenda && state.agendaChanged) return 'publish'
		return transition('in_progress') ? 'start' : null
	case 'in_progress':
		return p.changeStatus ? 'continue' : null
	case 'completed':
		if (p.manageProtocol && state.protocolStatus !== 'approved') return 'protocol'
		if (p.publishPublicly && state.protocolStatus === 'approved' && !state.publiclyPublished) return 'publicize'
		return null
	default:
		return null
	}
})
const variant = (action: PrimaryAction) => primary.value === action ? 'primary' : 'secondary'

/** Status changes other than start/end (e.g. back to planned) are rare: they go in the menu. */
const otherTransitions = computed(() => (data.value?.permissions.changeStatus ? data.value.meeting.manualTransitions : [])
	.filter(tr => tr.status !== 'in_progress' && tr.status !== 'completed'))
// Always shown: everyone can add the meeting to their calendar.
const hasMeetingMenu = computed(() => !!data.value)
const icsUrl = computed(() => generateUrl('/apps/openagenda/api/v1/meetings/{id}/calendar.ics', { id: props.id }))

async function load() {
	try {
		data.value = await get('/meetings/' + props.id)
	} catch (e) {
		error.value = toApiError(e)
	}
}

async function run(action: () => Promise<unknown>, message = '') {
	busy.value = true
	error.value = null
	notice.value = ''
	try {
		await action()
		await load()
		notice.value = message
		return true
	} catch (e) {
		error.value = toApiError(e)
		return false
	} finally {
		busy.value = false
	}
}

const changeStatus = (target: string) => run(() => post('/meetings/' + props.id + '/status', { status: target }), t('The meeting status has been updated.'))
async function startMeeting() {
	if (await run(() => post('/meetings/' + props.id + '/status', { status: 'in_progress' }), t('The meeting has started.'))) {
		tab.value = 'treatment'
	}
}
function endMeeting() {
	if (confirm(t('End the meeting? Decisions can no longer be changed afterwards.'))) {
		changeStatus('completed')
	}
}
async function publishAgenda(approveSubmitted: boolean) {
	const ok = await run(() => post('/meetings/' + props.id + '/publish-agenda', { approveSubmitted }), t('The agenda has been published, and an immutable version has been saved.'))
	if (ok) {
		publishing.value = false
	}
}
const move = (item: AgendaItem, target: { direction?: string, position?: number }) => run(() => post('/items/' + item.id + '/move', target))
const submit = (item: AgendaItem) => run(() => post('/items/' + item.id + '/submit'), t('The item has been submitted for approval.'))
const approve = (item: AgendaItem) => run(() => post('/items/' + item.id + '/approve'), t('The item has been approved.'))
const reject = (item: AgendaItem, reason: string) => run(() => post('/items/' + item.id + '/reject', { reason }), t('The item has been sent back to the caseworker.'))
async function deleteMeeting() {
	if (!confirm(t('Delete the meeting?'))) return
	busy.value = true
	try {
		await del('/meetings/' + props.id)
		router.push({ name: 'meetings' })
	} catch (e) {
		error.value = toApiError(e)
	} finally {
		busy.value = false
	}
}

onMounted(load)
</script>

<template>
	<div>
		<NcLoadingIcon v-if="!data && !error" :size="44" />
		<ErrorNote v-if="!data" :error="error" />
		<template v-if="data">
			<PageHeader :title="data.meeting.committee.name + ' – ' + data.meeting.title"
				:subtitle="formatDateTime(data.meeting.startsAt) + (data.meeting.location ? ', ' + data.meeting.location : '')">
				<template #meta>
					<StatusBadge :status="data.meeting.status" :label="data.meeting.statusLabel" />
				</template>
				<!-- Meeting level: the next step for the whole meeting, plus a menu for the rest. -->
				<NcButton v-if="status === 'agenda_published' && transition('in_progress')"
					:variant="variant('start')"
					:disabled="busy"
					@click="startMeeting">
					{{ t('Start meeting') }}
				</NcButton>
				<template v-if="status === 'in_progress'">
					<NcButton v-if="primary === 'continue'" variant="primary" @click="tab = 'treatment'">
						<template #icon>
							<NcIconSvgWrapper :path="mdiGavel" />
						</template>
						{{ t('Continue meeting') }}
					</NcButton>
					<NcButton v-if="transition('completed')" :disabled="busy" @click="endMeeting">
						{{ t('End meeting') }}
					</NcButton>
				</template>
				<NcButton v-if="primary === 'protocol'" variant="primary" @click="tab = 'protocol'">
					<template #icon>
						<NcIconSvgWrapper :path="mdiFileDocumentCheckOutline" />
					</template>
					{{ t('Approve decision protocol') }}
				</NcButton>
				<NcButton v-if="primary === 'publicize'" variant="primary" @click="tab = 'publication'">
					<template #icon>
						<NcIconSvgWrapper :path="mdiEarth" />
					</template>
					{{ t('Make public') }}
				</NcButton>
				<NcActions v-if="hasMeetingMenu"
					force-menu
					:aria-label="t('Meeting actions')"
					:disabled="busy">
					<NcActionRouter v-if="data.permissions.edit" :to="{ name: 'meeting-edit', params: { id } }">
						<template #icon>
							<NcIconSvgWrapper :path="mdiPencilOutline" />
						</template>
						{{ t('Edit meeting') }}
					</NcActionRouter>
					<NcActionButton v-for="tr in otherTransitions"
						:key="tr.status"
						close-after-click
						@click="changeStatus(tr.status)">
						<template #icon>
							<NcIconSvgWrapper :path="mdiSwapHorizontal" />
						</template>
						{{ t('Set status: {status}', { status: tr.label }) }}
					</NcActionButton>
					<NcActionLink :href="icsUrl" download>
						<template #icon>
							<NcIconSvgWrapper :path="mdiCalendarExport" />
						</template>
						{{ t('Add to calendar (.ics)') }}
					</NcActionLink>
					<template v-if="data.permissions.delete">
						<NcActionSeparator />
						<NcActionButton close-after-click @click="deleteMeeting">
							<template #icon>
								<NcIconSvgWrapper :path="mdiDeleteOutline" />
							</template>
							{{ t('Delete meeting') }}
						</NcActionButton>
					</template>
				</NcActions>
			</PageHeader>

			<NcNoteCard v-if="notice" type="success">
				{{ notice }}
			</NcNoteCard>
			<ErrorNote :error="error" />

			<PillTabs v-model="tab" :tabs="tabs" />

			<!-- Agenda -->
			<section v-if="tab === 'agenda'">
				<!-- Agenda level: building and sending out the agenda. -->
				<div :class="$style.agendaBar">
					<div>
						<h3 :class="$style.agendaTitle">
							{{ t('Agenda') }}
						</h3>
						<p :class="$style.muted">
							{{ n('%n agenda item', '%n agenda items', items.length) }}
						</p>
					</div>
					<div :class="$style.agendaActions">
						<NcActions v-if="data.permissions.createItem"
							:menu-name="t('Add item')"
							:variant="variant('add')"
							force-name>
							<template #icon>
								<NcIconSvgWrapper :path="mdiPlus" />
							</template>
							<NcActionRouter :to="{ name: 'opencase', query: { meetingId: id } }">
								<template #icon>
									<NcIconSvgWrapper :path="mdiFileDocumentOutline" />
								</template>
								{{ t('From OpenCase case') }}
							</NcActionRouter>
							<NcActionRouter :to="{ name: 'item-new', query: { meetingId: id } }">
								<template #icon>
									<NcIconSvgWrapper :path="mdiPencilOutline" />
								</template>
								{{ t('Without case') }}
							</NcActionRouter>
						</NcActions>
						<NcButton v-if="data.permissions.publishAgenda"
							:variant="variant('publish')"
							:disabled="busy || !items.length"
							@click="publishing = true">
							<template #icon>
								<NcIconSvgWrapper :path="mdiSendOutline" />
							</template>
							{{ latestSnapshot ? t('Send out new version') : t('Send out agenda') }}
						</NcButton>
					</div>
				</div>

				<!-- Status of the agenda, kept apart from the actions. -->
				<div :class="$style.agendaStatus">
					<template v-if="!latestSnapshot">
						<NcIconSvgWrapper :path="mdiInformationOutline" :class="$style.statusIcon" />
						<div>
							<strong>{{ t('The agenda has not been sent out yet') }}</strong>
							<p :class="$style.muted">
								{{ t('{approved} approved · {submitted} submitted · {draft} drafts', { approved: countByStatus('approved'), submitted: countByStatus('submitted'), draft: countByStatus('draft') }) }}
							</p>
						</div>
					</template>
					<template v-else>
						<NcIconSvgWrapper :path="data.state.agendaChanged ? mdiAlertCircleOutline : mdiCheckCircleOutline"
							:class="[$style.statusIcon, data.state.agendaChanged ? $style.statusWarning : $style.statusOk]" />
						<div>
							<strong>{{ data.state.agendaChanged ? t('There are changes that have not been sent out') : t('The agenda has been sent out') }}</strong>
							<p :class="$style.muted">
								{{ t('Version {version} sent out {date}', { version: latestSnapshot.version, date: formatDateTime(latestSnapshot.createdAt) }) }}
								· {{ n('%n item sent out', '%n items sent out', publishedItems.length) }}
							</p>
						</div>
					</template>
					<NcButton v-if="latestSnapshot"
						variant="tertiary"
						:class="$style.statusLink"
						@click="tab = 'snapshots'">
						{{ t('See sent-out versions') }}
					</NcButton>
				</div>

				<p v-if="!items.length" :class="$style.empty">
					{{ t('There are no items on the agenda.') }}
				</p>
				<!-- Item level: open, edit, review and reorder each item. -->
				<AgendaItemList v-else
					:items="items"
					:busy="busy"
					@move="move"
					@submit="submit"
					@approve="approve"
					@reject="reject" />

				<AgendaPublishDialog v-if="publishing"
					:meeting-name="data.meeting.committee.name + ' – ' + data.meeting.title"
					:items="items"
					:next-version="(latestSnapshot?.version ?? 0) + 1"
					:busy="busy"
					@confirm="publishAgenda"
					@close="publishing = false" />
			</section>

			<!-- Meeting proceedings -->
			<section v-if="tab === 'treatment'">
				<NcNoteCard v-if="data.meeting.status !== 'in_progress'" type="info">
					<template v-if="data.meeting.status === 'agenda_published'">
						{{ t('Start the meeting to register decisions.') }}
					</template>
					<template v-else-if="data.meeting.status === 'completed'">
						{{ t('The meeting is completed. Decisions can no longer be changed, but decided items can be forwarded.') }}
					</template>
					<template v-else>
						{{ t('The agenda must be published before the items can be considered.') }}
					</template>
				</NcNoteCard>
				<p v-if="!publishedItems.length">
					{{ t('No published items.') }}
				</p>
				<article v-for="item in publishedItems" :key="item.id" :class="$style.treatment">
					<h3>
						{{ item.number }}. <router-link :to="{ name: 'item', params: { id: item.id } }">
							{{ item.title }}
						</router-link>
						<StatusBadge v-if="item.treatment" :status="item.treatment.status" :label="item.treatment.statusLabel" />
					</h3>
					<p v-if="item.forwardedFrom" :class="$style.muted">
						{{ t('Forwarded from {committee} ({date}) – see the previous treatment on the item.', { committee: item.forwardedFrom.committeeName, date: formatDateTime(item.forwardedFrom.meetingStartsAt) }) }}
					</p>
					<DecisionPanel :item="item" :meeting="data.meeting" @changed="load" />
				</article>
			</section>

			<SnapshotPanel v-if="tab === 'snapshots'" :snapshots="data.snapshots" />
			<ProtocolPanel v-if="tab === 'protocol'" :meeting="data.meeting" :permissions="data.permissions" />
			<PublicationPanel v-if="tab === 'publication'" :meeting="data.meeting" :permissions="data.permissions" />
			<AuditList v-if="tab === 'audit'" :meeting-id="id" />
		</template>
	</div>
</template>

<style module>
.agendaBar {
	display: flex;
	justify-content: space-between;
	align-items: flex-end;
	gap: 12px;
	flex-wrap: wrap;
	margin: 16px 0 12px;
}

.agendaTitle {
	margin: 0;
	font-size: 1.25em;
	font-weight: bold;
}

.agendaActions {
	display: flex;
	gap: 8px;
	flex-wrap: wrap;
	align-items: center;
}

.agendaStatus {
	display: flex;
	align-items: center;
	gap: 10px;
	padding: 10px 14px;
	margin-bottom: 12px;
	border-radius: var(--border-radius-large);
	background: var(--color-background-hover);
}

.statusIcon {
	flex: 0 0 auto;
	color: var(--color-text-maxcontrast);
}

.statusOk {
	color: var(--color-success-text, var(--color-success));
}

.statusWarning {
	color: var(--color-warning-text, var(--color-warning));
}

.statusLink {
	margin-inline-start: auto;
}

.empty {
	color: var(--color-text-maxcontrast);
}

.treatment {
	border-bottom: 1px solid var(--color-border);
	padding: 8px 0 12px;
}

.treatment h3 {
	display: flex;
	gap: 8px;
	align-items: center;
	flex-wrap: wrap;
}

.muted {
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
	margin: 2px 0;
}
</style>
