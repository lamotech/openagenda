<script setup lang="ts">
import { computed, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import ErrorNote from './ErrorNote.vue'
import type { ApiError } from '../api'
import { formatDateTime } from '../format'
import { t } from '../l10n'

/**
 * Signing by declaration, for users who have no Nextcloud password (OpenID Connect,
 * SAML): the user ticks the declaration and types their full name. The server
 * checks the name and that the content hash is the one shown here.
 */
const props = defineProps<{
	committeeName: string
	meetingTitle: string
	startsAt: number
	version: number
	contentHash: string
	signerName: string
	busy: boolean
	error: ApiError | null
}>()
const emit = defineEmits<{ confirm: [typedName: string], close: [] }>()

const confirmed = ref(false)
const typedName = ref('')

/**
 * Same comparison as the server: case, spacing and Unicode composition do not matter.
 * @param name a name as typed or shown
 */
const normalize = (name: string) => name.normalize('NFC').replace(/\s+/gu, ' ').trim().toLocaleLowerCase()
const nameMatches = computed(() => normalize(typedName.value) !== '' && normalize(typedName.value) === normalize(props.signerName))
const canSign = computed(() => confirmed.value && nameMatches.value && !props.busy)

function submit() {
	if (canSign.value) {
		emit('confirm', typedName.value)
	}
}
</script>

<template>
	<NcDialog :name="t('Sign protocol')"
		size="normal"
		is-form
		@submit="submit"
		@update:open="open => !open && emit('close')">
		<dl :class="$style.summary">
			<dt>{{ t('Committee') }}</dt>
			<dd>{{ committeeName }}</dd>
			<dt>{{ t('Meeting') }}</dt>
			<dd>{{ meetingTitle }}, {{ formatDateTime(startsAt) }}</dd>
			<dt>{{ t('Protocol') }}</dt>
			<dd>{{ t('Version {version}', { version }) }} · SHA-256 {{ contentHash.slice(0, 16) }}…</dd>
		</dl>
		<NcCheckboxRadioSwitch v-model="confirmed">
			{{ t('I have read the decision protocol and sign it electronically.') }}
		</NcCheckboxRadioSwitch>
		<NcTextField v-model="typedName"
			:label="t('Type your full name: {name}', { name: signerName })"
			:success="nameMatches"
			autocomplete="off"
			spellcheck="false" />
		<p :class="$style.hint">
			{{ t('The signature is bound to this version of the protocol and cannot be withdrawn.') }}
		</p>
		<ErrorNote :error="error" />
		<template #actions>
			<NcButton @click="emit('close')">
				{{ t('Cancel') }}
			</NcButton>
			<NcButton variant="primary" type="submit" :disabled="!canSign">
				{{ t('Sign protocol') }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<style module>
.summary {
	display: grid;
	grid-template-columns: auto 1fr;
	gap: 6px 16px;
	margin: 12px 0;
	padding: 10px 12px;
	border-radius: var(--border-radius-large);
	background: var(--color-background-hover);
}

.summary dt {
	color: var(--color-text-maxcontrast);
}

.summary dd {
	margin: 0;
	font-weight: 600;
	overflow-wrap: anywhere;
}

.hint {
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
	margin: 8px 0;
}
</style>
