<script setup lang="ts">
import { ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import { mdiCalendarSync } from '@mdi/js'
import CalendarSubscriptionDialog from '../components/CalendarSubscriptionDialog.vue'
import MeetingsCalendar from '../components/MeetingsCalendar.vue'
import PageHeader from '../components/PageHeader.vue'
import { can } from '../store'
import { t } from '../l10n'

const showSubscription = ref(false)
</script>

<template>
	<div>
		<PageHeader :title="t('Meetings')">
			<NcButton @click="showSubscription = true">
				<template #icon>
					<NcIconSvgWrapper :path="mdiCalendarSync" />
				</template>
				{{ t('Calendar subscription') }}
			</NcButton>
			<NcButton v-if="can('manageMeetings')" variant="primary" :to="{ name: 'meeting-new' }">
				{{ t('Create meeting') }}
			</NcButton>
		</PageHeader>
		<MeetingsCalendar />
		<CalendarSubscriptionDialog v-if="showSubscription" @close="showSubscription = false" />
	</div>
</template>
