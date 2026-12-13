<script setup lang="ts">
import { ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import MeetingFormFields from './MeetingFormFields.vue'
import { t } from '../l10n'
import type { Meeting } from '../types'

/** Dialog for creating a meeting, e.g. from a time slot selected in the calendar. */
defineProps<{ startsAt?: Date | null, endsAt?: Date | null, committeeId?: string }>()
const emit = defineEmits<{ saved: [meeting: Meeting], close: [] }>()
const fields = ref<InstanceType<typeof MeetingFormFields> | null>(null)
</script>

<template>
	<NcDialog :name="t('Create meeting')"
		size="normal"
		is-form
		@submit="fields?.submit()"
		@update:open="open => !open && emit('close')">
		<MeetingFormFields ref="fields"
			:initial="{ committeeId, startsAt, endsAt }"
			@saved="meeting => emit('saved', meeting)" />
		<template #actions>
			<NcButton @click="emit('close')">
				{{ t('Cancel') }}
			</NcButton>
			<NcButton type="submit" variant="primary" :disabled="fields?.saving">
				{{ t('Create meeting') }}
			</NcButton>
		</template>
	</NcDialog>
</template>
