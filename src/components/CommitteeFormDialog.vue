<script setup lang="ts">
import { reactive, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import ErrorNote from './ErrorNote.vue'
import FormSelect from './FormSelect.vue'
import { post, put, toApiError, type ApiError } from '../api'
import { committeeTypes } from '../format'
import { t } from '../l10n'
import { can } from '../store'
import type { Committee } from '../types'

/** Create a committee (no `committee` prop) or edit an existing one. Emits the saved committee. */
const props = defineProps<{ committee?: Committee }>()
const emit = defineEmits<{ saved: [committee: Committee], close: [] }>()

const c = props.committee
const form = reactive({
	name: c?.name ?? '',
	shortName: c?.shortName ?? '',
	type: c?.type ?? 'standing_committee',
	description: c?.description ?? '',
	active: c?.active ?? true,
})
// Only administrators may restrict a committee to its own secretariat.
const isAdmin = can('configure')
const secretariatGroup = ref(c?.secretariatGroup ?? '')
// The item number counter only matters when items are numbered per committee.
const numberedPerCommittee = !!c && c.itemNumbering !== 'meeting'
const nextItemNumber = ref<number | string>(c?.nextItemNumber ?? 1)
const currentYear = new Date().getFullYear()
const saving = ref(false)
const error = ref<ApiError | null>(null)
const localErrors = ref<Record<string, string>>({})

async function save() {
	localErrors.value = {}
	if (!form.name.trim()) {
		localErrors.value.name = t('Name is required.')
		return
	}
	saving.value = true
	error.value = null
	try {
		const data: Record<string, unknown> = isAdmin ? { ...form, secretariatGroup: secretariatGroup.value.trim() || null } : { ...form }
		if (numberedPerCommittee) {
			data.nextItemNumber = String(nextItemNumber.value).trim()
		}
		const saved = c ? await put<Committee>('/committees/' + c.id, data) : await post<Committee>('/committees', data)
		emit('saved', saved)
	} catch (e) {
		error.value = toApiError(e)
	} finally {
		saving.value = false
	}
}
</script>

<template>
	<NcDialog :name="c ? t('Edit committee') : t('Create committee')"
		size="normal"
		is-form
		@submit="save"
		@update:open="open => !open && emit('close')">
		<ErrorNote :error="error" />
		<NcTextField v-model="form.name"
			:label="t('Name *')"
			:error="!!(localErrors.name || error?.fields?.name)"
			:helper-text="localErrors.name ?? error?.fields?.name ?? ''" />
		<NcTextField v-model="form.shortName" :label="t('Short name')" />
		<FormSelect v-model="form.type"
			:label="t('Committee type')"
			:options="committeeTypes"
			required />
		<NcTextArea v-model="form.description" :label="t('Description')" resize="vertical" />
		<NcTextField v-if="isAdmin"
			v-model="secretariatGroup"
			:label="t('Secretariat group')"
			:error="!!error?.fields?.secretariatGroup"
			:helper-text="error?.fields?.secretariatGroup ?? t('Nextcloud group whose secretaries manage the committee. Leave empty to let every secretary manage it.')" />
		<NcTextField v-if="numberedPerCommittee"
			v-model="nextItemNumber"
			type="number"
			min="1"
			:label="c?.itemNumbering === 'committee_year' ? t('Next item number ({year})', { year: currentYear }) : t('Next item number')"
			:error="!!error?.fields?.nextItemNumber"
			:helper-text="error?.fields?.nextItemNumber ?? t('The number the next item sent out on one of the committee’s agendas gets.')" />
		<NcCheckboxRadioSwitch v-model="form.active" type="switch">
			{{ t('Active committee') }}
		</NcCheckboxRadioSwitch>
		<template #actions>
			<NcButton @click="emit('close')">
				{{ t('Cancel') }}
			</NcButton>
			<NcButton type="submit" variant="primary" :disabled="saving">
				{{ t('Save') }}
			</NcButton>
		</template>
	</NcDialog>
</template>
