<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import ErrorNote from '../components/ErrorNote.vue'
import FormSelect from '../components/FormSelect.vue'
import PageHeader from '../components/PageHeader.vue'
import { get, put, toApiError, type ApiError } from '../api'
import { loadMe } from '../store'
import { t } from '../l10n'

const form = reactive({
	municipalityName: '',
	groups: { admin: '', secretary: '', caseworker: '', politician: '' } as Record<string, string>,
	deadlines: { submissionDays: 14, sendOutDays: 7 } as Record<string, number | string>,
	reminders: { meetingDays: 1, deadlineDays: 2, signatureDays: 3 } as Record<string, number | string>,
	notifications: { email: false },
	attachments: { memberAccess: false },
	itemNumbering: 'meeting',
	signingMethod: 'auto',
	openCase: { adapter: 'mock', available: false, version: null as string | null, publicInsightLevels: '', journalCategoryId: '3', journalDocumentType: 'Referat' },
})
const adapters = computed(() => [
	{ value: 'mock', label: t('Simulated OpenCase (demo data)') },
	{ value: 'opencase', label: form.openCase.available ? t('OpenCase app on this server (v{version})', { version: form.openCase.version ?? '' }) : t('OpenCase app (not enabled)') },
])
const numberings = [
	{ value: 'meeting', label: t('Within each agenda (1, 2, 3 … on every agenda)') },
	{ value: 'committee_year', label: t('Per committee within each year (continues across the committee’s agendas, starts at 1 every year)') },
	{ value: 'committee', label: t('Per committee (continues across all of the committee’s agendas)') },
]
const signingMethods = [
	{ value: 'auto', label: t('Automatic: password, or declaration for users without a Nextcloud password') },
	{ value: 'declaration', label: t('Always declaration and typed name') },
]
const labels: Record<string, string> = { admin: t('Administrator'), secretary: t('Secretariat'), caseworker: t('Caseworker'), politician: t('Politician') }
const error = ref<ApiError | null>(null)
const saved = ref(false)

onMounted(async () => {
	try {
		Object.assign(form, await get('/settings'))
	} catch (e) {
		error.value = toApiError(e)
	}
})

async function save() {
	error.value = null
	saved.value = false
	try {
		const { openCase, ...rest } = form
		Object.assign(form, await put('/settings', { ...rest, openCase: { adapter: openCase.adapter, publicInsightLevels: openCase.publicInsightLevels, journalCategoryId: openCase.journalCategoryId, journalDocumentType: openCase.journalDocumentType } }))
		saved.value = true
		await loadMe()
	} catch (e) {
		error.value = toApiError(e)
	}
}
</script>

<template>
	<div>
		<PageHeader :title="t('Settings')" :subtitle="t('Configuration of the demo (administrators only).')" />
		<ErrorNote :error="error" />
		<NcNoteCard v-if="saved" type="success">
			{{ t('The settings have been saved.') }}
		</NcNoteCard>
		<form :class="$style.form" @submit.prevent="save">
			<NcTextField v-model="form.municipalityName" :label="t('Municipality name')" />
			<h3>{{ t('Roles → Nextcloud groups') }}</h3>
			<p :class="$style.muted">
				{{ t('Roles are assigned by membership of these Nextcloud groups. Nextcloud administrators always have the administrator role.') }}
			</p>
			<NcTextField v-for="(label, role) in labels"
				:key="role"
				v-model="form.groups[role]"
				:label="label" />
			<h3>{{ t('Deadlines') }}</h3>
			<p :class="$style.muted">
				{{ t('Used on the overview and for reminders. Number of days before the meeting; 0 turns the deadline off.') }}
			</p>
			<NcTextField v-model="form.deadlines.submissionDays"
				type="number"
				min="0"
				max="365"
				:label="t('Submission deadline for agenda items (days before the meeting)')" />
			<NcTextField v-model="form.deadlines.sendOutDays"
				type="number"
				min="0"
				max="365"
				:label="t('Deadline for sending out the agenda (days before the meeting)')" />
			<h3>{{ t('Item numbers') }}</h3>
			<p :class="$style.muted">
				{{ t('Items get their number when the agenda is sent out, and every user sees the same number. With numbering per committee, the next item number can be changed when editing the committee. Numbers already given are kept when the setting is changed.') }}
			</p>
			<FormSelect v-model="form.itemNumbering" :label="t('Item numbering')" :options="numberings" />
			<h3>{{ t('Signing the protocol') }}</h3>
			<p :class="$style.muted">
				{{ t('Committee members confirm their signature with their Nextcloud password. Users who log in through OpenID Connect or SAML have no Nextcloud password; they tick a declaration and type their full name instead. Both are internal electronic signatures bound to the protocol’s content hash.') }}
			</p>
			<FormSelect v-model="form.signingMethod" :label="t('Signing method')" :options="signingMethods" />
			<h3>{{ t('Notifications') }}</h3>
			<p :class="$style.muted">
				{{ t('Committee members always get a Nextcloud notification when the agenda is sent out, when the time or place of a meeting changes after that, and when the decision protocol is approved. Caseworkers are notified about their own items, and the secretariat about submitted items.') }}
			</p>
			<NcCheckboxRadioSwitch v-model="form.notifications.email" type="switch">
				{{ t('Also send an e-mail with a calendar invitation to committee members') }}
			</NcCheckboxRadioSwitch>
			<p :class="$style.muted">
				{{ t('The e-mail lists the titles of public items only. It requires a configured mail server and an e-mail address on the user.') }}
			</p>
			<h3>{{ t('Reminders') }}</h3>
			<p :class="$style.muted">
				{{ t('Reminders are sent once as Nextcloud notifications (and by e-mail, if the user has enabled e-mails for notifications). 0 turns a reminder off.') }}
			</p>
			<NcTextField v-model="form.reminders.meetingDays"
				type="number"
				min="0"
				max="30"
				:label="t('Meeting reminder to committee members (days before the meeting)')" />
			<NcTextField v-model="form.reminders.deadlineDays"
				type="number"
				min="0"
				max="30"
				:label="t('Reminder before a deadline: submission, sending out, follow-up (days before)')" />
			<NcTextField v-model="form.reminders.signatureDays"
				type="number"
				min="0"
				max="30"
				:label="t('Signature reminder to members who have not signed (days after approval)')" />
			<h3>{{ t('Attachments') }}</h3>
			<p :class="$style.muted">
				{{ t('Attachments are downloaded from OpenCase with the user’s own OpenCase permissions.') }}
			</p>
			<NcCheckboxRadioSwitch v-model="form.attachments.memberAccess" type="switch">
				{{ t('Committee members may download attachments of items sent out to them without their own OpenCase access') }}
			</NcCheckboxRadioSwitch>
			<p :class="$style.muted">
				{{ t('Applies only to documents that are attached to the item on the sent-out agenda and are not confidential in OpenCase. Closed items and disqualification are respected, and every download is logged in OpenAgenda and OpenCase.') }}
			</p>
			<h3>{{ t('OpenCase integration') }}</h3>
			<FormSelect v-model="form.openCase.adapter" :label="t('OpenCase adapter')" :options="adapters" />
			<p :class="$style.muted">
				{{ t('With the OpenCase app, search, document access and journalization use the logged-in user’s own OpenCase permissions.') }}
				{{ t('Users therefore need access to the cases in OpenCase (the secretariat needs write access to journalize).') }}
			</p>
			<NcTextField v-model="form.openCase.publicInsightLevels" :label="t('Insight levels whose documents may be listed publicly (e.g. 1, empty = none)')" />
			<NcTextField v-model="form.openCase.journalCategoryId" :label="t('Document category ID for journalized protocols (3 = Internal)')" />
			<NcTextField v-model="form.openCase.journalDocumentType" :label="t('Document type for journalized protocols')" />
			<NcButton type="submit" variant="primary">
				{{ t('Save') }}
			</NcButton>
		</form>
	</div>
</template>

<style module>
.form {
	max-width: 560px;
	display: flex;
	flex-direction: column;
	gap: 8px;
	align-items: flex-start;
}

.form > * {
	width: 100%;
}

.muted {
	color: var(--color-text-maxcontrast);
}
</style>
