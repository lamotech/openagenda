<script setup lang="ts">
import { nextTick, onMounted, reactive, ref, watch } from 'vue'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import DateTimeField from './DateTimeField.vue'
import ErrorNote from './ErrorNote.vue'
import FormSelect from './FormSelect.vue'
import { get, post, put, toApiError, type ApiError } from '../api'
import { t } from '../l10n'
import type { Committee, Meeting, MeetingDetail } from '../types'

/**
 * Fields, validation and saving for creating or editing a meeting. The parent
 * supplies the surrounding form/dialog and buttons, and calls submit().
 */
const props = defineProps<{
	/** Meeting to edit; omitted when creating. */
	meetingId?: string
	/** Pre-filled values for a new meeting. */
	initial?: { committeeId?: string, startsAt?: Date | null, endsAt?: Date | null }
}>()
const emit = defineEmits<{ saved: [meeting: Meeting] }>()

const committees = ref<{ value: string, label: string }[]>([])
const form = reactive({
	committeeId: props.initial?.committeeId ?? '',
	title: '',
	location: '',
	startsAt: props.initial?.startsAt ?? null as Date | null,
	endsAt: props.initial?.endsAt ?? null as Date | null,
})
const HOUR = 60 * 60 * 1000

// When the user chooses a start time and no end time is set, the end defaults
// to one hour later. When the start moves and an end is set, the end moves
// along so the meeting keeps its duration. Neither happens while an existing
// meeting is being loaded.
let loadingMeeting = false
watch(() => form.startsAt, (start, previous) => {
	if (!start || loadingMeeting) {
		return
	}
	if (!form.endsAt) {
		form.endsAt = new Date(start.getTime() + HOUR)
	} else if (previous) {
		form.endsAt = new Date(form.endsAt.getTime() + (start.getTime() - previous.getTime()))
	}
})

const errors = ref<Record<string, string>>({})
const error = ref<ApiError | null>(null)
const saving = ref(false)

onMounted(async () => {
	try {
		const list = await get<Committee[]>('/committees', { includeInactive: false })
		committees.value = list.filter(c => c.active && c.canManage).map(c => ({ value: c.id, label: c.name }))
		if (props.meetingId) {
			const { meeting } = await get<MeetingDetail>('/meetings/' + props.meetingId)
			loadingMeeting = true
			Object.assign(form, {
				committeeId: meeting.committee.id,
				title: meeting.title,
				location: meeting.location ?? '',
				startsAt: new Date(meeting.startsAt * 1000),
				endsAt: meeting.endsAt ? new Date(meeting.endsAt * 1000) : null,
			})
			await nextTick()
			loadingMeeting = false
			if (!committees.value.some(c => c.value === meeting.committee.id)) {
				committees.value.push({ value: meeting.committee.id, label: meeting.committee.name })
			}
		}
	} catch (e) {
		error.value = toApiError(e)
	}
})

function validate(): boolean {
	const e: Record<string, string> = {}
	if (!form.committeeId) e.committeeId = t('Select a committee.')
	if (!form.title.trim()) e.title = t('Title is required.')
	if (!form.startsAt) e.startsAt = t('Select the meeting time.')
	if (form.startsAt && form.endsAt && form.endsAt <= form.startsAt) e.endsAt = t('The end time must be after the start time.')
	errors.value = e
	return Object.keys(e).length === 0
}

async function submit() {
	if (saving.value || !validate()) return
	saving.value = true
	error.value = null
	const body = {
		committeeId: form.committeeId,
		title: form.title,
		location: form.location,
		startsAt: form.startsAt?.toISOString(),
		endsAt: form.endsAt ? form.endsAt.toISOString() : null,
	}
	try {
		const meeting = props.meetingId ? await put<Meeting>('/meetings/' + props.meetingId, body) : await post<Meeting>('/meetings', body)
		emit('saved', meeting)
	} catch (e) {
		error.value = toApiError(e)
		errors.value = error.value.fields
	} finally {
		saving.value = false
	}
}

defineExpose({ submit, saving })
</script>

<template>
	<div :class="$style.fields">
		<ErrorNote :error="error" />
		<FormSelect v-model="form.committeeId"
			:label="t('Committee')"
			:options="committees"
			:placeholder="t('Select committee')"
			:error="errors.committeeId"
			required />
		<NcTextField v-model="form.title"
			:label="t('Title *')"
			:error="!!errors.title"
			:helper-text="errors.title ?? ''" />
		<DateTimeField v-model="form.startsAt"
			:label="t('Start time')"
			required
			:error="errors.startsAt" />
		<DateTimeField v-model="form.endsAt" :label="t('End time')" :error="errors.endsAt" />
		<NcTextField v-model="form.location" :label="t('Location')" />
	</div>
</template>

<style module>
.fields {
	display: flex;
	flex-direction: column;
	gap: 8px;
}

.error {
	color: var(--color-error-text, var(--color-error));
	margin: 0;
}
</style>
