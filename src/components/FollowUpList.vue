<script setup lang="ts">
import { computed, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import ErrorNote from './ErrorNote.vue'
import FollowUpDialog from './FollowUpDialog.vue'
import FormSelect from './FormSelect.vue'
import StatusBadge from './StatusBadge.vue'
import { del, put, toApiError, type ApiError } from '../api'
import { formatDate, formatDateTime } from '../format'
import { t } from '../l10n'
import type { FollowUp } from '../types'

/**
 * Follow-ups with status updates (responsible user and secretariat) and editing
 * (secretariat). With showItem, each row names the item, meeting and committee.
 */
const props = defineProps<{ followUps: FollowUp[], showItem?: boolean }>()
const emit = defineEmits<{ changed: [] }>()

const updating = ref<string | null>(null)
const status = ref('open')
const note = ref('')
const editing = ref<FollowUp | null>(null)
const busy = ref(false)
const error = ref<ApiError | null>(null)

const statusOptions = (followUp: FollowUp) => [
	{ value: 'open', label: t('Not started') },
	{ value: 'in_progress', label: t('In progress') },
	{ value: 'done', label: t('Done') },
	...(followUp.permissions.cancel || followUp.status === 'cancelled' ? [{ value: 'cancelled', label: t('Cancelled') }] : []),
]

const empty = computed(() => props.followUps.length === 0)

function startUpdate(followUp: FollowUp) {
	updating.value = followUp.id
	status.value = followUp.status
	note.value = followUp.statusNote ?? ''
	error.value = null
}

async function saveStatus(followUp: FollowUp) {
	busy.value = true
	error.value = null
	try {
		await put('/follow-ups/' + followUp.id, { status: status.value, statusNote: note.value })
		updating.value = null
		emit('changed')
	} catch (e) {
		error.value = toApiError(e)
	} finally {
		busy.value = false
	}
}

async function remove(followUp: FollowUp) {
	if (!confirm(t('Delete the follow-up "{title}"?', { title: followUp.title }))) {
		return
	}
	error.value = null
	try {
		await del('/follow-ups/' + followUp.id)
		emit('changed')
	} catch (e) {
		error.value = toApiError(e)
	}
}

function dueLabel(followUp: FollowUp): string {
	return formatDate(Date.parse(followUp.dueDate + 'T12:00:00Z') / 1000)
}
</script>

<template>
	<div>
		<ErrorNote :error="error" />
		<p v-if="empty" :class="$style.muted">
			{{ t('No follow-ups.') }}
		</p>
		<ul :class="$style.list">
			<li v-for="f in followUps" :key="f.id" :class="[$style.row, f.overdue ? $style.overdue : '']">
				<div :class="$style.head">
					<strong>{{ f.title }}</strong>
					<StatusBadge :status="f.status" :label="f.statusLabel" />
					<StatusBadge v-if="f.overdue" status="overdue" :label="t('Overdue')" />
				</div>
				<p v-if="showItem && f.item" :class="$style.meta">
					<router-link v-if="f.item.canOpen" :to="{ name: 'item', params: { id: f.item.id }, hash: '#tab-followup' }">
						{{ f.item.title }}
					</router-link>
					<span v-else>{{ f.item.title }}</span>
					<template v-if="f.meeting">
						· {{ f.committeeName }} – {{ f.meeting.title }}, {{ formatDate(f.meeting.startsAt) }}
					</template>
					<template v-if="f.decisionLabel">
						· {{ t('Decision: {decision}', { decision: f.decisionLabel }) }}
					</template>
				</p>
				<p :class="$style.meta">
					{{ t('Responsible: {name}', { name: f.responsible?.displayName ?? t('none') }) }}
					· {{ f.dueDate ? t('Due: {date}', { date: dueLabel(f) }) : t('No due date') }}
					<template v-if="f.completedAt">
						· {{ t('Completed {date} by {user}', { date: formatDateTime(f.completedAt), user: f.completedByName ?? '' }) }}
					</template>
				</p>
				<p v-if="f.description" :class="$style.pre">
					{{ f.description }}
				</p>
				<p v-if="f.statusNote" :class="[$style.pre, $style.note]">
					<em>{{ t('Status:') }}</em> {{ f.statusNote }}
				</p>
				<div v-if="updating === f.id" :class="$style.form">
					<FormSelect v-model="status" :label="t('Status')" :options="statusOptions(f)" />
					<NcTextArea v-model="note"
						:label="t('Status note')"
						resize="vertical"
						rows="2" />
					<div :class="$style.actions">
						<NcButton variant="primary" :disabled="busy" @click="saveStatus(f)">
							{{ t('Save') }}
						</NcButton>
						<NcButton @click="updating = null">
							{{ t('Cancel') }}
						</NcButton>
					</div>
				</div>
				<div v-else :class="$style.actions">
					<NcButton v-if="f.permissions.updateStatus" variant="secondary" @click="startUpdate(f)">
						{{ t('Update status') }}
					</NcButton>
					<NcButton v-if="f.permissions.edit" variant="tertiary" @click="editing = f">
						{{ t('Edit') }}
					</NcButton>
					<NcButton v-if="f.permissions.delete" variant="tertiary" @click="remove(f)">
						{{ t('Delete') }}
					</NcButton>
				</div>
			</li>
		</ul>
		<FollowUpDialog v-if="editing"
			:follow-up="editing"
			@saved="editing = null; emit('changed')"
			@close="editing = null" />
	</div>
</template>

<style module>
.list {
	display: flex;
	flex-direction: column;
	gap: 10px;
}

.row {
	border: 1px solid var(--color-border);
	border-left: 4px solid var(--color-border-dark);
	border-radius: var(--border-radius-large);
	padding: 8px 12px;
}

.overdue {
	border-left-color: var(--color-error);
}

.head {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 8px;
}

.meta {
	color: var(--color-text-maxcontrast);
	font-size: 0.92em;
}

.meta a {
	text-decoration: underline;
}

.pre {
	white-space: pre-line;
	margin-top: 4px;
}

.note {
	background: var(--color-background-hover);
	padding: 4px 8px;
	border-radius: var(--border-radius);
}

.form {
	margin-top: 8px;
	max-width: 520px;
}

.actions {
	display: flex;
	flex-wrap: wrap;
	gap: 6px;
	margin-top: 6px;
}

.muted {
	color: var(--color-text-maxcontrast);
}
</style>
