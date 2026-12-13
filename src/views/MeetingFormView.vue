<script setup lang="ts">
import { ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import NcButton from '@nextcloud/vue/components/NcButton'
import MeetingFormFields from '../components/MeetingFormFields.vue'
import PageHeader from '../components/PageHeader.vue'
import { t } from '../l10n'
import type { Meeting } from '../types'

defineProps<{ id?: string }>()
const route = useRoute()
const router = useRouter()
const fields = ref<InstanceType<typeof MeetingFormFields> | null>(null)
const initial = { committeeId: (route.query.committeeId as string) ?? '' }

function onSaved(meeting: Meeting) {
	router.push({ name: 'meeting', params: { id: meeting.id } })
}
</script>

<template>
	<div>
		<PageHeader :title="id ? t('Edit meeting') : t('Create meeting')" />
		<form :class="$style.form" novalidate @submit.prevent="fields?.submit()">
			<MeetingFormFields ref="fields"
				:meeting-id="id"
				:initial="initial"
				@saved="onSaved" />
			<div :class="$style.buttons">
				<NcButton type="submit" variant="primary" :disabled="fields?.saving">
					{{ id ? t('Save changes') : t('Create meeting') }}
				</NcButton>
				<NcButton @click="router.back()">
					{{ t('Cancel') }}
				</NcButton>
			</div>
		</form>
	</div>
</template>

<style module>
.form {
	max-width: 640px;
}

.buttons {
	display: flex;
	gap: 8px;
	margin-top: 12px;
}
</style>
