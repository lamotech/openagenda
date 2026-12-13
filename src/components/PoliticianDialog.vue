<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import ErrorNote from './ErrorNote.vue'
import FormSelect from './FormSelect.vue'
import UserPicker from './UserPicker.vue'
import { get, post, toApiError, type ApiError } from '../api'
import { t } from '../l10n'
import type { Party, Politician, UserRef } from '../types'

/** Register a Nextcloud user as politician, with political party. */
const emit = defineEmits<{ saved: [politician: Politician], close: [] }>()
const user = ref<UserRef | null>(null)
const partyId = ref('')
const parties = ref<{ value: string, label: string }[]>([])
const saving = ref(false)
const error = ref<ApiError | null>(null)

const partyOptions = computed(() => [{ value: '', label: t('No party') }, ...parties.value])

onMounted(async () => {
	try {
		parties.value = (await get<Party[]>('/parties')).map((p) => ({ value: p.id, label: `${p.name} (${p.listLetter})` }))
	} catch (e) {
		error.value = toApiError(e)
	}
})

async function save() {
	if (!user.value) {
		error.value = { message: t('Select a user.'), fields: {}, status: 0 }
		return
	}
	saving.value = true
	error.value = null
	try {
		emit('saved', await post('/politicians', { userId: user.value.userId, partyId: partyId.value || null }))
	} catch (e) {
		error.value = toApiError(e)
	} finally {
		saving.value = false
	}
}
</script>

<template>
	<NcDialog :name="t('New politician')"
		size="normal"
		is-form
		@submit="save"
		@update:open="open => !open && emit('close')">
		<ErrorNote :error="error" />
		<UserPicker :label="t('User *')" @select="user = $event" />
		<FormSelect v-model="partyId"
			:label="t('Political party')"
			:options="partyOptions"
			:error="error?.fields?.partyId" />
		<template #actions>
			<NcButton @click="emit('close')">
				{{ t('Cancel') }}
			</NcButton>
			<NcButton type="submit" variant="primary" :disabled="saving || !user">
				{{ t('Add politician') }}
			</NcButton>
		</template>
	</NcDialog>
</template>
