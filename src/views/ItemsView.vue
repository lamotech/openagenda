<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import ErrorNote from '../components/ErrorNote.vue'
import FormSelect from '../components/FormSelect.vue'
import PageHeader from '../components/PageHeader.vue'
import StatusBadge from '../components/StatusBadge.vue'
import { get, toApiError, type ApiError } from '../api'
import { formatDate } from '../format'
import { can } from '../store'
import { t } from '../l10n'
import type { AgendaItemSummary } from '../types'

/** Agenda items across meetings: the user's own items, or items awaiting approval. */
const route = useRoute()
const router = useRouter()

const filter = computed(() => route.query.filter === 'awaiting' && can('reviewItems') ? 'awaiting' : 'mine')
const status = computed(() => typeof route.query.status === 'string' ? route.query.status : '')
const statuses = [
	{ value: '', label: t('All statuses') },
	{ value: 'draft', label: t('Draft') },
	{ value: 'submitted', label: t('Submitted') },
	{ value: 'approved', label: t('Approved') },
	{ value: 'published', label: t('Published') },
]
const title = computed(() => filter.value === 'awaiting' ? t('Awaiting approval') : t('My agenda items'))

const items = ref<AgendaItemSummary[]>([])
const loading = ref(true)
const error = ref<ApiError | null>(null)

async function load() {
	loading.value = true
	error.value = null
	try {
		items.value = await get('/items', { filter: filter.value, status: filter.value === 'mine' ? status.value || undefined : undefined })
	} catch (e) {
		error.value = toApiError(e)
	} finally {
		loading.value = false
	}
}
watch([filter, status], load, { immediate: true })

function setStatus(value: string) {
	router.replace({ query: { ...route.query, status: value || undefined } })
}
</script>

<template>
	<div>
		<PageHeader :title="title" />
		<FormSelect v-if="filter === 'mine'"
			:model-value="status"
			:label="t('Status')"
			:options="statuses"
			:class="$style.select"
			@update:model-value="setStatus" />
		<ErrorNote :error="error" />
		<NcLoadingIcon v-if="loading" :size="44" />
		<p v-else-if="!items.length" :class="$style.muted">
			{{ filter === 'awaiting' ? t('No submitted items.') : t('You have no agenda items with this status.') }}
		</p>
		<ul v-else :class="$style.list">
			<li v-for="i in items" :key="i.id">
				<router-link :to="{ name: 'item', params: { id: i.id } }" :class="$style.row">
					<span :class="$style.main">
						<strong>{{ i.title }}</strong>
						<span :class="$style.muted">
							{{ i.meeting.committeeName }} – {{ i.meeting.title }} · {{ formatDate(i.meeting.startsAt) }}
							<template v-if="i.caseNumber"> · {{ i.caseNumber }}</template>
							<template v-if="filter === 'awaiting'"> · {{ t('Created by {user}', { user: i.createdByName }) }}</template>
						</span>
						<span v-if="i.rejectionReason" :class="$style.rejection">{{ t('Rejected: {reason}', { reason: i.rejectionReason }) }}</span>
					</span>
					<StatusBadge :status="i.status" :label="i.statusLabel" />
				</router-link>
			</li>
		</ul>
	</div>
</template>

<style module>
.select {
	max-width: 280px;
	margin-bottom: 12px;
}

.list {
	list-style: none;
	padding: 0;
	margin: 0;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	overflow: hidden;
}

.list > li + li {
	border-top: 1px solid var(--color-border);
}

.row {
	display: flex;
	align-items: center;
	gap: 12px;
	padding: 10px 14px;
	color: inherit;
}

.row:hover,
.row:focus-visible {
	background: var(--color-background-hover);
}

.main {
	flex: 1 1 auto;
	min-width: 0;
	display: flex;
	flex-direction: column;
	gap: 2px;
}

.muted {
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
}

.rejection {
	color: var(--color-error-text, var(--color-error));
	font-size: 0.9em;
}
</style>
