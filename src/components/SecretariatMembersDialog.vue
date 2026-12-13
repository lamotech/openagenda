<script setup lang="ts">
import { onMounted, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import ErrorNote from './ErrorNote.vue'
import { get, toApiError, type ApiError } from '../api'
import { t } from '../l10n'
import type { Committee, SecretariatMember } from '../types'

/** Members of a committee's secretariat group, or all secretaries when it has none. */
const props = defineProps<{ committee: Committee }>()
const emit = defineEmits<{ close: [] }>()
const members = ref<SecretariatMember[] | null>(null)
const error = ref<ApiError | null>(null)

onMounted(async () => {
	try {
		members.value = await get<SecretariatMember[]>('/committees/' + props.committee.id + '/secretariat')
	} catch (e) {
		error.value = toApiError(e)
	}
})
</script>

<template>
	<NcDialog :name="committee.secretariatGroup ? t('Members of the group {group}', { group: committee.secretariatGroup }) : t('All secretaries')"
		size="small"
		@update:open="open => !open && emit('close')">
		<ErrorNote :error="error" />
		<NcLoadingIcon v-if="!members && !error" :size="32" />
		<p v-else-if="members && !members.length" :class="$style.muted">
			{{ committee.secretariatGroup ? t('The group has no members.') : t('No users have the secretariat role.') }}
		</p>
		<ul v-else-if="members" :class="$style.list">
			<li v-for="m in members" :key="m.userId">
				{{ m.displayName }}
				<span v-if="!m.isSecretary" :class="$style.muted">– {{ t('does not have the secretariat role') }}</span>
			</li>
		</ul>
		<template #actions>
			<NcButton @click="emit('close')">
				{{ t('Close') }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<style module>
.list {
	list-style: disc;
	padding-inline-start: 20px;
}

.list li {
	margin: 4px 0;
}

.muted {
	color: var(--color-text-maxcontrast);
}
</style>
