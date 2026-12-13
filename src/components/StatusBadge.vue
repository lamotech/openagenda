<script setup lang="ts">
import { computed } from 'vue'

/**
 * Status label with one colour scheme for all of OpenAgenda:
 * grey = planned/draft, yellow = work in progress, blue = submitted/awaiting,
 * green = step completed, red = returned/failed/overdue.
 * The text always states the status; the colour only supports it.
 */
const props = defineProps<{ status: string, label: string }>()

const tone = computed(() => {
	switch (props.status) {
	case 'published':
	case 'agenda_published':
	case 'approved':
	case 'decided':
	case 'succeeded':
	case 'completed':
	case 'done':
		return 'success'
	case 'in_progress':
	case 'pending':
	case 'agenda_preparation':
		return 'warning'
	case 'submitted':
	case 'forwarded':
		return 'info'
	case 'failed':
	case 'rejected':
	case 'withdrawn':
	case 'overdue':
		return 'error'
	default:
		return 'neutral'
	}
})
</script>

<template>
	<span :class="[$style.badge, $style[tone]]">{{ label }}</span>
</template>

<style module>
.badge {
	--tone: var(--color-text-maxcontrast);
	--tone-text: var(--color-main-text);
	display: inline-flex;
	align-items: center;
	gap: 5px;
	padding: 1px 8px;
	border-radius: var(--border-radius-pill, 16px);
	font-size: 0.85em;
	font-weight: 600;
	line-height: 1.6;
	white-space: nowrap;
	color: var(--tone-text);
	background: color-mix(in srgb, var(--tone) 16%, var(--color-main-background));
}

.badge::before {
	content: '';
	flex: 0 0 auto;
	width: 6px;
	height: 6px;
	border-radius: 50%;
	background: var(--tone);
}

.success {
	--tone: var(--color-success);
	--tone-text: var(--color-success-text, var(--color-main-text));
}

.warning {
	--tone: var(--color-warning);
	--tone-text: var(--color-warning-text, var(--color-main-text));
}

.info {
	--tone: var(--color-info, var(--color-primary-element));
	--tone-text: var(--color-info-text, var(--color-main-text));
}

.error {
	--tone: var(--color-error);
	--tone-text: var(--color-error-text, var(--color-main-text));
}
</style>
