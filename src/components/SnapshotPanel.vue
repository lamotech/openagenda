<script setup lang="ts">
import { ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import ErrorNote from './ErrorNote.vue'
import RichTextView from './RichTextView.vue'
import StatusBadge from './StatusBadge.vue'
import { get, toApiError, type ApiError } from '../api'
import { decisionLabel, formatDateTime } from '../format'
import { t } from '../l10n'
import type { Snapshot } from '../types'

defineProps<{ snapshots: Snapshot[] }>()
const selected = ref<Snapshot | null>(null)
const error = ref<ApiError | null>(null)

async function open(id: string) {
	error.value = null
	try {
		selected.value = await get('/snapshots/' + id)
	} catch (e) {
		error.value = toApiError(e)
	}
}
</script>

<template>
	<div>
		<p v-if="!snapshots.length">
			{{ t('The agenda has not been published yet.') }}
		</p>
		<ul>
			<li v-for="s in snapshots" :key="s.id" :class="$style.row">
				<strong>{{ t('Version {version}', { version: s.version }) }}</strong> – {{ t('published {date} by {user}', { date: formatDateTime(s.createdAt), user: s.createdByName }) }}
				<NcButton variant="tertiary" @click="open(s.id)">
					{{ t('Show') }}
				</NcButton>
			</li>
		</ul>
		<ErrorNote :error="error" />
		<article v-if="selected" :class="$style.snapshot">
			<h3>
				{{ t('Published agenda, version {version}', { version: selected.version }) }}
				<StatusBadge :status="selected.verified ? 'approved' : 'failed'" :label="selected.verified ? t('Integrity verified') : t('Integrity NOT verified')" />
			</h3>
			<p :class="$style.muted">
				SHA-256: {{ selected.contentHash }}
			</p>
			<template v-if="selected.content">
				<p>{{ selected.content.committee.name }} – {{ selected.content.meeting.title }}, {{ formatDateTime(selected.content.meeting.startsAt) }}</p>
				<section v-for="item in selected.content.items" :key="item.uuid" :class="$style.item">
					<h4>{{ item.number }}. {{ item.title }} <span v-if="!item.isPublic" :class="$style.closed">{{ t('Closed') }}</span></h4>
					<template v-if="!item.restricted">
						<p v-if="item.caseReference">
							{{ t('Case no.: {number}', { number: item.caseReference.caseNumber ?? '–' }) }}
						</p>
						<p v-if="item.summary">
							<strong>{{ t('Summary:') }}</strong> {{ item.summary }}
						</p>
						<template v-if="item.presentation">
							<strong>{{ t('Presentation:') }}</strong>
							<RichTextView :text="item.presentation" :markdown="selected.content.textFormat === 'markdown'" />
						</template>
						<template v-if="item.recommendation">
							<strong>{{ t('Recommendation:') }}</strong>
							<RichTextView :text="item.recommendation" :markdown="selected.content.textFormat === 'markdown'" />
						</template>
						<div v-if="item.previousTreatments.length">
							<strong>{{ t('Previous treatments:') }}</strong>
							<ul>
								<li v-for="(p, i) in item.previousTreatments" :key="i">
									{{ p.committeeName }} ({{ formatDateTime(p.meetingStartsAt) }}): {{ decisionLabel(p.decisionType, p.decisionLabel) }}<span v-if="p.decisionText"> – {{ p.decisionText }}</span>
								</li>
							</ul>
						</div>
						<div v-if="item.attachments.length">
							<strong>{{ t('Attachments (locked OpenCase versions):') }}</strong>
							<ul>
								<li v-for="a in item.attachments" :key="a.documentId">
									{{ a.title }} – {{ t('version {version}', { version: a.versionNumber ?? '?' }) }} ({{ a.versionId ?? t('unknown') }}, {{ a.accessLevel }})
								</li>
							</ul>
						</div>
					</template>
					<p v-else :class="$style.muted">
						{{ t('You do not have access to the content of this closed item.') }}
					</p>
				</section>
			</template>
		</article>
	</div>
</template>

<style module>
.row {
	margin: 6px 0;
}

.snapshot {
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	padding: 12px 16px;
	margin-top: 12px;
}

.item {
	border-top: 1px solid var(--color-border);
	padding-top: 8px;
}

.closed {
	font-size: 0.8em;
	padding: 1px 8px;
	border-radius: var(--border-radius-pill, 16px);
	background: var(--color-warning);
}

.pre {
	white-space: pre-line;
}

.muted {
	color: var(--color-text-maxcontrast);
	font-size: 0.85em;
	word-break: break-all;
}
</style>
