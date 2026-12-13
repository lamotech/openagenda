<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import { mdiAccountGroup, mdiCalendarMonth, mdiInformationOutline } from '@mdi/js'
import CommitteeFormDialog from '../components/CommitteeFormDialog.vue'
import CommitteeMembers from '../components/CommitteeMembers.vue'
import ErrorNote from '../components/ErrorNote.vue'
import MeetingsCalendar from '../components/MeetingsCalendar.vue'
import PageHeader from '../components/PageHeader.vue'
import SecretariatMembersDialog from '../components/SecretariatMembersDialog.vue'
import PillTabs, { type PillTab } from '../components/PillTabs.vue'
import StatusBadge from '../components/StatusBadge.vue'
import { get, toApiError, type ApiError } from '../api'
import { formatDateTime } from '../format'
import { can } from '../store'
import { t } from '../l10n'
import type { Committee } from '../types'

const props = defineProps<{ id: string }>()
const committee = ref<Committee | null>(null)
const error = ref<ApiError | null>(null)
const editing = ref(false)
const showingSecretariat = ref(false)
const memberCount = ref<number | null>(null)

// The selected tab is kept in the URL hash (#tab-…), as on the meeting page.
const TAB_IDS = ['info', 'members', 'meetings']
const hashTab = window.location.hash.replace('#tab-', '')
const tab = ref(TAB_IDS.includes(hashTab) ? hashTab : 'info')
watch(tab, (id) => {
	window.history.replaceState(window.history.state, '', window.location.pathname + window.location.search + '#tab-' + id)
})

const tabs = computed<PillTab[]>(() => [
	{ id: 'info', label: t('Info'), icon: mdiInformationOutline },
	{ id: 'members', label: t('Members'), icon: mdiAccountGroup, count: memberCount.value || null },
	{ id: 'meetings', label: t('Meetings'), icon: mdiCalendarMonth },
])

function onSaved(saved: Committee) {
	committee.value = saved
	editing.value = false
}

onMounted(async () => {
	try {
		committee.value = await get('/committees/' + props.id)
	} catch (e) {
		error.value = toApiError(e)
	}
})
</script>

<template>
	<div>
		<ErrorNote :error="error" />
		<NcLoadingIcon v-if="!committee && !error" :size="44" />
		<template v-if="committee">
			<PageHeader :title="committee.name" :subtitle="committee.active ? committee.typeLabel : t('{type} (inactive)', { type: committee.typeLabel })">
				<NcButton v-if="can('manageMeetings') && committee.canManage && committee.active" variant="primary" :to="{ name: 'meeting-new', query: { committeeId: committee.id } }">
					{{ t('Create meeting') }}
				</NcButton>
				<NcButton v-if="can('manageCommittees') && committee.canManage" @click="editing = true">
					{{ t('Edit') }}
				</NcButton>
			</PageHeader>
			<SecretariatMembersDialog v-if="showingSecretariat"
				:committee="committee"
				@close="showingSecretariat = false" />
			<CommitteeFormDialog v-if="editing"
				:committee="committee"
				@saved="onSaved"
				@close="editing = false" />

			<PillTabs v-model="tab" :tabs="tabs" />

			<section v-if="tab === 'info'">
				<dl :class="$style.info">
					<dt>{{ t('Name') }}</dt>
					<dd>{{ committee.name }}</dd>
					<dt>{{ t('Short name') }}</dt>
					<dd>{{ committee.shortName || '–' }}</dd>
					<dt>{{ t('Committee type') }}</dt>
					<dd>{{ committee.typeLabel }}</dd>
					<dt>{{ t('Status') }}</dt>
					<dd>
						<StatusBadge :status="committee.active ? 'approved' : 'withdrawn'" :label="committee.active ? t('Active') : t('Inactive')" />
					</dd>
					<dt>{{ t('Secretariat') }}</dt>
					<dd>
						<template v-if="committee.secretariatGroup">
							{{ t('Members of the group') }}
							<button type="button"
								:class="$style.linkButton"
								:title="t('Show the members of the group')"
								@click="showingSecretariat = true">
								{{ committee.secretariatGroup }}
							</button>
						</template>
						<button v-else
							type="button"
							:class="$style.linkButton"
							:title="t('Show the secretaries')"
							@click="showingSecretariat = true">
							{{ t('All secretaries') }}
						</button>
					</dd>
					<dt>{{ t('Description') }}</dt>
					<dd :class="$style.pre">
						{{ committee.description || '–' }}
					</dd>
					<dt>{{ t('Created') }}</dt>
					<dd>{{ formatDateTime(committee.createdAt) }}</dd>
				</dl>
			</section>

			<!-- Kept mounted so the member count in the tab is known from the start. -->
			<section v-show="tab === 'members'">
				<CommitteeMembers :committee-id="committee.id" :can-manage="can('manageMembers') && committee.canManage" @count="memberCount = $event" />
			</section>

			<section v-if="tab === 'meetings'">
				<MeetingsCalendar :committee-id="committee.id" />
			</section>
		</template>
	</div>
</template>

<style module>
.linkButton {
	all: unset;
	cursor: pointer;
	color: var(--color-primary-element);
	text-decoration: underline;
	font-weight: bold;
}

.linkButton:focus-visible {
	outline: 2px solid var(--color-primary-element);
	outline-offset: 2px;
	border-radius: 2px;
}

.info {
	display: grid;
	grid-template-columns: max-content 1fr;
	gap: 8px 24px;
	max-width: 760px;
}

.info dt {
	font-weight: bold;
}

.info dd {
	margin: 0;
}

.pre {
	white-space: pre-line;
}
</style>
