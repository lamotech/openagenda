<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import ErrorNote from './ErrorNote.vue'
import { del, get, post, toApiError, type ApiError } from '../api'
import { t } from '../l10n'

/**
 * Personal calendar subscription (webcal feed) with a secret link.
 * The feed holds meeting times only, never agenda items.
 */
const emit = defineEmits<{ close: [] }>()
type Subscription = { enabled: boolean, urls: Record<string, string> | null, memberOfCommittees: number }
const status = ref<Subscription | null>(null)
const scope = ref<'mine' | 'all'>('mine')
const busy = ref(false)
const copied = ref(false)
const error = ref<ApiError | null>(null)

const url = computed(() => status.value?.urls?.[scope.value] ?? '')
const webcalUrl = computed(() => url.value.replace(/^https?:/, 'webcal:'))

onMounted(async () => {
	try {
		status.value = await get<Subscription>('/me/calendar')
		if (status.value && status.value.memberOfCommittees === 0) {
			scope.value = 'all'
		}
	} catch (e) {
		error.value = toApiError(e)
	}
})

async function run(fn: () => Promise<Subscription>) {
	busy.value = true
	error.value = null
	copied.value = false
	try {
		status.value = await fn()
	} catch (e) {
		error.value = toApiError(e)
	} finally {
		busy.value = false
	}
}

function create() {
	return run(() => post('/me/calendar/token'))
}

function renew() {
	if (window.confirm(t('Create a new link? Calendars subscribed with the current link stop updating.'))) {
		return run(() => post('/me/calendar/token'))
	}
}

function revoke() {
	if (window.confirm(t('Turn off the calendar link? Calendars subscribed with it stop updating.'))) {
		return run(() => del('/me/calendar/token'))
	}
}

async function copy() {
	try {
		await navigator.clipboard.writeText(url.value)
		copied.value = true
	} catch {
		copied.value = false
	}
}
</script>

<template>
	<NcDialog :name="t('Subscribe to meetings in your calendar')"
		size="normal"
		@update:open="open => !open && emit('close')">
		<NcLoadingIcon v-if="!status && !error" :size="32" />
		<ErrorNote :error="error" />
		<template v-if="status">
			<p :class="$style.muted">
				{{ t('Add the meetings to Nextcloud Calendar, Outlook or your phone with a personal link. The calendar is updated automatically when meetings are created or moved.') }}
			</p>
			<template v-if="!status.enabled">
				<NcButton variant="primary" :disabled="busy" @click="create">
					{{ t('Create calendar link') }}
				</NcButton>
			</template>
			<template v-else>
				<div :class="$style.scopes" role="radiogroup" :aria-label="t('Meetings in the calendar')">
					<NcCheckboxRadioSwitch v-model="scope"
						type="radio"
						value="mine"
						name="scope">
						{{ t('My committees ({count})', { count: status.memberOfCommittees }) }}
					</NcCheckboxRadioSwitch>
					<NcCheckboxRadioSwitch v-model="scope"
						type="radio"
						value="all"
						name="scope">
						{{ t('All meetings') }}
					</NcCheckboxRadioSwitch>
				</div>
				<NcTextField :model-value="url" :label="t('Calendar link')" readonly />
				<div :class="$style.row">
					<NcButton variant="primary" @click="copy">
						{{ copied ? t('Copied') : t('Copy link') }}
					</NcButton>
					<NcButton :href="webcalUrl">
						{{ t('Open in calendar app') }}
					</NcButton>
				</div>
				<p :class="$style.muted">
					{{ t('In Nextcloud Calendar: choose "+ New calendar" → "New subscription from link (read-only)" and paste the link.') }}
				</p>
				<p :class="$style.muted">
					{{ t('Keep the link to yourself: anyone with it can see the meeting times. The calendar only contains meetings, never agenda items.') }}
				</p>
			</template>
		</template>
		<template #actions>
			<template v-if="status?.enabled">
				<NcButton :disabled="busy" @click="renew">
					{{ t('New link') }}
				</NcButton>
				<NcButton variant="error" :disabled="busy" @click="revoke">
					{{ t('Turn off') }}
				</NcButton>
			</template>
			<NcButton @click="emit('close')">
				{{ t('Close') }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<style module>
.muted {
	color: var(--color-text-maxcontrast);
	margin: 8px 0;
}

.scopes {
	display: flex;
	gap: 16px;
	margin-bottom: 8px;
}

.row {
	display: flex;
	gap: 8px;
	margin: 8px 0;
}
</style>
