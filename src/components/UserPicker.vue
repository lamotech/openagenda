<script setup lang="ts">
import { ref, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { get } from '../api'
import { t } from '../l10n'
import type { UserRef, UserSearchResult } from '../types'

/** Search Nextcloud users (secretariat only) and pick one. */
const props = defineProps<{ label: string }>()
const emit = defineEmits<{ select: [user: { userId: string, displayName: string } | null] }>()
const query = ref('')
const results = ref<UserSearchResult[]>([])
const selected = ref<UserRef | null>(null)
const searching = ref(false)
let timer: ReturnType<typeof setTimeout> | undefined

watch(query, (value) => {
	clearTimeout(timer)
	if (selected.value && value === selected.value.displayName) {
		return
	}
	selected.value = null
	emit('select', null)
	if (value.trim().length < 2) {
		results.value = []
		return
	}
	timer = setTimeout(async () => {
		searching.value = true
		try {
			results.value = await get('/users', { search: value })
		} catch {
			results.value = []
		} finally {
			searching.value = false
		}
	}, 250)
})

function pick(user: UserRef) {
	selected.value = user
	query.value = user.displayName
	results.value = []
	emit('select', user)
}

defineExpose({ clear: () => { query.value = ''; selected.value = null; results.value = [] } })
</script>

<template>
	<div :class="$style.picker">
		<NcTextField v-model="query" :label="props.label" :helper-text="selected ? selected.userId : t('Type at least 2 characters')" />
		<ul v-if="results.length" :class="$style.results" role="listbox">
			<li v-for="u in results" :key="u.userId">
				<NcButton variant="tertiary" wide @click="pick(u)">
					{{ u.displayName }} <span :class="$style.muted">({{ u.userId }}{{ u.roles.length ? ' · ' + u.roles.join(', ') : '' }})</span>
				</NcButton>
			</li>
		</ul>
		<p v-else-if="searching" :class="$style.muted">
			{{ t('Searching …') }}
		</p>
	</div>
</template>

<style module>
.picker {
	max-width: 480px;
}

.results {
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	margin: 4px 0;
	max-height: 240px;
	overflow-y: auto;
}

.muted {
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
}
</style>
