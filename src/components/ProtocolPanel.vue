<script setup lang="ts">
import { onMounted, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import ErrorNote from './ErrorNote.vue'
import SignDeclarationDialog from './SignDeclarationDialog.vue'
import StatusBadge from './StatusBadge.vue'
import { PasswordConfirmationCancelledError } from '@nextcloud/password-confirmation'
import { get, post, protocolHtmlUrl, protocolPdfUrl, signProtocol, signProtocolByDeclaration, toApiError, type ApiError } from '../api'
import { formatDateTime } from '../format'
import { t } from '../l10n'
import type { Journalization, JournalizationResult, Meeting, MeetingPermissions, Protocol, SigningStatus } from '../types'

const props = defineProps<{ meeting: Meeting, permissions: MeetingPermissions }>()
const protocols = ref<Protocol[]>([])
const selected = ref<Protocol | null>(null)
const journalizations = ref<Journalization[]>([])
const journalResult = ref<JournalizationResult | null>(null)
const loading = ref(true)
const busy = ref(false)
const error = ref<ApiError | null>(null)

async function load(selectId?: string) {
	loading.value = true
	try {
		protocols.value = await get<Protocol[]>('/meetings/' + props.meeting.id + '/protocols')
		const id = selectId ?? protocols.value[0]?.id
		if (id) {
			await select(id)
		}
	} catch (e) {
		error.value = toApiError(e)
	} finally {
		loading.value = false
	}
}

async function select(id: string) {
	const protocol = await get<Protocol>('/protocols/' + id)
	selected.value = protocol
	journalizations.value = protocol.status === 'approved' ? await get<Journalization[]>('/protocols/' + id + '/journalizations') : []
}

async function run(action: () => Promise<unknown>) {
	busy.value = true
	error.value = null
	try {
		await action()
	} catch (e) {
		error.value = toApiError(e)
	} finally {
		busy.value = false
	}
}

const generate = () => run(async () => {
	const protocol = await post<Protocol>('/meetings/' + props.meeting.id + '/protocols')
	await load(protocol.id)
})
const approve = () => run(async () => {
	const id = selected.value!.id
	await post('/protocols/' + id + '/approve')
	await load(id)
})
const declarationOpen = ref(false)
const declarationError = ref<ApiError | null>(null)

async function sign() {
	if (selected.value?.signing?.method === 'declaration') {
		declarationError.value = null
		declarationOpen.value = true
		return
	}
	busy.value = true
	error.value = null
	try {
		const protocol = selected.value!
		selected.value = { ...protocol, signing: await signProtocol<SigningStatus>(protocol.id) }
	} catch (e) {
		if (!(e instanceof PasswordConfirmationCancelledError)) {
			error.value = toApiError(e)
		}
	} finally {
		busy.value = false
	}
}

async function signByDeclaration(typedName: string) {
	busy.value = true
	declarationError.value = null
	try {
		const protocol = selected.value!
		const signing = await signProtocolByDeclaration<SigningStatus>(protocol.id, typedName, protocol.contentHash)
		selected.value = { ...protocol, signing }
		declarationOpen.value = false
	} catch (e) {
		declarationError.value = toApiError(e)
	} finally {
		busy.value = false
	}
}

const journalize = () => run(async () => {
	const result = await post<JournalizationResult>('/protocols/' + selected.value!.id + '/journalize')
	journalResult.value = result
	journalizations.value = result.journalizations
})

onMounted(() => load())
</script>

<template>
	<div>
		<div :class="$style.actions">
			<NcButton v-if="permissions.manageProtocol"
				variant="primary"
				:disabled="busy"
				@click="generate">
				{{ protocols.length && protocols[0].status === 'draft' ? t('Regenerate protocol') : t('Generate decision protocol') }}
			</NcButton>
		</div>
		<p v-if="!permissions.manageProtocol && meeting.status !== 'in_progress' && meeting.status !== 'completed'" :class="$style.muted">
			{{ t('The protocol can be generated once the meeting has started.') }}
		</p>
		<ErrorNote :error="error" />
		<NcLoadingIcon v-if="loading" :size="32" />
		<p v-else-if="!protocols.length">
			{{ t('No protocol has been generated yet.') }}
		</p>
		<div v-else>
			<ul :class="$style.versions">
				<li v-for="p in protocols" :key="p.id">
					<NcButton :variant="selected?.id === p.id ? 'secondary' : 'tertiary'" @click="select(p.id)">
						{{ t('Version {version}', { version: p.version }) }}
					</NcButton>
					<StatusBadge :status="p.status" :label="p.statusLabel" />
					<span :class="$style.muted">{{ t('generated {date}', { date: formatDateTime(p.generatedAt) }) }}<template v-if="p.approvedAt">, {{ t('approved {date} by {user}', { date: formatDateTime(p.approvedAt), user: p.approvedByName ?? '' }) }}</template></span>
				</li>
			</ul>
			<template v-if="selected">
				<div :class="$style.actions">
					<NcButton v-if="permissions.manageProtocol && selected.status === 'draft'"
						variant="primary"
						:disabled="busy || meeting.status !== 'completed'"
						@click="approve">
						{{ t('Approve protocol') }}
					</NcButton>
					<NcButton v-if="permissions.journalize && selected.status === 'approved'"
						variant="primary"
						:disabled="busy"
						@click="journalize">
						{{ t('Journalize in OpenCase') }}
					</NcButton>
					<NcButton v-if="selected.signing?.canSign"
						variant="primary"
						:disabled="busy"
						@click="sign">
						{{ t('Sign protocol') }}
					</NcButton>
					<NcButton :href="protocolPdfUrl(selected.id)" target="_blank">
						{{ t('Open as PDF') }}
					</NcButton>
					<NcButton :href="protocolHtmlUrl(selected.id)" target="_blank">
						{{ t('Open as HTML') }}
					</NcButton>
				</div>
				<NcNoteCard v-if="selected.status === 'draft' && meeting.status !== 'completed'" type="info">
					{{ t('The meeting must be completed before the protocol can be approved.') }}
				</NcNoteCard>
				<NcNoteCard v-if="selected.filtered" type="info">
					{{ t('Filtered view: items you do not have access to are left out. The official protocol is held by the secretariat.') }}
				</NcNoteCard>
				<NcNoteCard v-if="selected.status === 'approved'" type="success">
					{{ selected.verified
						? t('Approved and locked (SHA-256 {hash}…, integrity verified).', { hash: selected.contentHash.slice(0, 16) })
						: t('Approved and locked (SHA-256 {hash}…, INTEGRITY NOT VERIFIED).', { hash: selected.contentHash.slice(0, 16) }) }}
				</NcNoteCard>
				<section v-if="selected.status === 'approved' && selected.signing" :class="$style.signing">
					<h3>{{ t('Signatures') }}</h3>
					<p :class="$style.muted">
						<template v-if="selected.signing.signable">
							{{ t('{count} of {total} committee members have signed.', { count: selected.signing.signatures.length, total: selected.signing.members.length }) }}
						</template>
						<template v-else>
							{{ t('A newer approved version exists; signatures are collected on the latest version.') }}
						</template>
						<template v-if="selected.signing.signed">
							{{ ' ' + t('You have signed this version.') }}
						</template>
					</p>
					<ul>
						<li v-for="s in selected.signing.signatures" :key="s.id">
							<StatusBadge :status="s.valid ? 'approved' : 'failed'" :label="s.valid ? t('Signed') : t('Invalid')" />
							{{ s.displayName }} – {{ formatDateTime(s.signedAt) }}
							<span :class="$style.muted">({{ s.method === 'declaration' ? t('declaration') : t('password') }})</span>
						</li>
					</ul>
					<p v-if="selected.signing.signable && selected.signing.members.some(m => !m.signed)" :class="$style.muted">
						{{ t('Missing: {names}', { names: selected.signing.members.filter(m => !m.signed).map(m => m.displayName).join(', ') }) }}
					</p>
				</section>
				<SignDeclarationDialog v-if="declarationOpen && selected.signing"
					:committee-name="meeting.committee.name"
					:meeting-title="meeting.title"
					:starts-at="meeting.startsAt"
					:version="selected.version"
					:content-hash="selected.contentHash"
					:signer-name="selected.signing.signerName ?? ''"
					:busy="busy"
					:error="declarationError"
					@confirm="signByDeclaration"
					@close="declarationOpen = false" />
				<NcNoteCard v-if="journalResult" :type="journalResult.failed ? 'error' : 'success'">
					{{ t('Journalization: {created} new, {skipped} already journalized, {failed} failed.', { created: journalResult.created, skipped: journalResult.skipped, failed: journalResult.failed }) }}
				</NcNoteCard>
				<table v-if="journalizations.length" :class="$style.table">
					<thead>
						<tr>
							<th>{{ t('OpenCase case') }}</th>
							<th>{{ t('Status') }}</th>
							<th>{{ t('Journal reference') }}</th>
							<th>{{ t('Attempts') }}</th>
							<th>{{ t('Error') }}</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="j in journalizations" :key="j.id">
							<td>{{ j.opencaseCaseId }}</td>
							<td><StatusBadge :status="j.status" :label="j.statusLabel" /></td>
							<td>{{ j.externalRef ?? '–' }}</td>
							<td>{{ j.attempts }}</td>
							<td>{{ j.errorMessage ?? '' }}</td>
						</tr>
					</tbody>
				</table>
				<iframe :class="$style.preview"
					:srcdoc="selected.html"
					sandbox=""
					:title="t('Decision protocol')" />
			</template>
		</div>
	</div>
</template>

<style module>
.actions {
	display: flex;
	gap: 8px;
	flex-wrap: wrap;
	margin: 8px 0;
}

.signing h3 {
	font-weight: bold;
	margin-top: 12px;
}

.signing li {
	display: flex;
	align-items: center;
	gap: 8px;
	margin: 4px 0;
}

.versions li {
	display: flex;
	align-items: center;
	gap: 8px;
	margin: 4px 0;
}

.preview {
	width: 100%;
	height: 640px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	background: #fff;
	margin-top: 8px;
}

.table {
	width: 100%;
	border-collapse: collapse;
	margin: 8px 0;
}

.table th, .table td {
	text-align: left;
	padding: 6px;
	border-bottom: 1px solid var(--color-border);
}

.muted {
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
}
</style>
