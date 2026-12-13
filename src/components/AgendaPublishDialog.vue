<script setup lang="ts">
import { computed, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import { mdiInformationOutline, mdiSendOutline } from '@mdi/js'
import { n, t } from '../l10n'
import type { AgendaItem } from '../types'

/**
 * Confirmation dialog for sending out the agenda. Settings that only matter for
 * this action (approving submitted items) live here instead of on the page.
 */
const props = defineProps<{ meetingName: string, items: AgendaItem[], nextVersion: number, busy: boolean }>()
const emit = defineEmits<{ confirm: [approveSubmitted: boolean], close: [] }>()

// Approving political agenda items must be a deliberate choice, so this starts off.
const approveSubmitted = ref(false)

const isCorrection = computed(() => props.nextVersion > 1)
const count = (status: string) => props.items.filter(item => item.status === status).length
const submittedCount = computed(() => count('submitted'))
const includedCount = computed(() => count('approved') + count('published') + (approveSubmitted.value ? submittedCount.value : 0))
const excludedCount = computed(() => count('draft') + (approveSubmitted.value ? 0 : submittedCount.value))
const title = computed(() => isCorrection.value ? t('Send out new version of the agenda') : t('Send out agenda'))
</script>

<template>
	<NcDialog :name="title"
		size="normal"
		@update:open="open => !open && emit('close')">
		<p>
			{{ isCorrection
				? t('You are about to send out a new version of the agenda for {meeting}.', { meeting: meetingName })
				: t('You are about to send out the agenda for {meeting}.', { meeting: meetingName }) }}
		</p>
		<dl :class="$style.summary">
			<dt>{{ t('Agenda items to send out') }}</dt>
			<dd>{{ includedCount }}</dd>
			<dt>{{ t('Action') }}</dt>
			<dd>{{ isCorrection ? t('Corrected agenda (version {version})', { version: nextVersion }) : t('First version') }}</dd>
		</dl>
		<NcCheckboxRadioSwitch v-if="submittedCount" v-model="approveSubmitted">
			{{ n('Also approve the submitted item', 'Also approve all {count} submitted items', submittedCount, { count: submittedCount }) }}
		</NcCheckboxRadioSwitch>
		<p v-if="excludedCount" :class="$style.hint">
			{{ n('%n item is not approved and will not be included.', '%n items are not approved and will not be included.', excludedCount) }}
		</p>
		<NcNoteCard v-if="!includedCount" type="warning">
			{{ t('There are no approved items to send out.') }}
		</NcNoteCard>
		<p v-if="isCorrection" :class="$style.hint">
			<NcIconSvgWrapper :path="mdiInformationOutline" :size="16" />
			{{ t('Previously sent-out versions are kept in the version history.') }}
		</p>
		<template #actions>
			<NcButton @click="emit('close')">
				{{ t('Cancel') }}
			</NcButton>
			<NcButton variant="primary" :disabled="busy || !includedCount" @click="emit('confirm', approveSubmitted)">
				<template #icon>
					<NcIconSvgWrapper :path="mdiSendOutline" />
				</template>
				{{ title }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<style module>
.summary {
	display: grid;
	grid-template-columns: 1fr auto;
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
	text-align: end;
	font-weight: 600;
}

.hint {
	display: flex;
	align-items: center;
	gap: 6px;
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
	margin: 6px 0;
}
</style>
