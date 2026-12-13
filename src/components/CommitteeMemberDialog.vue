<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import ErrorNote from './ErrorNote.vue'
import FormSelect from './FormSelect.vue'
import { get, post, put, toApiError, type ApiError } from '../api'
import { t } from '../l10n'
import type { CommitteeMember, Politician } from '../types'

/**
 * Add a politician (from the register of politicians) to a committee, or – with
 * `member` – change the role and membership period of an existing member.
 */
const props = defineProps<{ committeeId: string, existingUserIds: string[], member?: CommitteeMember }>()
const emit = defineEmits<{ saved: [member: CommitteeMember], close: [] }>()

const m = props.member
const role = ref<string>(m?.role ?? 'member')
const userId = ref('')
const validFrom = ref(m?.validFrom ?? '')
const validUntil = ref(m?.validUntil ?? '')
const politicians = ref<Politician[]>([])
const loaded = ref(false)
const saving = ref(false)
const error = ref<ApiError | null>(null)

const roles = computed(() => [
	{ value: 'chair', label: t('Chair') },
	{ value: 'vice_chair', label: t('Vice chair') },
	{ value: 'member', label: t('Member') },
	{ value: 'substitute', label: t('Substitute') },
])
const options = computed(() => politicians.value
	.filter(p => !props.existingUserIds.includes(p.userId))
	.map(p => ({ value: p.userId, label: p.party ? `${p.displayName} (${p.party.listLetter} – ${p.party.name})` : p.displayName })))

onMounted(async () => {
	if (m) {
		loaded.value = true
		return
	}
	try {
		politicians.value = await get('/politicians')
	} catch (e) {
		error.value = toApiError(e)
	} finally {
		loaded.value = true
	}
})

async function save() {
	if (!m && !userId.value) {
		error.value = { message: t('Select a politician.'), fields: {}, status: 0 }
		return
	}
	saving.value = true
	error.value = null
	const period = { validFrom: validFrom.value || null, validUntil: validUntil.value || null }
	try {
		emit('saved', m
			? await put('/committees/' + props.committeeId + '/members/' + m.id, { memberRole: role.value, ...period })
			: await post('/committees/' + props.committeeId + '/members', { userId: userId.value, memberRole: role.value, ...period }))
	} catch (e) {
		error.value = toApiError(e)
	} finally {
		saving.value = false
	}
}
</script>

<template>
	<NcDialog :name="m ? t('Edit membership: {name}', { name: m.displayName }) : t('New member')"
		size="normal"
		is-form
		@submit="save"
		@update:open="open => !open && emit('close')">
		<ErrorNote :error="error" />
		<FormSelect v-model="role"
			:label="t('Role')"
			:options="roles"
			:error="error?.fields?.memberRole"
			required />
		<template v-if="!m">
			<FormSelect v-model="userId"
				:label="t('Politician')"
				:options="options"
				:placeholder="t('Select politician')"
				:error="error?.fields?.userId"
				required />
			<p v-if="loaded && !options.length" :class="$style.muted">
				{{ t('All registered politicians are already members. Register more politicians under Politicians.') }}
			</p>
			<p v-else :class="$style.muted">
				{{ t('Only registered politicians can be selected. The party is taken from the politician.') }}
			</p>
		</template>
		<div :class="$style.period">
			<div :class="$style.field">
				<label :class="$style.label" for="oa-member-from">{{ t('Member from') }}</label>
				<input id="oa-member-from"
					v-model="validFrom"
					type="date"
					:aria-invalid="!!error?.fields?.validFrom">
				<p v-if="error?.fields?.validFrom" :class="$style.error">
					{{ error.fields.validFrom }}
				</p>
			</div>
			<div :class="$style.field">
				<label :class="$style.label" for="oa-member-until">{{ t('Member until') }}</label>
				<input id="oa-member-until"
					v-model="validUntil"
					type="date"
					:min="validFrom || undefined"
					:aria-invalid="!!error?.fields?.validUntil">
				<p v-if="error?.fields?.validUntil" :class="$style.error">
					{{ error.fields.validUntil }}
				</p>
			</div>
		</div>
		<p :class="$style.muted">
			{{ t('Both dates are optional and inclusive. Access to closed items, signing and notifications for a meeting follow the membership on the day of the meeting. End a membership (e.g. at the end of the election period) instead of removing it, so the member keeps access to the meetings of their period.') }}
		</p>
		<template #actions>
			<NcButton @click="emit('close')">
				{{ t('Cancel') }}
			</NcButton>
			<NcButton type="submit" variant="primary" :disabled="saving || (!m && !userId)">
				{{ m ? t('Save') : t('Add member') }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<style module>
.muted {
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
	margin: 0;
}

.period {
	display: flex;
	flex-wrap: wrap;
	gap: 0 24px;
}

.field {
	margin: 12px 0;
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 8px;
}

.label {
	font-weight: bold;
	width: 100%;
}

.error {
	color: var(--color-error-text, var(--color-error));
	width: 100%;
}
</style>
