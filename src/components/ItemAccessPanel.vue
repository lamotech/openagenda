<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import ErrorNote from './ErrorNote.vue'
import FormSelect from './FormSelect.vue'
import UserPicker from './UserPicker.vue'
import { del, get, post, toApiError, type ApiError } from '../api'
import { formatDateTime } from '../format'
import { t } from '../l10n'
import type { ItemAccessRule, UserRef } from '../types'

const props = defineProps<{ itemId: string, isPublic: boolean }>()
const rules = ref<ItemAccessRule[]>([])
const error = ref<ApiError | null>(null)
const user = ref<UserRef | null>(null)
const type = ref('exclude')
const reason = ref('')
const busy = ref(false)
const picker = ref<InstanceType<typeof UserPicker> | null>(null)

const types = computed(() => [
	{ value: 'exclude', label: t('Excluded (disqualified)') },
	{ value: 'grant', label: t('Access granted') },
])

async function load() {
	try {
		rules.value = await get('/items/' + props.itemId + '/access')
	} catch (e) {
		error.value = toApiError(e)
	}
}

async function add() {
	if (!user.value) {
		error.value = { message: t('Select a user.'), fields: {}, status: 0 }
		return
	}
	if (type.value === 'exclude' && !reason.value.trim()) {
		error.value = { message: t('Enter a reason for the exclusion.'), fields: {}, status: 0 }
		return
	}
	busy.value = true
	error.value = null
	try {
		await post('/items/' + props.itemId + '/access', { userId: user.value.userId, accessType: type.value, reason: reason.value })
		picker.value?.clear()
		user.value = null
		reason.value = ''
		await load()
	} catch (e) {
		error.value = toApiError(e)
	} finally {
		busy.value = false
	}
}

async function remove(rule: ItemAccessRule) {
	error.value = null
	try {
		await del('/items/' + props.itemId + '/access/' + rule.id)
		await load()
	} catch (e) {
		error.value = toApiError(e)
	}
}

onMounted(load)
</script>

<template>
	<div>
		<p :class="$style.muted">
			{{ isPublic
				? t('Exclusions record disqualification in the protocol. The item is public, so access is not restricted.')
				: t('Exclusions remove access to this closed item and are recorded as disqualification in the protocol. Grants give access to users outside the committee.') }}
		</p>
		<ErrorNote :error="error" />
		<ul v-if="rules.length" :class="$style.list">
			<li v-for="r in rules" :key="r.id">
				<strong>{{ r.displayName }}</strong> – {{ r.typeLabel }}
				<span v-if="r.reason" :class="$style.muted">({{ r.reason }})</span>
				<span :class="$style.muted">{{ formatDateTime(r.createdAt) }}</span>
				<NcButton variant="tertiary" @click="remove(r)">
					{{ t('Remove') }}
				</NcButton>
			</li>
		</ul>
		<p v-else :class="$style.muted">
			{{ t('No access rules.') }}
		</p>
		<form :class="$style.form" @submit.prevent="add">
			<UserPicker ref="picker" :label="t('User')" @select="user = $event" />
			<FormSelect v-model="type"
				:label="t('Type')"
				:options="types"
				required />
			<NcTextField v-model="reason" :label="type === 'exclude' ? t('Reason (not shown in the protocol) *') : t('Reason')" />
			<NcButton type="submit" variant="secondary" :disabled="busy || !user">
				{{ t('Add') }}
			</NcButton>
		</form>
	</div>
</template>

<style module>
.list li {
	display: flex;
	align-items: center;
	gap: 6px;
	flex-wrap: wrap;
	margin: 4px 0;
}

.form {
	display: flex;
	gap: 12px;
	align-items: flex-end;
	flex-wrap: wrap;
	margin-top: 8px;
}

.muted {
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
}
</style>
