<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import CommitteeFormDialog from '../components/CommitteeFormDialog.vue'
import ErrorNote from '../components/ErrorNote.vue'
import PageHeader from '../components/PageHeader.vue'
import StatusBadge from '../components/StatusBadge.vue'
import { get, toApiError, type ApiError } from '../api'
import { can } from '../store'
import { t } from '../l10n'
import type { Committee } from '../types'

const router = useRouter()
const committees = ref<Committee[]>([])
const loading = ref(true)
const error = ref<ApiError | null>(null)
const creating = ref(false)

async function load() {
	loading.value = true
	try {
		committees.value = await get('/committees')
	} catch (e) {
		error.value = toApiError(e)
	} finally {
		loading.value = false
	}
}

function onCreated(committee: Committee) {
	creating.value = false
	router.push({ name: 'committee', params: { id: committee.id } })
}

onMounted(load)
</script>

<template>
	<div>
		<PageHeader :title="t('Committees')" :subtitle="t('Committees and city councils that handle cases at meetings.')">
			<NcButton v-if="can('manageCommittees')" variant="primary" @click="creating = true">
				{{ t('Create committee') }}
			</NcButton>
		</PageHeader>
		<ErrorNote :error="error" />

		<CommitteeFormDialog v-if="creating" @saved="onCreated" @close="creating = false" />

		<NcLoadingIcon v-if="loading" :size="44" />
		<table v-else :class="$style.table">
			<thead>
				<tr>
					<th>{{ t('Name') }}</th>
					<th>{{ t('Type') }}</th>
					<th>{{ t('Status') }}</th>
				</tr>
			</thead>
			<tbody>
				<tr v-for="c in committees"
					:key="c.id"
					:class="$style.row"
					@click="router.push({ name: 'committee', params: { id: c.id } })">
					<td>
						<router-link :to="{ name: 'committee', params: { id: c.id } }" @click.stop>
							{{ c.name }}
						</router-link>
						<span v-if="c.shortName" :class="$style.muted"> ({{ c.shortName }})</span>
					</td>
					<td>{{ c.typeLabel }}</td>
					<td><StatusBadge :status="c.active ? 'approved' : 'withdrawn'" :label="c.active ? t('Active') : t('Inactive')" /></td>
				</tr>
			</tbody>
		</table>
	</div>
</template>

<style module>
.table {
	width: 100%;
	border-collapse: collapse;
}

.table th, .table td {
	text-align: left;
	padding: 8px;
	border-bottom: 1px solid var(--color-border);
}

.row {
	cursor: pointer;
}

.row:hover {
	background: var(--color-background-hover);
}

.muted {
	color: var(--color-text-maxcontrast);
}
</style>
