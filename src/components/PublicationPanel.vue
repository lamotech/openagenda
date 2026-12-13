<script setup lang="ts">
import { onMounted, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import ErrorNote from './ErrorNote.vue'
import StatusBadge from './StatusBadge.vue'
import { get, post, publicPortalUrl, toApiError, type ApiError } from '../api'
import { formatDateTime } from '../format'
import { t } from '../l10n'
import type { Meeting, MeetingPermissions, Publication } from '../types'

const props = defineProps<{ meeting: Meeting, permissions: MeetingPermissions }>()
const publications = ref<Publication[]>([])
const busy = ref(false)
const error = ref<ApiError | null>(null)

async function load() {
	try {
		publications.value = await get('/meetings/' + props.meeting.id + '/publications')
	} catch (e) {
		error.value = toApiError(e)
	}
}

async function run(action: () => Promise<unknown>) {
	busy.value = true
	error.value = null
	try {
		await action()
		await load()
	} catch (e) {
		error.value = toApiError(e)
	} finally {
		busy.value = false
	}
}

const publish = () => run(() => post('/meetings/' + props.meeting.id + '/publications'))
const withdraw = (id: string) => run(() => post('/publications/' + id + '/withdraw'))
const publicUrl = publicPortalUrl() + '#/meetings/' + props.meeting.id

onMounted(load)
</script>

<template>
	<div>
		<NcNoteCard type="info">
			{{ t('The publication is built exclusively from the latest published agenda version and the latest approved protocol.') }}
			{{ t('Closed items are only shown as "Closed item", and only attachments that OpenCase marks as public are listed.') }}
		</NcNoteCard>
		<div :class="$style.actions">
			<NcButton v-if="permissions.publishPublicly"
				variant="primary"
				:disabled="busy"
				@click="publish">
				{{ publications.some(p => p.status === 'published') ? t('Make new version public') : t('Make agenda and decisions public') }}
			</NcButton>
			<NcButton :href="publicUrl" target="_blank">
				{{ t('View public page') }}
			</NcButton>
		</div>
		<p v-if="!permissions.publishPublicly && !publications.length" :class="$style.muted">
			{{ t('The agenda must be published before the meeting can be made public.') }}
		</p>
		<ErrorNote :error="error" />
		<ul>
			<li v-for="p in publications" :key="p.id" :class="$style.row">
				<StatusBadge :status="p.status" :label="p.statusLabel" />
				{{ formatDateTime(p.publishedAt) }} – {{ p.protocolVersion
					? t('agenda v{agenda}, protocol v{protocol} (with decisions)', { agenda: p.agendaVersion ?? '?', protocol: p.protocolVersion })
					: t('agenda v{agenda}, without decisions', { agenda: p.agendaVersion ?? '?' }) }}
				<NcButton v-if="permissions.publishPublicly && p.status === 'published'"
					variant="tertiary"
					:disabled="busy"
					@click="withdraw(p.id)">
					{{ t('Withdraw') }}
				</NcButton>
			</li>
		</ul>
	</div>
</template>

<style module>
.actions {
	display: flex;
	gap: 8px;
	margin: 8px 0;
}

.row {
	display: flex;
	align-items: center;
	gap: 8px;
	margin: 6px 0;
}

.muted {
	color: var(--color-text-maxcontrast);
}
</style>
