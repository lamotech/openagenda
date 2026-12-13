<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import { t } from '../l10n'

/**
 * Rich-text field for the long texts of an agenda item. Uses the Nextcloud Text
 * editor (stored as Markdown) when the Text app is installed; otherwise a plain
 * text area where Markdown may be typed.
 */
const props = defineProps<{ modelValue: string, label: string, error?: boolean, helperText?: string }>()
const emit = defineEmits<{ 'update:modelValue': [value: string] }>()

interface TextEditor { setContent: (content: string) => unknown, destroy: () => void }
// eslint-disable-next-line @typescript-eslint/no-explicit-any
const textApi = (window as any).OCA?.Text as { createEditor?: (options: Record<string, unknown>) => Promise<TextEditor> } | undefined

const container = ref<HTMLElement | null>(null)
const useTextEditor = ref(typeof textApi?.createEditor === 'function')
const failed = ref(false)
let editor: TextEditor | null = null
let lastValue = props.modelValue

onMounted(async () => {
	if (!useTextEditor.value || !container.value) {
		return
	}
	try {
		editor = await textApi!.createEditor!({
			el: container.value,
			content: props.modelValue,
			autofocus: false,
			onUpdate: ({ markdown }: { markdown: string }) => {
				// The editor normalises the Markdown; only real changes count.
				if (markdown.trim() === lastValue.trim()) {
					return
				}
				lastValue = markdown
				emit('update:modelValue', markdown)
			},
		})
	} catch (e) {
		console.error('OpenAgenda: the Text editor could not be loaded', e)
		failed.value = true
		useTextEditor.value = false
	}
})

watch(() => props.modelValue, (value) => {
	if (editor && value !== lastValue) {
		lastValue = value
		editor.setContent(value)
	}
})

onBeforeUnmount(() => {
	editor?.destroy()
	editor = null
})
</script>

<template>
	<div :class="$style.field">
		<template v-if="useTextEditor">
			<span :class="$style.label">{{ label }}</span>
			<div ref="container" :class="[$style.editor, { [$style.invalid]: error }]" />
			<p v-if="helperText" :class="[$style.helper, { [$style.errorText]: error }]">
				{{ helperText }}
			</p>
		</template>
		<NcTextArea v-else
			:model-value="modelValue"
			:label="label"
			:error="error"
			:helper-text="helperText || t('Formatting: **bold**, *italic*, lines starting with - or 1. become lists.')"
			resize="vertical"
			rows="8"
			@update:model-value="emit('update:modelValue', $event)" />
	</div>
</template>

<style module>
.field {
	display: flex;
	flex-direction: column;
	gap: 4px;
}

.label {
	font-weight: bold;
}

.editor {
	min-height: 200px;
	border: 2px solid var(--color-border-maxcontrast);
	border-radius: var(--border-radius-large);
	overflow: hidden;
}

.editor :global(.text-editor__wrapper) {
	min-height: 196px;
}

.invalid {
	border-color: var(--color-error);
}

.helper {
	margin: 0;
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
}

.errorText {
	color: var(--color-error-text, var(--color-error));
}
</style>
