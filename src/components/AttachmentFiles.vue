<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { generateUrl } from '@nextcloud/router'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import ErrorNote from './ErrorNote.vue'
import { get, toApiError, type ApiError } from '../api'
import { t } from '../l10n'
import type { AttachmentFiles } from '../types'

/**
 * Files of one attachment, with links that open them in the browser (new tab). The server checks both the
 * item (OpenAgenda) and the document (OpenCase, as the user).
 */
const props = defineProps<{ itemId: string, documentId: string }>()
const data = ref<AttachmentFiles | null>(null)
const error = ref<ApiError | null>(null)

const base = () => '/items/' + encodeURIComponent(props.itemId) + '/attachments/' + encodeURIComponent(props.documentId) + '/files'

function downloadUrl(fileId: string) {
	return generateUrl('/apps/openagenda/api/v1' + base() + '/' + encodeURIComponent(fileId) + '/download')
}

function size(bytes: number | null) {
	if (bytes === null || bytes === undefined) {
		return ''
	}
	if (bytes < 1024) {
		return t('{size} B', { size: bytes })
	}
	if (bytes < 1024 * 1024) {
		return t('{size} KB', { size: Math.round(bytes / 1024) })
	}
	return t('{size} MB', { size: (bytes / 1024 / 1024).toFixed(1) })
}

onMounted(async () => {
	try {
		data.value = await get(base())
	} catch (e) {
		error.value = toApiError(e)
	}
})
</script>

<template>
	<div :class="$style.files">
		<NcLoadingIcon v-if="!data && !error" :size="20" />
		<ErrorNote :error="error" />
		<template v-if="data">
			<NcNoteCard v-if="data.changedSinceSentOut" type="warning">
				{{ t('The document has changed in OpenCase since the agenda was sent out (sent out: version {sent}, now: version {current}). The download is the current version.', { sent: data.sentOutVersion?.versionNumber ?? '?', current: data.currentVersion?.versionNumber ?? '?' }) }}
			</NcNoteCard>
			<p v-else-if="data.sentOutVersion" :class="$style.muted">
				{{ t('Version {version}, as sent out with the agenda.', { version: data.sentOutVersion.versionNumber ?? '?' }) }}
			</p>
			<p v-if="data.viaAgenda" :class="$style.muted">
				{{ t('Available to you as a committee member through the agenda.') }}
			</p>
			<ul v-if="data.files.length">
				<li v-for="f in data.files" :key="f.id">
					<a :href="downloadUrl(f.id)" target="_blank" rel="noopener noreferrer">{{ f.filename }}</a>
					<span :class="$style.muted"> {{ size(f.size) }} · </span>
					<a :href="downloadUrl(f.id) + '?download=1'" :class="$style.muted">{{ t('Download') }}</a>
				</li>
			</ul>
			<p v-else :class="$style.muted">
				{{ t('The document has no files.') }}
			</p>
		</template>
	</div>
</template>

<style module>
.files {
	background: var(--color-background-hover);
	padding: 8px 12px;
	border-radius: var(--border-radius-large);
	margin: 4px 0 8px;
}

.files a {
	text-decoration: underline;
}

.muted {
	color: var(--color-text-maxcontrast);
}
</style>
