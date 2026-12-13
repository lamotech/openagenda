<script setup lang="ts">
import { ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import ErrorNote from './ErrorNote.vue'
import UserPicker from './UserPicker.vue'
import { post, put, toApiError, type ApiError } from '../api'
import { t } from '../l10n'
import type { FollowUp } from '../types'

/**
 * Create (itemId) or edit (followUp) a follow-up of a decision. Secretariat only.
 */
const props = defineProps<{ itemId?: string, followUp?: FollowUp }>()
const emit = defineEmits<{ saved: [followUp: FollowUp], close: [] }>()

const title = ref(props.followUp?.title ?? '')
const description = ref(props.followUp?.description ?? '')
const dueDate = ref(props.followUp?.dueDate ?? '')
const responsible = ref<{ userId: string, displayName: string } | null>(props.followUp?.responsible ?? null)
const changingResponsible = ref(!props.followUp?.responsible)
const saving = ref(false)
const error = ref<ApiError | null>(null)

function pickResponsible(user: { userId: string, displayName: string } | null) {
	responsible.value = user
}

function removeResponsible() {
	responsible.value = null
	changingResponsible.value = true
}

async function save() {
	saving.value = true
	error.value = null
	const body = {
		title: title.value,
		description: description.value,
		responsibleUserId: responsible.value?.userId ?? null,
		dueDate: dueDate.value || null,
	}
	try {
		emit('saved', props.followUp
			? await put('/follow-ups/' + props.followUp.id, body)
			: await post('/items/' + props.itemId + '/follow-ups', body))
	} catch (e) {
		error.value = toApiError(e)
	} finally {
		saving.value = false
	}
}
</script>

<template>
	<NcDialog :name="followUp ? t('Edit follow-up') : t('New follow-up')"
		size="normal"
		is-form
		@submit="save"
		@update:open="open => !open && emit('close')">
		<ErrorNote :error="error" />
		<NcTextField v-model="title"
			:label="t('Task *')"
			:error="!!error?.fields?.title"
			:helper-text="error?.fields?.title ?? t('What must be done to carry out the decision?')"
			maxlength="255" />
		<NcTextArea v-model="description"
			:label="t('Description')"
			resize="vertical"
			rows="3" />
		<div :class="$style.field">
			<template v-if="!changingResponsible && responsible">
				<span :class="$style.label">{{ t('Responsible') }}</span>
				<span>{{ responsible.displayName }}</span>
				<NcButton variant="tertiary" @click="changingResponsible = true">
					{{ t('Change') }}
				</NcButton>
				<NcButton variant="tertiary" @click="removeResponsible">
					{{ t('Remove') }}
				</NcButton>
			</template>
			<UserPicker v-else :label="t('Responsible')" @select="pickResponsible" />
			<p v-if="error?.fields?.responsibleUserId" :class="$style.error">
				{{ error.fields.responsibleUserId }}
			</p>
		</div>
		<div :class="$style.field">
			<label :class="$style.label" for="oa-follow-up-due">{{ t('Due date') }}</label>
			<input id="oa-follow-up-due"
				v-model="dueDate"
				type="date"
				:aria-invalid="!!error?.fields?.dueDate">
			<p v-if="error?.fields?.dueDate" :class="$style.error">
				{{ error.fields.dueDate }}
			</p>
		</div>
		<template #actions>
			<NcButton @click="emit('close')">
				{{ t('Cancel') }}
			</NcButton>
			<NcButton type="submit" variant="primary" :disabled="saving || !title.trim()">
				{{ followUp ? t('Save') : t('Add follow-up') }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<style module>
.field {
	margin: 12px 0;
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 8px;
}

.label {
	font-weight: bold;
	width: 100%;
}

.error {
	color: var(--color-error-text, var(--color-error));
	width: 100%;
}
</style>
