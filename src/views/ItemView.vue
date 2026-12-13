<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { mdiAccountCancel, mdiCash, mdiClipboardCheckOutline, mdiFileDocumentOutline, mdiGavel, mdiHistory, mdiInformationOutline, mdiOpenInNew, mdiScaleBalance, mdiThumbUpOutline } from '@mdi/js'
import { useRouter } from 'vue-router'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import AuditList from '../components/AuditList.vue'
import AttachmentFiles from '../components/AttachmentFiles.vue'
import FollowUpDialog from '../components/FollowUpDialog.vue'
import FollowUpList from '../components/FollowUpList.vue'
import ErrorNote from '../components/ErrorNote.vue'
import RichTextView from '../components/RichTextView.vue'
import ItemAccessPanel from '../components/ItemAccessPanel.vue'
import PageHeader from '../components/PageHeader.vue'
import PillTabs, { type PillTab } from '../components/PillTabs.vue'
import StatusBadge from '../components/StatusBadge.vue'
import { del, get, post, toApiError, type ApiError } from '../api'
import { formatDateTime } from '../format'
import { can } from '../store'
import { t } from '../l10n'
import type { AgendaItemDetail, FollowUp, OpenCaseDocumentDetail } from '../types'

const props = defineProps<{ id: string }>()
const router = useRouter()
const item = ref<AgendaItemDetail | null>(null)
const error = ref<ApiError | null>(null)
const busy = ref(false)
const rejecting = ref(false)
const reason = ref('')
const document = ref<OpenCaseDocumentDetail | null>(null)
const documentError = ref<ApiError | null>(null)
const openFiles = ref<string[]>([])
const followUps = ref<FollowUp[]>([])
const addingFollowUp = ref(false)

function toggleFiles(documentId: string) {
	openFiles.value = openFiles.value.includes(documentId)
		? openFiles.value.filter(id => id !== documentId)
		: [...openFiles.value, documentId]
}

// The selected tab is kept in the URL hash (#tab-…), as on the meeting page.
const TAB_IDS = ['info', 'presentation', 'recommendation', 'legal', 'financial', 'treatments', 'followup', 'access', 'audit']
const hashTab = window.location.hash.replace('#tab-', '')
const tab = ref(TAB_IDS.includes(hashTab) ? hashTab : 'info')
watch(tab, (id) => {
	window.history.replaceState(window.history.state, '', window.location.pathname + window.location.search + '#tab-' + id)
})
const tabs = computed<PillTab[]>(() => [
	{ id: 'info', label: t('Info'), icon: mdiInformationOutline },
	{ id: 'presentation', label: t('Presentation'), icon: mdiFileDocumentOutline },
	{ id: 'recommendation', label: t('Recommendation'), icon: mdiThumbUpOutline },
	{ id: 'legal', label: t('Legal basis'), icon: mdiScaleBalance },
	{ id: 'financial', label: t('Financial impact'), icon: mdiCash },
	{ id: 'treatments', label: t('Political treatments'), icon: mdiGavel, count: item.value?.history.length || null },
	...(item.value?.decision || followUps.value.length ? [{ id: 'followup', label: t('Follow-up'), icon: mdiClipboardCheckOutline, count: followUps.value.filter(f => f.status === 'open' || f.status === 'in_progress').length || null }] : []),
	...(item.value?.permissions.manageAccess ? [{ id: 'access', label: t('Access and disqualification'), icon: mdiAccountCancel }] : []),
	...(can('readAudit') ? [{ id: 'audit', label: t('Audit log'), icon: mdiHistory }] : []),
])
// A tab from the URL that this user cannot see falls back to Info.
watch(tabs, (list) => {
	if (item.value && !list.some(entry => entry.id === tab.value)) {
		tab.value = 'info'
	}
})

async function loadFollowUps() {
	try {
		followUps.value = await get('/items/' + props.id + '/follow-ups')
	} catch (e) {
		error.value = toApiError(e)
	}
}

async function load() {
	try {
		item.value = await get('/items/' + props.id)
		await loadFollowUps()
	} catch (e) {
		error.value = toApiError(e)
	}
}

async function run(action: () => Promise<unknown>) {
	busy.value = true
	error.value = null
	try {
		await action()
		await load()
	} catch (e) {
		error.value = toApiError(e)
	} finally {
		busy.value = false
	}
}

const submit = () => run(() => post('/items/' + props.id + '/submit'))
const approve = () => run(() => post('/items/' + props.id + '/approve'))
async function reject() {
	await run(() => post('/items/' + props.id + '/reject', { reason: reason.value }))
	rejecting.value = false
}
async function remove() {
	if (!confirm(t('Delete the agenda item?'))) return
	try {
		await del('/items/' + props.id)
		router.push({ name: 'meeting', params: { id: item.value!.meetingId } })
	} catch (e) {
		error.value = toApiError(e)
	}
}
async function showDocument(documentId: string) {
	document.value = null
	documentError.value = null
	try {
		document.value = await get('/opencase/documents/' + encodeURIComponent(documentId))
	} catch (e) {
		documentError.value = toApiError(e)
	}
}

onMounted(load)
</script>

<template>
	<div>
		<NcLoadingIcon v-if="!item && !error" :size="44" />
		<ErrorNote :error="error" />
		<template v-if="item">
			<PageHeader :title="(item.number ? item.number + '. ' : '') + item.title">
				<StatusBadge :status="item.status" :label="item.statusLabel" />
				<StatusBadge v-if="!item.isPublic" status="pending" :label="t('Closed item')" />
			</PageHeader>
			<p>
				{{ t('Meeting:') }} <router-link :to="{ name: 'meeting', params: { id: item.meetingId } }">
					{{ item.meeting.committee.name }} – {{ item.meeting.title }}
				</router-link>, {{ formatDateTime(item.meeting.startsAt) }}
				<StatusBadge :status="item.meeting.status" :label="item.meeting.statusLabel" />
			</p>
			<p :class="$style.muted">
				{{ t('Created by {user} {date}', { user: item.createdByName, date: formatDateTime(item.createdAt) }) }} · {{ t('last changed {date}', { date: formatDateTime(item.updatedAt) }) }}
			</p>
			<NcNoteCard v-if="item.rejectionReason && item.status === 'draft'" type="warning">
				{{ t('Rejected by the secretariat: {reason}', { reason: item.rejectionReason }) }}
			</NcNoteCard>

			<div :class="$style.actions">
				<NcButton v-if="item.permissions.edit" :to="{ name: 'item-edit', params: { id } }">
					{{ t('Edit') }}
				</NcButton>
				<NcButton v-if="item.permissions.submit"
					variant="primary"
					:disabled="busy"
					@click="submit">
					{{ t('Submit for approval') }}
				</NcButton>
				<NcButton v-if="item.permissions.approve"
					variant="primary"
					:disabled="busy"
					@click="approve">
					{{ t('Approve') }}
				</NcButton>
				<NcButton v-if="item.permissions.reject" :disabled="busy" @click="rejecting = !rejecting">
					{{ t('Reject') }}
				</NcButton>
				<NcButton v-if="item.permissions.delete"
					variant="error"
					:disabled="busy"
					@click="remove">
					{{ t('Delete') }}
				</NcButton>
			</div>
			<div v-if="rejecting" :class="$style.actions">
				<NcTextField v-model="reason" :label="t('Reason *')" />
				<NcButton variant="error" :disabled="busy || !reason.trim()" @click="reject">
					{{ t('Reject item') }}
				</NcButton>
			</div>

			<PillTabs v-model="tab" :tabs="tabs" />

			<section v-if="tab === 'info'" :class="$style.tabBody">
				<h3>{{ t('OpenCase case') }}</h3>
				<p v-if="item.case">
					<strong>{{ item.case.caseNumber }}</strong> – {{ item.case.title }}
					<span :class="$style.muted">({{ t('external reference {id}', { id: item.case.opencaseCaseId }) }})</span>
				</p>
				<NcButton v-if="item.openCaseLinks?.case"
					variant="secondary"
					:href="item.openCaseLinks.case"
					target="_blank">
					<template #icon>
						<NcIconSvgWrapper :path="mdiOpenInNew" />
					</template>
					{{ t('Open the case in OpenCase') }}
				</NcButton>
				<p v-else :class="$style.muted">
					{{ t('No case linked.') }}
				</p>
				<template v-if="item.attachments.length">
					<h4>{{ t('Attachments') }}</h4>
					<ul>
						<li v-for="a in item.attachments" :key="a.documentId">
							<div :class="$style.attachmentRow">
								<span>{{ a.title }}</span>
								<NcButton variant="tertiary" :aria-expanded="openFiles.includes(a.documentId) ? 'true' : 'false'" @click="toggleFiles(a.documentId)">
									{{ openFiles.includes(a.documentId) ? t('Hide files') : t('Files') }}
								</NcButton>
								<NcButton variant="tertiary" @click="showDocument(a.documentId)">
									{{ t('Show versions') }}
								</NcButton>
								<NcButton v-if="item.openCaseLinks?.documents?.[a.documentId]"
									variant="tertiary"
									:href="item.openCaseLinks.documents[a.documentId]"
									target="_blank">
									<template #icon>
										<NcIconSvgWrapper :path="mdiOpenInNew" />
									</template>
									{{ t('Open in OpenCase') }}
								</NcButton>
							</div>
							<AttachmentFiles v-if="openFiles.includes(a.documentId)" :item-id="item.id" :document-id="a.documentId" />
						</li>
					</ul>
					<ErrorNote :error="documentError" />
					<div v-if="document" :class="$style.document">
						<strong>{{ document.title }}</strong> ({{ document.documentType }}, {{ document.accessLevel }})
						<ul>
							<li v-for="v in document.versions" :key="v.versionId">
								{{ t('Version {version}', { version: v.versionNumber }) }} – {{ formatDateTime(v.createdAt) }} ({{ v.versionId }})
							</li>
						</ul>
					</div>
				</template>
				<h3>{{ t('Summary') }}</h3>
				<p :class="$style.pre">
					{{ item.summary ?? '–' }}
				</p>
				<template v-if="item.decision">
					<h3>{{ t('Decision') }}</h3>
					<p>
						<StatusBadge :status="item.decision.type === 'rejected' ? 'rejected' : 'decided'" :label="item.decision.label" />
						{{ item.decision.text }}
					</p>
					<p v-if="item.forwardedTo">
						{{ t('Forwarded to') }} <router-link :to="{ name: 'item', params: { id: item.forwardedTo.itemId } }">
							{{ item.forwardedTo.committeeName }} – {{ item.forwardedTo.meetingTitle }}
						</router-link>
					</p>
				</template>
			</section>

			<section v-if="tab === 'presentation'" :class="$style.tabBody">
				<RichTextView v-if="item.presentation" :text="item.presentation" />
				<p v-else :class="$style.muted">
					{{ t('Not filled in.') }}
				</p>
			</section>

			<section v-if="tab === 'recommendation'" :class="$style.tabBody">
				<RichTextView v-if="item.recommendation" :text="item.recommendation" />
				<p v-else :class="$style.muted">
					{{ t('Not filled in.') }}
				</p>
			</section>

			<section v-if="tab === 'legal'" :class="$style.tabBody">
				<RichTextView v-if="item.legalBasis" :text="item.legalBasis" />
				<p v-else :class="$style.muted">
					{{ t('Not filled in.') }}
				</p>
			</section>

			<section v-if="tab === 'financial'" :class="$style.tabBody">
				<RichTextView v-if="item.financialImpact" :text="item.financialImpact" />
				<p v-else :class="$style.muted">
					{{ t('Not filled in.') }}
				</p>
			</section>

			<section v-if="tab === 'treatments'" :class="$style.tabBody">
				<h3>{{ t('Political treatments of the case') }}</h3>
				<p v-if="!item.history.length" :class="$style.muted">
					{{ t('No treatments yet (created when the agenda is published).') }}
				</p>
				<ol :class="$style.history">
					<li v-for="h in item.history" :key="h.treatmentUuid" :class="h.isCurrent ? $style.current : ''">
						<strong>{{ h.committee.name }}</strong> – {{ formatDateTime(h.meeting.startsAt) }}
						<StatusBadge :status="h.status" :label="h.statusLabel" />
						<span v-if="h.isCurrent" :class="$style.muted"> ({{ t('this treatment') }})</span>
						<template v-if="!h.restricted">
							<div v-if="h.recommendation">
								<em>{{ t('Recommendation:') }}</em>
								<RichTextView :text="h.recommendation" />
							</div>
							<p v-if="h.decision">
								<em>{{ t('Decision:') }}</em> {{ h.decision.label }}<span v-if="h.decision.text"> – {{ h.decision.text }}</span>
							</p>
							<router-link v-if="!h.isCurrent" :to="{ name: 'item', params: { id: h.itemUuid } }">
								{{ t('Open the item') }}
							</router-link>
						</template>
						<p v-else :class="$style.muted">
							{{ t('You do not have access to this treatment.') }}
						</p>
					</li>
				</ol>
			</section>

			<section v-if="tab === 'followup'" :class="$style.tabBody">
				<div :class="$style.actions">
					<NcButton v-if="can('manageFollowUps') && item.decision" variant="primary" @click="addingFollowUp = true">
						{{ t('Add follow-up') }}
					</NcButton>
				</div>
				<p :class="$style.muted">
					{{ t('Tasks that carry out the decision, with a responsible user and a due date.') }}
				</p>
				<FollowUpList :follow-ups="followUps" @changed="loadFollowUps" />
				<FollowUpDialog v-if="addingFollowUp"
					:item-id="id"
					@saved="addingFollowUp = false; loadFollowUps()"
					@close="addingFollowUp = false" />
			</section>

			<section v-if="tab === 'access'" :class="$style.tabBody">
				<ItemAccessPanel :item-id="id" :is-public="item.isPublic" />
			</section>

			<section v-if="tab === 'audit'" :class="$style.tabBody">
				<AuditList object-type="agenda_item" :object-id="id" />
			</section>
		</template>
	</div>
</template>

<style module>
.actions {
	display: flex;
	gap: 8px;
	flex-wrap: wrap;
	align-items: flex-end;
	margin: 8px 0;
}

.tabBody {
	margin-top: 8px;
}

.tabBody h3 {
	font-size: 1.1em;
	font-weight: bold;
	margin: 12px 0 2px;
}

.section {
	border-top: 1px solid var(--color-border);
	padding-top: 8px;
	margin-top: 12px;
}

.section h3 {
	font-weight: bold;
	margin-bottom: 2px;
}

.pre {
	white-space: pre-line;
}

.history li {
	margin: 8px 0;
	padding: 6px 10px;
	border-left: 3px solid var(--color-border);
}

.current {
	border-left-color: var(--color-primary-element) !important;
}

.attachmentRow {
	display: flex;
	align-items: center;
	flex-wrap: wrap;
	gap: 4px;
}

.document {
	background: var(--color-background-hover);
	padding: 8px 12px;
	border-radius: var(--border-radius-large);
}

.muted {
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
}
</style>
