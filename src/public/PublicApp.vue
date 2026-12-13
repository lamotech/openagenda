<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { generateUrl } from '@nextcloud/router'
import RichTextView from '../components/RichTextView.vue'
import { decisionLabel } from '../format'
import { locale, n, t } from '../l10n'
import type { AttachmentFiles, PublicMeeting, PublicMeetingSummary } from '../types'

/**
 * Public portal. Talks ONLY to the separate public API (/api/public/v1),
 * which serves stored, allow-listed publication content.
 */
const apiBase = generateUrl('/apps/openagenda/api/public/v1')
const meetings = ref<PublicMeetingSummary[] | null>(null)
const meeting = ref<PublicMeeting | null>(null)
const loading = ref(false)
const error = ref('')

const dateTime = new Intl.DateTimeFormat(locale, { dateStyle: 'full', timeStyle: 'short', timeZone: 'Europe/Copenhagen' })
const fmt = (ts?: number | null) => (ts ? dateTime.format(new Date(ts * 1000)) : '')

async function fetchJson(path: string) {
	const response = await fetch(apiBase + path, { headers: { Accept: 'application/json' }, credentials: 'omit' })
	if (!response.ok) {
		throw new Error(response.status === 404 ? t('The meeting has not been made public.') : t('Could not load data.'))
	}
	return response.json()
}

async function route() {
	error.value = ''
	files.value = {}
	loading.value = true
	const match = window.location.hash.match(/^#\/meetings\/([0-9a-f-]{36})$/)
	try {
		if (match) {
			meeting.value = await fetchJson('/meetings/' + match[1])
		} else {
			meeting.value = null
			meetings.value = await fetchJson('/meetings')
		}
	} catch (e) {
		error.value = (e as Error).message
		meeting.value = null
	} finally {
		loading.value = false
	}
}

// Public attachments are addressed by item number and position; the server checks
// that the document was public when sent out and is still public in OpenCase.
const files = ref<Record<string, { files?: AttachmentFiles['files'], error?: string }>>({})
const key = (number: number, index: number) => number + ':' + index
const attachmentPath = (number: number, index: number) => '/meetings/' + meeting.value!.meeting.uuid + '/items/' + number + '/attachments/' + index + '/files'
const fileUrl = (number: number, index: number, fileId: string) => apiBase + attachmentPath(number, index) + '/' + encodeURIComponent(fileId)

async function loadFiles(number: number, index: number) {
	try {
		const result = await fetchJson(attachmentPath(number, index))
		files.value = { ...files.value, [key(number, index)]: { files: result.files } }
	} catch {
		files.value = { ...files.value, [key(number, index)]: { error: t('The attachment is not available.') } }
	}
}

onMounted(() => {
	window.addEventListener('hashchange', route)
	route()
})
onBeforeUnmount(() => window.removeEventListener('hashchange', route))
</script>

<template>
	<main :class="$style.portal">
		<p :class="$style.demo">
			{{ t('Demo – all data is fictitious.') }}
		</p>
		<p v-if="loading">
			{{ t('Loading …') }}
		</p>
		<p v-if="error" :class="$style.error">
			{{ error }} <a href="#/">{{ t('Back to the overview') }}</a>
		</p>

		<template v-if="!meeting && meetings && !loading">
			<h1>{{ t('Agendas and decisions') }}</h1>
			<p v-if="!meetings.length">
				{{ t('There are no public meetings.') }}
			</p>
			<ul :class="$style.list">
				<li v-for="m in meetings" :key="m.meeting.uuid">
					<a :href="'#/meetings/' + m.meeting.uuid">
						<strong>{{ m.committee.name }}</strong> – {{ m.meeting.title }}
					</a>
					<br>{{ fmt(m.meeting.startsAt) }} · {{ m.hasDecisions ? t('Agenda and decisions') : t('Agenda') }} · {{ n('%n item', '%n items', m.itemCount) }}
				</li>
			</ul>
		</template>

		<article v-if="meeting && !loading">
			<a href="#/">← {{ t('All meetings') }}</a>
			<p :class="$style.muted">
				{{ meeting.municipality }}
			</p>
			<h1>{{ meeting.committee.name }} – {{ meeting.meeting.title }}</h1>
			<p>
				{{ fmt(meeting.meeting.startsAt) }}<template v-if="meeting.meeting.location">
					· {{ meeting.meeting.location }}
				</template>
			</p>
			<p :class="$style.muted">
				{{ meeting.hasDecisions ? t('Decision protocol') : t('Agenda') }} · {{ t('agenda version {version}', { version: meeting.agendaVersion }) }}<template v-if="meeting.protocolVersion">
					· {{ t('protocol version {version}', { version: meeting.protocolVersion }) }}
				</template>
				· {{ t('made public {date}', { date: fmt(meeting.publishedAt) }) }}
			</p>
			<section v-for="item in meeting.items" :key="item.number" :class="$style.item">
				<h2>{{ item.number }}. {{ item.title }}</h2>
				<p v-if="item.closed" :class="$style.muted">
					{{ t('The item was considered behind closed doors.') }}
				</p>
				<template v-else>
					<p v-if="item.caseNumber" :class="$style.muted">
						{{ t('Case no. {number}', { number: item.caseNumber }) }}
					</p>
					<template v-if="item.summary">
						<h3>{{ t('Summary') }}</h3>
						<p :class="$style.pre">
							{{ item.summary }}
						</p>
					</template>
					<template v-if="item.presentation">
						<h3>{{ t('Presentation') }}</h3>
						<RichTextView :text="item.presentation" :markdown="meeting.textFormat === 'markdown'" />
					</template>
					<template v-if="item.legalBasis">
						<h3>{{ t('Legal basis') }}</h3>
						<RichTextView :text="item.legalBasis" :markdown="meeting.textFormat === 'markdown'" />
					</template>
					<template v-if="item.financialImpact">
						<h3>{{ t('Financial impact') }}</h3>
						<RichTextView :text="item.financialImpact" :markdown="meeting.textFormat === 'markdown'" />
					</template>
					<template v-if="item.recommendation">
						<h3>{{ t('Recommendation') }}</h3>
						<RichTextView :text="item.recommendation" :markdown="meeting.textFormat === 'markdown'" />
					</template>
					<div v-for="(p, i) in item.previousTreatments" :key="i" :class="$style.previous">
						<h3>{{ t('Previous treatment: {committee}, {date}', { committee: p.committeeName, date: fmt(p.meetingStartsAt) }) }}</h3>
						<p><strong>{{ decisionLabel(p.decisionType, p.decisionLabel) }}</strong><span v-if="p.decisionText"> – {{ p.decisionText }}</span></p>
					</div>
					<div v-if="item.decision" :class="$style.decision">
						<h3>{{ t('Decision') }}</h3>
						<p><strong>{{ decisionLabel(item.decision.type, item.decision.label) }}</strong></p>
						<p v-if="item.decision.text" :class="$style.pre">
							{{ item.decision.text }}
						</p>
					</div>
					<template v-if="item.attachments?.length">
						<h3>{{ t('Public attachments') }}</h3>
						<ul>
							<li v-for="(a, i) in item.attachments" :key="i">
								{{ a.title }} ({{ t('version {version}', { version: a.versionNumber ?? '?' }) }})
								<template v-if="files[key(item.number, i)]">
									<ul v-if="files[key(item.number, i)].files">
										<li v-for="f in files[key(item.number, i)].files" :key="f.id">
											<a :href="fileUrl(item.number, i, f.id)" target="_blank" rel="noopener noreferrer">{{ f.filename }}</a>
										</li>
									</ul>
									<span v-else :class="$style.muted"> – {{ files[key(item.number, i)].error }}</span>
								</template>
								<button v-else
									type="button"
									:class="$style.link"
									@click="loadFiles(item.number, i)">
									{{ t('Download') }}
								</button>
							</li>
						</ul>
					</template>
				</template>
			</section>
		</article>
	</main>
</template>

<style module>
.portal {
	max-width: 860px;
	margin: 24px auto;
	padding: 0 16px 48px;
	background: var(--color-main-background);
	border-radius: var(--border-radius-large);
}

.portal h1 {
	font-size: 1.8em;
	font-weight: bold;
	margin: 12px 0;
}

.portal h2 {
	font-size: 1.3em;
	font-weight: bold;
	margin-top: 0;
}

.portal h3 {
	font-weight: bold;
	margin: 10px 0 2px;
}

.list li {
	margin: 12px 0;
}

.list a {
	text-decoration: underline;
}

.item {
	border-top: 1px solid var(--color-border);
	padding: 16px 0;
}

.decision {
	background: var(--color-success-hover, #eef5ee);
	border-left: 4px solid var(--color-success);
	padding: 6px 12px;
	margin-top: 8px;
}

.previous {
	background: var(--color-background-hover);
	padding: 6px 12px;
	margin-top: 8px;
}

.pre {
	white-space: pre-line;
}

.link {
	background: none;
	border: none;
	padding: 0;
	margin-inline-start: 8px;
	color: var(--color-primary-element, #00679e);
	text-decoration: underline;
	cursor: pointer;
	min-height: auto;
}

.muted {
	color: var(--color-text-maxcontrast);
}

.demo {
	display: inline-block;
	padding: 2px 10px;
	border-radius: 16px;
	background: var(--color-warning, #fff3cd);
}

.error {
	color: var(--color-error-text, var(--color-error));
}
</style>

<style>
/*
 * Nextcloud's public layout makes #content a fixed, clipped flex container that
 * does not scroll itself; the app's root element must be the scroll container.
 */
#openagenda-public {
	flex: 1 1 auto;
	min-width: 0;
	height: 100%;
	overflow-y: auto;
}
</style>
