<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import ErrorNote from '../components/ErrorNote.vue'
import PageHeader from '../components/PageHeader.vue'
import PoliticianDialog from '../components/PoliticianDialog.vue'
import { del, get, put, toApiError, type ApiError } from '../api'
import { can } from '../store'
import { t } from '../l10n'
import type { Party, Politician } from '../types'

/** Register of politicians: who they are and which party they represent. */
const politicians = ref<Politician[]>([])
const parties = ref<Party[]>([])
const loading = ref(true)
const error = ref<ApiError | null>(null)
const adding = ref(false)
const filter = ref('')
const saving = ref<string | null>(null)

const shown = computed(() => {
	const q = filter.value.trim().toLowerCase()
	return q === ''
		? politicians.value
		: politicians.value.filter(p => [p.displayName, p.userId, p.party?.name ?? '', p.party?.listLetter ?? ''].some(v => v.toLowerCase().includes(q)))
})

async function load() {
	try {
		[politicians.value, parties.value] = await Promise.all([get<Politician[]>('/politicians'), get<Party[]>('/parties')])
	} catch (e) {
		error.value = toApiError(e)
	} finally {
		loading.value = false
	}
}

async function changeParty(politician: Politician, partyId: string) {
	saving.value = politician.id
	error.value = null
	try {
		const updated = await put<Politician>('/politicians/' + politician.id, { partyId: partyId || null })
		politicians.value = politicians.value.map(p => p.id === updated.id ? updated : p)
	} catch (e) {
		error.value = toApiError(e)
	} finally {
		saving.value = null
	}
}

async function remove(politician: Politician) {
	if (!confirm(t('Remove {name} as politician?', { name: politician.displayName }))) return
	error.value = null
	try {
		await del('/politicians/' + politician.id)
		politicians.value = politicians.value.filter(p => p.id !== politician.id)
	} catch (e) {
		error.value = toApiError(e)
	}
}

async function onSaved() {
	adding.value = false
	await load()
}

onMounted(load)
</script>

<template>
	<div>
		<PageHeader :title="t('Politicians')" :subtitle="t('Politicians can be appointed to committees. The party is registered once per politician.')">
			<NcButton v-if="can('managePoliticians')" variant="primary" @click="adding = true">
				{{ t('New politician') }}
			</NcButton>
		</PageHeader>
		<ErrorNote :error="error" />
		<NcLoadingIcon v-if="loading" :size="44" />
		<template v-else>
			<div :class="$style.filter">
				<NcTextField v-model="filter" :label="t('Filter by name or party')" />
			</div>
			<p v-if="!politicians.length">
				{{ t('No politicians are registered.') }}
			</p>
			<table v-else :class="$style.table">
				<thead>
					<tr>
						<th>{{ t('Name') }}</th>
						<th>{{ t('Political party') }}</th>
						<th>{{ t('Committees') }}</th>
						<th v-if="can('managePoliticians')" />
					</tr>
				</thead>
				<tbody>
					<tr v-for="p in shown" :key="p.id">
						<td>
							<strong>{{ p.displayName }}</strong> <span :class="$style.muted">({{ p.userId }})</span>
						</td>
						<td>
							<select v-if="can('managePoliticians')"
								:value="p.party?.id ?? ''"
								:class="$style.select"
								:disabled="saving === p.id"
								:aria-label="t('Political party for {name}', { name: p.displayName })"
								@change="changeParty(p, ($event.target as HTMLSelectElement).value)">
								<option value="">
									{{ t('No party') }}
								</option>
								<option v-for="party in parties" :key="party.id" :value="party.id">
									{{ party.name }} ({{ party.listLetter }})
								</option>
							</select>
							<template v-else-if="p.party">
								{{ p.party.name }} <span :class="$style.muted">({{ p.party.listLetter }})</span>
							</template>
							<span v-else :class="$style.muted">–</span>
						</td>
						<td>
							<template v-if="p.committees.length">
								<router-link v-for="(c, i) in p.committees" :key="c.id" :to="{ name: 'committee', params: { id: c.id }, hash: '#tab-members' }">
									{{ c.name }}<span v-if="i < p.committees.length - 1">, </span>
								</router-link>
							</template>
							<span v-else :class="$style.muted">–</span>
						</td>
						<td v-if="can('managePoliticians')">
							<NcButton variant="tertiary" @click="remove(p)">
								{{ t('Remove') }}
							</NcButton>
						</td>
					</tr>
				</tbody>
			</table>
		</template>
		<PoliticianDialog v-if="adding" @saved="onSaved" @close="adding = false" />
	</div>
</template>

<style module>
.filter {
	max-width: 360px;
	margin-bottom: 8px;
}

.table {
	width: 100%;
	border-collapse: collapse;
}

.table th, .table td {
	text-align: left;
	padding: 8px;
	border-bottom: 1px solid var(--color-border);
	vertical-align: middle;
}

.select {
	min-width: 260px;
}

.muted {
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
}
</style>
