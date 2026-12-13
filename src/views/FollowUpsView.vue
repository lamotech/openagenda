<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import ErrorNote from '../components/ErrorNote.vue'
import FollowUpList from '../components/FollowUpList.vue'
import PageHeader from '../components/PageHeader.vue'
import PillTabs, { type PillTab } from '../components/PillTabs.vue'
import { get, toApiError, type ApiError } from '../api'
import { can } from '../store'
import { t } from '../l10n'
import type { FollowUp } from '../types'

/** Follow-up of decisions across meetings (beslutningsopfølgning). */
const route = useRoute()
const router = useRouter()
const FILTERS = ['mine', 'active', 'overdue', 'closed', 'all']
const filter = ref(FILTERS.includes(String(route.query.filter)) ? String(route.query.filter) : (can('manageFollowUps') ? 'active' : 'mine'))
const tabs: PillTab[] = [
	{ id: 'mine', label: t('Assigned to me') },
	{ id: 'active', label: t('Active tasks') },
	{ id: 'overdue', label: t('Overdue') },
	{ id: 'closed', label: t('Closed tasks') },
	{ id: 'all', label: t('All') },
]
const followUps = ref<FollowUp[]>([])
const loading = ref(true)
const error = ref<ApiError | null>(null)

async function load() {
	loading.value = true
	error.value = null
	try {
		followUps.value = await get('/follow-ups', { filter: filter.value })
	} catch (e) {
		error.value = toApiError(e)
	} finally {
		loading.value = false
	}
}

watch(filter, (value) => {
	router.replace({ query: { ...route.query, filter: value } })
	load()
})
onMounted(load)
</script>

<template>
	<div>
		<PageHeader :title="t('Follow-up')" :subtitle="t('Follow-up of decisions: tasks, responsible users and due dates')" />
		<PillTabs v-model="filter" :tabs="tabs" />
		<ErrorNote :error="error" />
		<NcLoadingIcon v-if="loading" :size="32" />
		<FollowUpList v-else
			:follow-ups="followUps"
			show-item
			@changed="load" />
	</div>
</template>
