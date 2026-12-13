<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import { mdiChevronDown } from '@mdi/js'
import { t } from '../l10n'

/**
 * Pill-shaped tab bar with icon, optional count and label, styled like the
 * case tabs in OpenCase. Tabs that do not fit are moved into a "More" menu.
 */
export interface PillTab {
	id: string
	label: string
	/** MDI icon path */
	icon?: string
	count?: number | null
}

const props = defineProps<{ tabs: PillTab[] }>()
const active = defineModel<string>({ required: true })

const wrap = ref<HTMLElement | null>(null)
const measure = ref<HTMLElement | null>(null)
const more = ref<HTMLElement | null>(null)
const moreButton = ref<HTMLElement | null>(null)
const visibleCount = ref(props.tabs.length)
const menuOpen = ref(false)
const dropdownStyle = ref<Record<string, string | number>>({})

const visibleTabs = computed(() => props.tabs.slice(0, visibleCount.value))
const overflowTabs = computed(() => props.tabs.slice(visibleCount.value))
const activeOverflowTab = computed(() => overflowTabs.value.find(tab => tab.id === active.value))

/** Show as many tabs as fit in the parent's content box; the rest go into "More". */
function recalculate() {
	const parent = wrap.value?.parentElement
	if (!wrap.value || !measure.value || !parent) {
		return
	}
	// Measure the parent, not the (shrink-to-fit) bar itself, to avoid a resize feedback loop.
	const parentStyle = getComputedStyle(parent)
	const containerWidth = parent.clientWidth - parseFloat(parentStyle.paddingLeft) - parseFloat(parentStyle.paddingRight)
	const wrapStyle = getComputedStyle(wrap.value)
	const chrome = parseFloat(wrapStyle.paddingLeft) + parseFloat(wrapStyle.paddingRight)
		+ parseFloat(wrapStyle.borderLeftWidth) + parseFloat(wrapStyle.borderRightWidth)
	const gap = parseFloat(wrapStyle.columnGap) || 0
	const available = containerWidth - chrome

	const widths = Array.from(measure.value.querySelectorAll<HTMLElement>('[data-measure="tab"]')).map(el => el.offsetWidth)
	const moreWidth = measure.value.querySelector<HTMLElement>('[data-measure="more"]')?.offsetWidth ?? 0
	const total = widths.reduce((a, b) => a + b, 0) + gap * Math.max(widths.length - 1, 0)
	if (total <= available) {
		visibleCount.value = props.tabs.length
		return
	}
	let sum = moreWidth
	let count = 0
	for (const width of widths) {
		if (sum + gap + width > available) {
			break
		}
		sum += gap + width
		count++
	}
	visibleCount.value = count
}

function toggleMenu() {
	menuOpen.value = !menuOpen.value
	if (menuOpen.value && moreButton.value) {
		// Fixed position escapes the pill's overflow: hidden.
		const rect = moreButton.value.getBoundingClientRect()
		dropdownStyle.value = { position: 'fixed', top: rect.bottom + 4 + 'px', right: window.innerWidth - rect.right + 'px', zIndex: 9999 }
	}
}

function select(id: string) {
	active.value = id
	menuOpen.value = false
}

function onClickOutside(event: MouseEvent) {
	if (more.value && !more.value.contains(event.target as Node)) {
		menuOpen.value = false
	}
}

let observer: ResizeObserver | null = null
onMounted(() => {
	nextTick(recalculate)
	observer = new ResizeObserver(() => recalculate())
	if (wrap.value?.parentElement) {
		observer.observe(wrap.value.parentElement)
	}
	document.addEventListener('click', onClickOutside, true)
})
onBeforeUnmount(() => {
	observer?.disconnect()
	document.removeEventListener('click', onClickOutside, true)
})
watch(() => props.tabs, () => nextTick(recalculate), { deep: true })
</script>

<template>
	<div ref="wrap" :class="$style.bar" role="tablist">
		<!-- Hidden copy used only to measure the natural tab widths -->
		<div ref="measure" :class="$style.measure" aria-hidden="true">
			<span v-for="tab in tabs"
				:key="'m-' + tab.id"
				data-measure="tab"
				:class="[$style.tab, $style.activeTab]">
				<span :class="$style.top">
					<NcIconSvgWrapper v-if="tab.icon"
						inline
						:path="tab.icon"
						:size="20" />
					<span v-if="tab.count != null" :class="$style.count">{{ tab.count }}</span>
				</span>
				<span :class="$style.label">{{ tab.label }}</span>
			</span>
			<span data-measure="more" :class="[$style.tab, $style.moreButton]">{{ t('More') }} ▾</span>
		</div>

		<button v-for="tab in visibleTabs"
			:key="tab.id"
			type="button"
			role="tab"
			:aria-selected="active === tab.id"
			:class="[$style.tab, active === tab.id && $style.activeTab]"
			@click="active = tab.id">
			<span :class="$style.top">
				<NcIconSvgWrapper v-if="tab.icon"
					inline
					:path="tab.icon"
					:size="20" />
				<span v-if="tab.count != null" :class="$style.count">{{ tab.count }}</span>
			</span>
			<span :class="$style.label">{{ tab.label }}</span>
		</button>

		<div v-if="overflowTabs.length" ref="more" :class="$style.overflow">
			<button ref="moreButton"
				type="button"
				:class="[$style.tab, activeOverflowTab ? $style.activeTab : $style.moreButton]"
				:aria-expanded="menuOpen"
				aria-haspopup="menu"
				@click="toggleMenu">
				<template v-if="activeOverflowTab">
					<span :class="$style.top">
						<NcIconSvgWrapper v-if="activeOverflowTab.icon"
							inline
							:path="activeOverflowTab.icon"
							:size="20" />
						<span v-if="activeOverflowTab.count != null" :class="$style.count">{{ activeOverflowTab.count }}</span>
					</span>
					<span :class="$style.label">{{ activeOverflowTab.label }}</span>
				</template>
				<template v-else>
					<span :class="$style.label">{{ t('More') }}</span>
					<NcIconSvgWrapper inline :path="mdiChevronDown" :size="16" />
				</template>
			</button>
			<div v-if="menuOpen"
				:class="$style.dropdown"
				:style="dropdownStyle"
				role="menu">
				<button v-for="tab in overflowTabs"
					:key="'o-' + tab.id"
					type="button"
					role="menuitem"
					:class="[$style.dropdownItem, active === tab.id && $style.dropdownItemActive]"
					@click="select(tab.id)">
					<NcIconSvgWrapper v-if="tab.icon"
						inline
						:path="tab.icon"
						:size="18" />
					{{ tab.label }}
					<span v-if="tab.count != null" :class="$style.count">{{ tab.count }}</span>
				</button>
			</div>
		</div>
	</div>
</template>

<style module>
.bar {
	position: relative;
	display: inline-flex;
	align-items: center;
	gap: 2px;
	border: 1px solid var(--color-border);
	border-radius: 50px;
	padding: 4px;
	background: var(--color-main-background);
	margin: 12px 0 20px;
	max-width: 100%;
	box-sizing: border-box;
	overflow: hidden;
}

.measure {
	position: absolute;
	top: 0;
	left: 0;
	visibility: hidden;
	pointer-events: none;
	display: flex;
	white-space: nowrap;
}

/*
 * Selectors are prefixed with .bar so they win over Nextcloud's global
 * button styles (button:not(.button-vue) gets a light primary background,
 * padding and min-height; :hover/:focus change the background).
 */
.bar .tab {
	background: none;
	border: none;
	margin: 0;
	min-height: 0;
	width: auto;
	padding: 8px 16px;
	cursor: pointer;
	font-size: 0.88em;
	color: var(--color-main-text);
	border-radius: 44px;
	transition: background 0.15s, color 0.15s;
	white-space: nowrap;
	display: flex;
	flex-direction: column;
	align-items: center;
	gap: 4px;
	flex-shrink: 0;
	line-height: 1.2;
}

.bar .tab:focus {
	background: none;
}

.bar .tab:hover {
	background: var(--color-background-hover);
}

.bar .activeTab,
.bar .activeTab:hover,
.bar .activeTab:focus {
	background: var(--color-primary-element-light, rgba(0, 100, 220, 0.1));
	color: var(--color-primary-element);
}

.top {
	display: flex;
	align-items: center;
	gap: 4px;
}

.label {
	font-weight: 500;
}

.activeTab .label {
	font-weight: 700;
}

.count {
	background: var(--color-background-dark);
	color: var(--color-main-text);
	padding: 1px 6px;
	border-radius: 10px;
	font-size: 0.8em;
	align-self: center;
}

.overflow {
	position: relative;
	flex-shrink: 0;
}

.bar .moreButton {
	flex-direction: row;
	gap: 4px;
}

.dropdown {
	background: var(--color-main-background);
	border: 1px solid var(--color-border);
	border-radius: 10px;
	box-shadow: 0 4px 16px rgba(0, 0, 0, 0.12);
	min-width: 180px;
	padding: 4px 0;
}

.bar .dropdownItem {
	display: flex;
	align-items: center;
	gap: 8px;
	width: 100%;
	margin: 0;
	padding: 8px 16px;
	background: none;
	border: none;
	border-radius: 0;
	cursor: pointer;
	font-size: 0.95em;
	font-weight: normal;
	color: var(--color-main-text);
	text-align: left;
	white-space: nowrap;
}

.bar .dropdownItem:focus {
	background: none;
}

.bar .dropdownItem:hover {
	background: var(--color-background-hover);
}

.bar .dropdownItemActive {
	color: var(--color-primary-element);
	font-weight: 600;
}
</style>
