<script setup lang="ts">
import { ref, watch } from 'vue'
import { t } from '../l10n'

/**
 * Date and time as two native inputs. When a date is chosen while the time is
 * empty, the time is set to `defaultTime`. Emits a Date (local time) once both
 * parts are set, otherwise null.
 */
const props = withDefaults(defineProps<{ label: string, defaultTime?: string, required?: boolean, error?: string }>(), {
	defaultTime: '10:00',
	required: false,
	error: '',
})
const model = defineModel<Date | null>({ default: null })
const id = 'oa-datetime-' + Math.random().toString(36).slice(2)

const pad = (n: number) => String(n).padStart(2, '0')
const dateOf = (d: Date | null) => d ? `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}` : ''
const timeOf = (d: Date | null) => d ? `${pad(d.getHours())}:${pad(d.getMinutes())}` : ''

const date = ref(dateOf(model.value))
const time = ref(timeOf(model.value))

// Changes from outside (e.g. the end time defaulted from the start time, or a loaded meeting).
watch(model, (value) => {
	if (value === null && (!date.value || !time.value)) {
		return
	}
	date.value = dateOf(value)
	time.value = timeOf(value)
})

function emitValue() {
	const next = date.value && time.value ? new Date(`${date.value}T${time.value}:00`) : null
	if (next?.getTime() !== model.value?.getTime()) {
		model.value = next
	}
}

function onDate(value: string) {
	date.value = value
	if (value && !time.value) {
		time.value = props.defaultTime
	}
	emitValue()
}

function onTime(value: string) {
	time.value = value
	emitValue()
}
</script>

<template>
	<fieldset :class="$style.field">
		<legend :class="$style.label">
			{{ label }}<span v-if="required" aria-hidden="true"> *</span>
		</legend>
		<div :class="$style.inputs">
			<input :id="id + '-date'"
				type="date"
				:value="date"
				:aria-label="t('{label}: date', { label })"
				:aria-invalid="!!error"
				@input="onDate(($event.target as HTMLInputElement).value)">
			<input :id="id + '-time'"
				type="time"
				:value="time"
				:aria-label="t('{label}: time', { label })"
				:aria-invalid="!!error"
				@input="onTime(($event.target as HTMLInputElement).value)">
		</div>
		<p v-if="error" :class="$style.error">
			{{ error }}
		</p>
	</fieldset>
</template>

<style module>
.field {
	border: none;
	padding: 0;
	margin: 0;
}

.label {
	font-weight: 600;
	margin-bottom: 4px;
	padding: 0;
}

.inputs {
	display: flex;
	gap: 8px;
	flex-wrap: wrap;
}

.inputs input {
	min-height: var(--default-clickable-area, 34px);
}

.error {
	color: var(--color-error-text, var(--color-error));
	margin: 4px 0 0;
}
</style>
