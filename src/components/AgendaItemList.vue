<script setup lang="ts">
import { computed, ref } from 'vue'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActionRouter from '@nextcloud/vue/components/NcActionRouter'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcActionSeparator from '@nextcloud/vue/components/NcActionSeparator'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import {
	mdiArrowDown,
	mdiArrowUp,
	mdiCheck,
	mdiClose,
	mdiDragVertical,
	mdiOpenInApp,
	mdiPencilOutline,
	mdiSendOutline,
} from '@mdi/js'
import StatusBadge from './StatusBadge.vue'
import { n, t } from '../l10n'
import type { AgendaItem } from '../types'

/**
 * The agenda as one compact list. The title opens the item, the "…" menu holds the
 * item actions, and the handle reorders by drag-and-drop (Move up/down stay in the
 * menu for keyboard and screen-reader users).
 */
const props = defineProps<{ items: AgendaItem[], busy: boolean }>()
const emit = defineEmits<{
	move: [item: AgendaItem, target: { direction?: 'up' | 'down', position?: number }]
	submit: [item: AgendaItem]
	approve: [item: AgendaItem]
	reject: [item: AgendaItem, reason: string]
}>()

const canReorder = computed(() => props.items.some(item => item.permissions.reorder))

// Drag-and-drop: a row only becomes draggable while the pointer is on its handle,
// so text in the row can still be selected.
const armedId = ref<string | null>(null)
const dragId = ref<string | null>(null)
const dropIndex = ref<number | null>(null)

function onDragStart(event: DragEvent, item: AgendaItem) {
	dragId.value = item.id
	event.dataTransfer?.setData('text/plain', item.id)
	if (event.dataTransfer) {
		event.dataTransfer.effectAllowed = 'move'
	}
}

function onDragOver(event: DragEvent, index: number) {
	if (!dragId.value) return
	event.preventDefault()
	const row = event.currentTarget as HTMLElement
	const box = row.getBoundingClientRect()
	dropIndex.value = event.clientY < box.top + box.height / 2 ? index : index + 1
}

function onDrop(event: DragEvent) {
	event.preventDefault()
	const from = props.items.findIndex(item => item.id === dragId.value)
	const gap = dropIndex.value
	resetDrag()
	if (from < 0 || gap === null) return
	// The gap index counts the dragged row itself; convert to the 1-based target position.
	const position = gap > from ? gap : gap + 1
	if (position !== from + 1) {
		emit('move', props.items[from], { position })
	}
}

function resetDrag() {
	armedId.value = null
	dragId.value = null
	dropIndex.value = null
}

function meta(item: AgendaItem): string {
	const parts: string[] = []
	parts.push(item.case ? t('OpenCase · {number}', { number: item.case.caseNumber ?? '–' }) : t('Item without case'))
	if (item.attachments?.length) {
		parts.push(n('%n attachment', '%n attachments', item.attachments.length))
	}
	parts.push(t('Created by {user}', { user: item.createdByName }))
	return parts.join(' · ')
}

const hasActions = (item: AgendaItem) => item.permissions.edit || item.permissions.submit || item.permissions.approve
	|| item.permissions.reject || item.permissions.reorder

// Rejecting needs a reason, asked for in a dialog.
const rejecting = ref<AgendaItem | null>(null)
const rejectReason = ref('')
function confirmReject() {
	if (!rejectReason.value.trim() || !rejecting.value) return
	emit('reject', rejecting.value, rejectReason.value)
	rejecting.value = null
	rejectReason.value = ''
}
</script>

<template>
	<div :class="$style.list">
		<div :class="[$style.row, $style.header]" aria-hidden="true">
			<span v-if="canReorder" :class="$style.handleCell" />
			<span :class="$style.number">{{ t('No.') }}</span>
			<span :class="$style.main">{{ t('Agenda item') }}</span>
			<span :class="$style.badges">{{ t('Status') }}</span>
			<span :class="$style.menuCell" />
		</div>
		<ol :class="$style.items" @dragleave.self="dropIndex = null">
			<li v-for="(item, index) in items"
				:key="item.id"
				:class="[$style.row, {
					[$style.dragging]: dragId === item.id,
					[$style.dropBefore]: dropIndex === index && dragId !== item.id,
					[$style.dropAfter]: dropIndex === index + 1 && index === items.length - 1,
				}]"
				:draggable="armedId === item.id"
				@dragstart="onDragStart($event, item)"
				@dragover="onDragOver($event, index)"
				@drop="onDrop"
				@dragend="resetDrag">
				<span v-if="canReorder" :class="$style.handleCell">
					<span v-if="item.permissions.reorder && !busy"
						:class="$style.handle"
						:title="t('Drag to change the order')"
						aria-hidden="true"
						@mousedown="armedId = item.id"
						@mouseup="armedId = null">
						<NcIconSvgWrapper :path="mdiDragVertical" :size="20" />
					</span>
				</span>
				<span :class="$style.number">{{ item.number ?? '–' }}</span>
				<div :class="$style.main">
					<router-link :to="{ name: 'item', params: { id: item.id } }" :class="$style.title">
						{{ item.title }}
					</router-link>
					<p :class="$style.muted">
						{{ meta(item) }}
					</p>
					<p v-if="item.rejectionReason && item.status === 'draft'" :class="$style.rejection">
						{{ t('Rejected: {reason}', { reason: item.rejectionReason }) }}
					</p>
				</div>
				<div :class="$style.badges">
					<StatusBadge :status="item.status" :label="item.statusLabel" />
					<StatusBadge v-if="!item.isPublic" status="pending" :label="t('Closed item')" />
					<StatusBadge v-if="item.forwardedFrom" status="forwarded" :label="t('From {committee}', { committee: item.forwardedFrom.committeeName })" />
				</div>
				<span :class="$style.menuCell">
					<NcActions v-if="hasActions(item)" :aria-label="t('Actions for {item}', { item: item.title })" :disabled="busy">
						<NcActionRouter :to="{ name: 'item', params: { id: item.id } }">
							<template #icon>
								<NcIconSvgWrapper :path="mdiOpenInApp" />
							</template>
							{{ t('Open') }}
						</NcActionRouter>
						<NcActionRouter v-if="item.permissions.edit" :to="{ name: 'item-edit', params: { id: item.id } }">
							<template #icon>
								<NcIconSvgWrapper :path="mdiPencilOutline" />
							</template>
							{{ t('Edit') }}
						</NcActionRouter>
						<NcActionButton v-if="item.permissions.submit" close-after-click @click="emit('submit', item)">
							<template #icon>
								<NcIconSvgWrapper :path="mdiSendOutline" />
							</template>
							{{ t('Submit for approval') }}
						</NcActionButton>
						<NcActionButton v-if="item.permissions.approve" close-after-click @click="emit('approve', item)">
							<template #icon>
								<NcIconSvgWrapper :path="mdiCheck" />
							</template>
							{{ t('Approve') }}
						</NcActionButton>
						<NcActionButton v-if="item.permissions.reject" close-after-click @click="rejecting = item">
							<template #icon>
								<NcIconSvgWrapper :path="mdiClose" />
							</template>
							{{ t('Reject') }}
						</NcActionButton>
						<template v-if="item.permissions.reorder">
							<NcActionSeparator />
							<NcActionButton :disabled="index === 0" close-after-click @click="emit('move', item, { direction: 'up' })">
								<template #icon>
									<NcIconSvgWrapper :path="mdiArrowUp" />
								</template>
								{{ t('Move up') }}
							</NcActionButton>
							<NcActionButton :disabled="index === items.length - 1" close-after-click @click="emit('move', item, { direction: 'down' })">
								<template #icon>
									<NcIconSvgWrapper :path="mdiArrowDown" />
								</template>
								{{ t('Move down') }}
							</NcActionButton>
						</template>
					</NcActions>
				</span>
			</li>
		</ol>

		<NcDialog v-if="rejecting"
			:name="t('Reject item')"
			size="small"
			is-form
			@submit="confirmReject"
			@update:open="open => !open && (rejecting = null)">
			<p>{{ t('The item "{item}" is sent back to the caseworker as a draft.', { item: rejecting.title }) }}</p>
			<NcTextField v-model="rejectReason" :label="t('Reason for rejection *')" required />
			<template #actions>
				<NcButton @click="rejecting = null">
					{{ t('Cancel') }}
				</NcButton>
				<NcButton type="submit" variant="error" :disabled="busy || !rejectReason.trim()">
					{{ t('Reject item') }}
				</NcButton>
			</template>
		</NcDialog>
	</div>
</template>

<style module>
.list {
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	overflow: hidden;
}

.items {
	list-style: none;
	padding: 0;
	margin: 0;
}

.row {
	display: flex;
	align-items: center;
	gap: 8px;
	padding: 10px 8px 10px 4px;
	border-top: 1px solid var(--color-border);
	background: var(--color-main-background);
}

.header {
	border-top: none;
	padding-top: 8px;
	padding-bottom: 8px;
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
}

.row:hover:not(.header) {
	background: var(--color-background-hover);
}

.handleCell {
	flex: 0 0 24px;
	display: flex;
	justify-content: center;
}

.handle {
	display: flex;
	cursor: grab;
	color: var(--color-text-maxcontrast);
}

.number {
	flex: 0 0 2em;
	text-align: end;
	font-weight: bold;
	padding-inline-end: 4px;
}

.header .number {
	font-weight: normal;
}

.main {
	flex: 1 1 auto;
	min-width: 0;
}

.title {
	font-weight: 600;
}

.title:hover,
.title:focus-visible {
	text-decoration: underline;
}

.badges {
	display: flex;
	gap: 4px;
	flex-wrap: wrap;
	justify-content: flex-end;
}

.menuCell {
	flex: 0 0 var(--default-clickable-area, 34px);
}

.muted {
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
	margin: 2px 0 0;
}

.rejection {
	color: var(--color-error-text, var(--color-error));
	font-size: 0.9em;
	margin: 2px 0 0;
}

.dragging {
	opacity: 0.4;
}

.dropBefore {
	box-shadow: inset 0 2px 0 var(--color-primary-element);
}

.dropAfter {
	box-shadow: inset 0 -2px 0 var(--color-primary-element);
}
</style>
