<script setup lang="ts">
import { useRoute, useRouter } from 'vue-router'
import OpenCaseSearch from '../components/OpenCaseSearch.vue'
import PageHeader from '../components/PageHeader.vue'
import { t } from '../l10n'
import type { OpenCaseCase } from '../types'

const route = useRoute()
const router = useRouter()

function createItem(caseData: OpenCaseCase) {
	router.push({ name: 'item-new', query: { caseId: caseData.id, meetingId: route.query.meetingId } })
}
</script>

<template>
	<div>
		<PageHeader :title="t('Find case in OpenCase')" :subtitle="t('Select an existing case and create an agenda item that references it. The case stays in OpenCase.')" />
		<OpenCaseSearch :action-label="t('Create agenda item for this case')" @select="createItem" />
	</div>
</template>
