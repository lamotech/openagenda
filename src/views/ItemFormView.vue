<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { mdiCash, mdiFileDocumentOutline, mdiInformationOutline, mdiScaleBalance, mdiThumbUpOutline } from '@mdi/js'
import { useRoute, useRouter } from 'vue-router'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import ErrorNote from '../components/ErrorNote.vue'
import FormSelect from '../components/FormSelect.vue'
import RichTextEditor from '../components/RichTextEditor.vue'
import OpenCaseSearch from '../components/OpenCaseSearch.vue'
import PageHeader from '../components/PageHeader.vue'
import PillTabs, { type PillTab } from '../components/PillTabs.vue'
import { get, post, put, toApiError, type ApiError } from '../api'
import { formatDateTime } from '../format'
import { can } from '../store'
import { t } from '../l10n'
import type { AgendaItem, AgendaItemDetail, Meeting, OpenCaseCase } from '../types'

const props = defineProps<{ id?: string }>()
const route = useRoute()
const router = useRouter()

const form = reactive({
	meetingId: (route.query.meetingId as string) ?? '',
	title: '',
	summary: '',
	presentation: '',
	recommendation: '',
	legalBasis: '',
	financialImpact: '',
	isPublic: true,
})
const selectedCase = ref<OpenCaseCase | null>(null)
const attachmentIds = ref<string[]>([])
const meetings = ref<{ value: string, label: string }[]>([])
const existing = ref<AgendaItemDetail | null>(null)
const pickingCase = ref(false)
const loading = ref(true)
const saving = ref(false)
const error = ref<ApiError | null>(null)
const errors = ref<Record<string, string>>({})

// Tabs; the selected tab is kept in the URL hash (#tab-…).
const TAB_IDS = ['info', 'presentation', 'recommendation', 'legal', 'financial']
const hashTab = window.location.hash.replace('#tab-', '')
const tab = ref(TAB_IDS.includes(hashTab) ? hashTab : 'info')
watch(tab, (id) => {
	window.history.replaceState(window.history.state, '', window.location.pathname + window.location.search + '#tab-' + id)
})
/** Which tab each validated field lives on. */
const FIELD_TABS: Record<string, string> = {
	meetingId: 'info',
	opencaseCaseId: 'info',
	attachments: 'info',
	title: 'info',
	summary: 'info',
	presentation: 'presentation',
	recommendation: 'recommendation',
	legalBasis: 'legal',
	financialImpact: 'financial',
}
const tabHasError = (id: string) => Object.keys(errors.value).some(field => (FIELD_TABS[field] ?? 'info') === id)
const tabs = computed<PillTab[]>(() => [
	{ id: 'info', label: t('Info'), icon: mdiInformationOutline },
	{ id: 'presentation', label: t('Presentation'), icon: mdiFileDocumentOutline },
	{ id: 'recommendation', label: t('Recommendation'), icon: mdiThumbUpOutline },
	{ id: 'legal', label: t('Legal basis'), icon: mdiScaleBalance },
	{ id: 'financial', label: t('Financial impact'), icon: mdiCash },
].map(entry => tabHasError(entry.id) ? { ...entry, label: entry.label + ' ⚠' } : entry))
// After a failed validation, show the first tab with an error.
watch(errors, (value) => {
	const first = TAB_IDS.find(id => Object.keys(value).some(field => (FIELD_TABS[field] ?? 'info') === id))
	if (first && !tabHasError(tab.value)) {
		tab.value = first
	}
})

const caseEditable = computed(() => !existing.value || (existing.value.status === 'draft' && !existing.value.forwardedFrom))
const meetingEditable = computed(() => !existing.value || existing.value.status !== 'published')

async function loadCase(caseId: string) {
	selectedCase.value = await get<OpenCaseCase>('/opencase/cases/' + encodeURIComponent(caseId))
}

onMounted(async () => {
	try {
		const statuses = can('manageMeetings') ? 'planned,agenda_preparation,agenda_published' : 'planned,agenda_preparation'
		const list = await get<Meeting[]>('/meetings', { status: statuses })
		meetings.value = list.map((m) => ({ value: m.id, label: `${m.committee.name} – ${m.title} (${formatDateTime(m.startsAt)})` }))
		if (props.id) {
			const item = await get<AgendaItemDetail>('/items/' + props.id)
			existing.value = item
			Object.assign(form, {
				meetingId: item.meetingId,
				title: item.title,
				summary: item.summary ?? '',
				presentation: item.presentation ?? '',
				recommendation: item.recommendation ?? '',
				legalBasis: item.legalBasis ?? '',
				financialImpact: item.financialImpact ?? '',
				isPublic: item.isPublic,
			})
			attachmentIds.value = item.attachments.map(a => a.documentId)
			if (!meetings.value.some(m => m.value === item.meetingId)) {
				meetings.value.push({ value: item.meetingId, label: `${item.meeting.committee.name} – ${item.meeting.title} (${formatDateTime(item.meeting.startsAt)})` })
			}
			if (item.case) {
				await loadCase(item.case.opencaseCaseId)
			}
		} else if (route.query.caseId) {
			await loadCase(route.query.caseId as string)
			form.title = selectedCase.value?.title ?? ''
			form.summary = selectedCase.value?.description ?? ''
		}
	} catch (e) {
		error.value = toApiError(e)
	} finally {
		loading.value = false
	}
})

function pickCase(caseData: OpenCaseCase) {
	selectedCase.value = caseData
	attachmentIds.value = []
	pickingCase.value = false
	if (!form.title) {
		form.title = caseData.title
	}
}

function validate(): boolean {
	const e: Record<string, string> = {}
	if (!form.meetingId) e.meetingId = t('Select a meeting.')
	if (!form.title.trim()) e.title = t('Title is required.')
	if (form.title.length > 255) e.title = t('Title must be at most 255 characters.')
	errors.value = e
	return Object.keys(e).length === 0
}

async function save(andSubmit: boolean) {
	if (!validate()) return
	if (andSubmit && (!form.presentation.trim() || !form.recommendation.trim())) {
		errors.value = {
			...(form.presentation.trim() ? {} : { presentation: t('Presentation must be filled in before submitting.') }),
			...(form.recommendation.trim() ? {} : { recommendation: t('Recommendation must be filled in before submitting.') }),
		}
		return
	}
	saving.value = true
	error.value = null
	const body: Record<string, unknown> = {
		...form,
		attachments: attachmentIds.value.map(documentId => ({ documentId })),
	}
	if (caseEditable.value) {
		body.opencaseCaseId = selectedCase.value?.id ?? null
	}
	if (!meetingEditable.value) {
		delete body.meetingId
	}
	try {
		let item = props.id ? await put<AgendaItem>('/items/' + props.id, body) : await post<AgendaItem>('/items', body)
		if (andSubmit) {
			item = await post<AgendaItem>('/items/' + item.id + '/submit')
		}
		router.push({ name: 'item', params: { id: item.id } })
	} catch (e) {
		error.value = toApiError(e)
		errors.value = error.value.fields
	} finally {
		saving.value = false
	}
}
</script>

<template>
	<div>
		<PageHeader :title="id ? t('Edit agenda item') : t('New agenda item')" />
		<NcLoadingIcon v-if="loading" :size="44" />
		<ErrorNote :error="error" />
		<NcNoteCard v-if="existing?.status === 'published'" type="warning">
			{{ t('The item has been published. Corrections only become visible when the secretariat publishes a new version of the agenda.') }}
		</NcNoteCard>
		<form v-if="!loading"
			:class="$style.form"
			novalidate
			@submit.prevent="save(false)">
			<PillTabs v-model="tab" :tabs="tabs" />

			<div v-show="tab === 'info'" :class="$style.tabBody">
				<FormSelect v-if="meetingEditable"
					v-model="form.meetingId"
					:label="t('Meeting')"
					:options="meetings"
					:placeholder="t('Select meeting')"
					:error="errors.meetingId"
					required />

				<fieldset :class="$style.fieldset">
					<legend>{{ t('OpenCase case') }}</legend>
					<div v-if="selectedCase">
						<p>
							<strong>{{ selectedCase.caseNumber }}</strong> – {{ selectedCase.title }} ({{ selectedCase.status }})
						</p>
						<p :class="$style.muted">
							{{ t('The case is owned by OpenCase. OpenAgenda only stores a reference.') }}
						</p>
					</div>
					<p v-else :class="$style.muted">
						{{ t('No case selected.') }}
					</p>
					<template v-if="caseEditable">
						<NcButton v-if="!pickingCase" @click="pickingCase = true">
							{{ selectedCase ? t('Change case') : t('Search and link case') }}
						</NcButton>
						<NcButton v-if="selectedCase && !pickingCase" variant="tertiary" @click="selectedCase = null; attachmentIds = []">
							{{ t('Remove case') }}
						</NcButton>
						<OpenCaseSearch v-if="pickingCase" :action-label="t('Select this case')" @select="pickCase" />
					</template>
					<p v-if="errors.opencaseCaseId" :class="$style.error">
						{{ errors.opencaseCaseId }}
					</p>

					<div v-if="selectedCase && selectedCase.documents?.length" :class="$style.attachments">
						<strong>{{ t('Attachments (document references)') }}</strong>
						<NcCheckboxRadioSwitch v-for="d in selectedCase.documents"
							:key="d.id"
							v-model="attachmentIds"
							:value="d.id"
							name="attachments">
							{{ d.title }} – v{{ d.latestVersion?.versionNumber ?? '?' }}
							<span :class="$style.muted">({{ d.accessLevel === 'public' ? t('public') : d.accessLevel === 'internal' ? t('internal') : t('confidential') }})</span>
						</NcCheckboxRadioSwitch>
						<p :class="$style.muted">
							{{ t('The current document version is locked when the agenda is published.') }}
						</p>
					</div>
					<p v-if="errors.attachments" :class="$style.error">
						{{ errors.attachments }}
					</p>
				</fieldset>

				<NcTextField v-model="form.title"
					:label="t('Title *')"
					:error="!!errors.title"
					:helper-text="errors.title ?? ''" />
				<NcTextArea v-model="form.summary" :label="t('Summary')" resize="vertical" />
				<NcCheckboxRadioSwitch v-model="form.isPublic" type="switch">
					{{ t('Public item (clear for a closed item)') }}
				</NcCheckboxRadioSwitch>
			</div>

			<div v-show="tab === 'presentation'" :class="$style.tabBody">
				<RichTextEditor v-model="form.presentation"
					:label="t('Presentation')"
					:error="!!errors.presentation"
					:helper-text="errors.presentation ?? ''" />
			</div>
			<div v-show="tab === 'recommendation'" :class="$style.tabBody">
				<RichTextEditor v-model="form.recommendation"
					:label="t('Recommendation')"
					:error="!!errors.recommendation"
					:helper-text="errors.recommendation ?? ''" />
			</div>
			<div v-show="tab === 'legal'" :class="$style.tabBody">
				<RichTextEditor v-model="form.legalBasis" :label="t('Legal basis')" />
			</div>
			<div v-show="tab === 'financial'" :class="$style.tabBody">
				<RichTextEditor v-model="form.financialImpact" :label="t('Financial impact')" />
			</div>

			<div :class="$style.buttons">
				<NcButton type="submit" variant="primary" :disabled="saving">
					{{ t('Save') }}
				</NcButton>
				<NcButton v-if="!existing || existing.status === 'draft'" :disabled="saving" @click="save(true)">
					{{ t('Save and submit for approval') }}
				</NcButton>
				<NcButton variant="tertiary" @click="router.back()">
					{{ t('Cancel') }}
				</NcButton>
			</div>
		</form>
	</div>
</template>

<style module>
.form {
	max-width: 760px;
	display: flex;
	flex-direction: column;
	gap: 8px;
}

.fieldset {
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	padding: 8px 14px 12px;
}

.fieldset legend {
	font-weight: bold;
	padding: 0 6px;
}

.tabBody {
	display: flex;
	flex-direction: column;
	gap: 8px;
	margin-top: 8px;
}

.attachments {
	margin-top: 10px;
}

.buttons {
	display: flex;
	gap: 8px;
	flex-wrap: wrap;
	margin-top: 12px;
}

.muted {
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
}

.error {
	color: var(--color-error-text, var(--color-error));
}
</style>
