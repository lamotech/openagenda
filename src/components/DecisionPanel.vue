<script setup lang="ts">
import { reactive, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import ErrorNote from './ErrorNote.vue'
import FollowUpDialog from './FollowUpDialog.vue'
import RichTextView from './RichTextView.vue'
import FormSelect from './FormSelect.vue'
import StatusBadge from './StatusBadge.vue'
import { get, post, put, toApiError, type ApiError } from '../api'
import { decisionTypes, formatDateTime } from '../format'
import { can } from '../store'
import { t } from '../l10n'
import type { AgendaItem, FollowUp, Meeting } from '../types'

const props = defineProps<{ item: AgendaItem, meeting: Meeting }>()
const emit = defineEmits<{ changed: [] }>()

const form = reactive({
	decisionType: props.item.decision?.type ?? '',
	decisionText: props.item.decision?.text ?? '',
})
const error = ref<ApiError | null>(null)
const saving = ref(false)
const localError = ref('')
const forwardOpen = ref(false)
const targetMeetings = ref<{ value: string, label: string }[]>([])
const targetMeetingId = ref('')
const addingFollowUp = ref(false)
const createdFollowUps = ref<string[]>([])

function followUpSaved(followUp: FollowUp) {
	addingFollowUp.value = false
	createdFollowUps.value.push(followUp.title)
}

async function saveDecision() {
	localError.value = ''
	if (!form.decisionType) {
		localError.value = t('Select a decision type.')
		return
	}
	if (['approved_with_amendments', 'referred'].includes(form.decisionType) && !form.decisionText.trim()) {
		localError.value = t('This decision type requires a decision text.')
		return
	}
	saving.value = true
	error.value = null
	try {
		await put('/items/' + props.item.id + '/decision', form)
		emit('changed')
	} catch (e) {
		error.value = toApiError(e)
	} finally {
		saving.value = false
	}
}

async function openForward() {
	forwardOpen.value = true
	error.value = null
	try {
		const meetings = await get<Meeting[]>('/meetings', { status: 'planned,agenda_preparation' })
		targetMeetings.value = meetings
			.filter(m => m.committee.id !== props.meeting.committee.id && m.startsAt > props.meeting.startsAt)
			.map(m => ({ value: m.id, label: `${m.committee.name} – ${m.title} (${formatDateTime(m.startsAt)})` }))
		const council = meetings.find(m => m.committee.type === 'city_council' && targetMeetings.value.some(t => t.value === m.id))
		targetMeetingId.value = council?.id ?? ''
	} catch (e) {
		error.value = toApiError(e)
	}
}

async function forward() {
	if (!targetMeetingId.value) {
		localError.value = t('Select the meeting the item should be forwarded to.')
		return
	}
	saving.value = true
	error.value = null
	try {
		await post('/items/' + props.item.id + '/forward', { meetingId: targetMeetingId.value })
		forwardOpen.value = false
		emit('changed')
	} catch (e) {
		error.value = toApiError(e)
	} finally {
		saving.value = false
	}
}
</script>

<template>
	<div :class="$style.panel">
		<div v-if="item.treatment?.recommendation" :class="$style.recommendation">
			<strong>{{ t('Recommendation:') }}</strong>
			<RichTextView :text="item.treatment.recommendation" />
		</div>
		<p v-if="item.decision">
			<strong>{{ t('Decision:') }}</strong>
			<StatusBadge :status="item.decision.type === 'rejected' ? 'rejected' : 'decided'" :label="item.decision.label" />
			{{ item.decision.text }}
			<span :class="$style.muted">({{ formatDateTime(item.decision.decidedAt) }})</span>
		</p>
		<p v-if="item.forwardedTo">
			<StatusBadge status="forwarded" :label="t('Forwarded')" />
			{{ t('to') }} <router-link :to="{ name: 'item', params: { id: item.forwardedTo.itemId } }">
				{{ item.forwardedTo.committeeName }} – {{ item.forwardedTo.meetingTitle }}
			</router-link>
		</p>
		<ErrorNote :error="error" />
		<p v-if="localError" :class="$style.error">
			{{ localError }}
		</p>
		<form v-if="item.permissions.decide" :class="$style.form" @submit.prevent="saveDecision">
			<FormSelect v-model="form.decisionType"
				:label="t('Decision type')"
				:options="decisionTypes"
				:placeholder="t('Select decision')"
				required />
			<NcTextArea v-model="form.decisionText" :label="t('Decision text / recommendation to the next body')" resize="vertical" />
			<NcButton type="submit" variant="primary" :disabled="saving">
				{{ item.decision ? t('Change decision') : t('Register decision') }}
			</NcButton>
		</form>
		<div v-if="(item.permissions.forward && !forwardOpen) || (item.decision && can('manageFollowUps'))" :class="$style.actions">
			<NcButton v-if="item.permissions.forward && !forwardOpen" variant="secondary" @click="openForward">
				{{ t('Forward to another committee') }}
			</NcButton>
			<NcButton v-if="item.decision && can('manageFollowUps')" variant="secondary" @click="addingFollowUp = true">
				{{ t('Add follow-up') }}
			</NcButton>
		</div>
		<p v-if="createdFollowUps.length" :class="$style.muted">
			{{ t('Follow-up created: {titles}', { titles: createdFollowUps.join(', ') }) }}
			<router-link :class="$style.link" :to="{ name: 'item', params: { id: item.id }, hash: '#tab-followup' }">
				{{ t('Show follow-up on the item') }}
			</router-link>
		</p>
		<FollowUpDialog v-if="addingFollowUp"
			:item-id="item.id"
			@saved="followUpSaved"
			@close="addingFollowUp = false" />
		<div v-if="forwardOpen" :class="$style.form">
			<p v-if="!targetMeetings.length">
				{{ t('There are no upcoming meetings in other committees with an open agenda.') }}
			</p>
			<FormSelect v-else
				v-model="targetMeetingId"
				:label="t('Select meeting (e.g. city council meeting)')"
				:options="targetMeetings"
				:placeholder="t('Select meeting')"
				required />
			<div :class="$style.actions">
				<NcButton variant="primary" :disabled="saving || !targetMeetings.length" @click="forward">
					{{ t('Forward') }}
				</NcButton>
				<NcButton @click="forwardOpen = false">
					{{ t('Cancel') }}
				</NcButton>
			</div>
		</div>
	</div>
</template>

<style module>
.panel {
	padding: 4px 0 8px;
}

.form {
	display: flex;
	flex-direction: column;
	gap: 6px;
	max-width: 640px;
	margin: 8px 0;
}

.actions {
	display: flex;
	gap: 8px;
	margin: 8px 0;
}

.recommendation {
	margin-bottom: 8px;
}

.muted {
	color: var(--color-text-maxcontrast);
}

.link {
	text-decoration: underline;
}

.error {
	color: var(--color-error-text, var(--color-error));
}
</style>
