<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import CommitteeMemberDialog from './CommitteeMemberDialog.vue'
import ErrorNote from './ErrorNote.vue'
import { del, get, put, toApiError, type ApiError } from '../api'
import { dayKey, formatDate } from '../format'
import { t } from '../l10n'
import type { CommitteeMember } from '../types'

/**
 * Committee members, sorted by the server: chair, vice chair, members, substitutes.
 * Current members are listed first; former and future members (outside their
 * membership period today) below them.
 */
const props = defineProps<{ committeeId: string, canManage: boolean }>()
const emit = defineEmits<{ count: [count: number] }>()
const members = ref<CommitteeMember[]>([])
const error = ref<ApiError | null>(null)
const adding = ref(false)
const editing = ref<CommitteeMember | null>(null)

const current = computed(() => members.value.filter(m => m.current))
const others = computed(() => members.value.filter(m => !m.current))
const groups = computed(() => [
	{ key: 'current', title: null, list: current.value },
	{ key: 'others', title: t('Former and future members'), list: others.value },
].filter(g => g.list.length))

function today(): string {
	return dayKey(Date.now() / 1000)
}

/**
 * A YYYY-MM-DD date as a readable date (noon UTC avoids day shifts).
 * @param value date (YYYY-MM-DD)
 */
function date(value: string): string {
	return formatDate(Date.parse(value + 'T12:00:00Z') / 1000)
}

function period(m: CommitteeMember): string {
	if (m.validFrom && m.validUntil) return date(m.validFrom) + ' – ' + date(m.validUntil)
	if (m.validFrom) return t('From {date}', { date: date(m.validFrom) })
	if (m.validUntil) return t('Until {date}', { date: date(m.validUntil) })
	return ''
}

function state(m: CommitteeMember): string {
	return m.validUntil !== null && m.validUntil < today() ? t('Former member') : t('Future member')
}

async function load() {
	try {
		members.value = await get('/committees/' + props.committeeId + '/members')
		emit('count', current.value.length)
	} catch (e) {
		error.value = toApiError(e)
	}
}

async function onSaved() {
	adding.value = false
	editing.value = null
	await load()
}

/**
 * Ends the membership today: the member keeps access to the meetings of their period.
 * @param member the membership to end
 */
async function end(member: CommitteeMember) {
	if (!confirm(t('End the membership of {name} today? The member keeps access to the meetings held while they were a member.', { name: member.displayName }))) return
	error.value = null
	try {
		await put('/committees/' + props.committeeId + '/members/' + member.id, { validUntil: today() })
		await load()
	} catch (e) {
		error.value = toApiError(e)
	}
}

async function remove(member: CommitteeMember) {
	if (!confirm(t('Remove {name} from the committee? The membership is deleted, also for past meetings. To let a member leave the committee, end the membership instead.', { name: member.displayName }))) return
	error.value = null
	try {
		await del('/committees/' + props.committeeId + '/members/' + member.id)
		await load()
	} catch (e) {
		error.value = toApiError(e)
	}
}

onMounted(load)
</script>

<template>
	<section>
		<div :class="$style.header">
			<p :class="$style.muted">
				{{ t('Members can read the closed items of the committee once the agenda has been sent out.') }}
			</p>
			<NcButton v-if="canManage" variant="primary" @click="adding = true">
				{{ t('New member') }}
			</NcButton>
		</div>
		<ErrorNote :error="error" />
		<p v-if="!current.length">
			{{ t('The committee has no members.') }}
		</p>
		<template v-for="g in groups" :key="g.key">
			<h3 v-if="g.title" :class="$style.subheading">
				{{ g.title }}
			</h3>
			<table :class="$style.table">
				<thead>
					<tr>
						<th>{{ t('Role') }}</th>
						<th>{{ t('Name') }}</th>
						<th>{{ t('Political party') }}</th>
						<th>{{ t('Membership period') }}</th>
						<th v-if="canManage" />
					</tr>
				</thead>
				<tbody>
					<tr v-for="m in g.list" :key="m.id">
						<td>{{ m.roleLabel }}</td>
						<td>
							<strong>{{ m.displayName }}</strong> <span :class="$style.muted">({{ m.userId }})</span>
						</td>
						<td>
							<template v-if="m.party">
								{{ m.party.name }} <span :class="$style.muted">({{ m.party.listLetter }})</span>
							</template>
							<span v-else :class="$style.muted">–</span>
						</td>
						<td>
							{{ period(m) || '–' }}
							<span v-if="!m.current" :class="$style.muted">({{ state(m) }})</span>
						</td>
						<td v-if="canManage">
							<div :class="$style.actions">
								<NcButton variant="tertiary" @click="editing = m">
									{{ t('Edit') }}
								</NcButton>
								<NcButton v-if="m.current && (!m.validUntil || m.validUntil > today())" variant="tertiary" @click="end(m)">
									{{ t('End membership') }}
								</NcButton>
								<NcButton variant="tertiary" @click="remove(m)">
									{{ t('Remove') }}
								</NcButton>
							</div>
						</td>
					</tr>
				</tbody>
			</table>
		</template>
		<CommitteeMemberDialog v-if="adding || editing"
			:committee-id="committeeId"
			:existing-user-ids="members.map(m => m.userId)"
			:member="editing ?? undefined"
			@saved="onSaved"
			@close="adding = false; editing = null" />
	</section>
</template>

<style module>
.header {
	display: flex;
	justify-content: space-between;
	align-items: center;
	gap: 12px;
	flex-wrap: wrap;
	margin-bottom: 8px;
}

.subheading {
	margin-top: 24px;
}

.table {
	width: 100%;
	border-collapse: collapse;
}

.table th, .table td {
	text-align: left;
	padding: 8px;
	border-bottom: 1px solid var(--color-border);
}

.actions {
	display: flex;
	flex-wrap: wrap;
	gap: 4px;
	justify-content: flex-end;
}

.muted {
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
}
</style>
