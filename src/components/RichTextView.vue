<script setup lang="ts">
import { computed } from 'vue'
import { markdownToHtml } from '../richtext'

/**
 * Shows a long text field. Markdown goes through the allow-list renderer in
 * richtext.ts (all text escaped), so v-html is safe here. Old snapshots and
 * publications have plain text (markdown = false).
 */
const props = withDefaults(defineProps<{ text: string | null | undefined, markdown?: boolean }>(), { markdown: true })
const html = computed(() => props.markdown ? markdownToHtml(props.text) : '')
</script>

<template>
	<!-- eslint-disable-next-line vue/no-v-html -->
	<div v-if="markdown" :class="$style.rich" v-html="html" />
	<p v-else :class="$style.plain">
		{{ text }}
	</p>
</template>

<style module>
.plain {
	white-space: pre-line;
}

.rich {
	line-height: 1.5;
	overflow-wrap: anywhere;
}

.rich :global(p) {
	margin: 0 0 0.6em;
}

.rich :global(h4),
.rich :global(h5),
.rich :global(h6) {
	margin: 0.8em 0 0.3em;
	font-weight: bold;
}

.rich :global(h4) {
	font-size: 1.15em;
}

.rich :global(h5) {
	font-size: 1.05em;
}

.rich :global(ul),
.rich :global(ol) {
	margin: 0 0 0.6em;
	padding-inline-start: 1.6em;
}

.rich :global(ul) {
	list-style: disc;
}

.rich :global(ol) {
	list-style: decimal;
}

.rich :global(li.task) {
	list-style: none;
	margin-inline-start: -1.2em;
}

.rich :global(a) {
	text-decoration: underline;
}

.rich :global(blockquote) {
	margin: 0 0 0.6em;
	padding-inline-start: 1em;
	border-inline-start: 3px solid var(--color-border-dark);
	color: var(--color-text-maxcontrast);
}

.rich :global(pre) {
	background: var(--color-background-dark);
	padding: 8px;
	border-radius: var(--border-radius);
	white-space: pre-wrap;
}

.rich :global(code) {
	font-family: monospace;
}

.rich :global(table) {
	border-collapse: collapse;
	margin: 0 0 0.6em;
}

.rich :global(th),
.rich :global(td) {
	border: 1px solid var(--color-border-dark);
	padding: 4px 8px;
	text-align: start;
}

.rich :global(.callout) {
	background: var(--color-primary-element-light);
	border-inline-start: 4px solid var(--color-primary-element);
	padding: 6px 12px;
	margin: 0 0 0.6em;
	border-radius: var(--border-radius);
}

.rich :global(.callout-warn) {
	background: var(--color-warning-hover, #fff3cd);
	border-color: var(--color-warning);
}

.rich :global(.callout-error) {
	background: var(--color-error-hover, #fde8e8);
	border-color: var(--color-error);
}

.rich :global(.callout-success) {
	background: var(--color-success-hover, #e6f4ea);
	border-color: var(--color-success);
}

.rich > :global(:last-child) {
	margin-bottom: 0;
}
</style>
