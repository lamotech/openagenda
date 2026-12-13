<script setup lang="ts">
import { onMounted } from 'vue'
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import NcAppNavigation from '@nextcloud/vue/components/NcAppNavigation'
import NcAppNavigationItem from '@nextcloud/vue/components/NcAppNavigationItem'
import NcContent from '@nextcloud/vue/components/NcContent'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import { mdiAccountGroup, mdiAccountTie, mdiCalendarMonth, mdiClipboardCheckOutline, mdiCog, mdiEarth, mdiFolderSearch, mdiViewDashboard } from '@mdi/js'
import { publicPortalUrl } from './api'
import { can, loadMe, session } from './store'
import { t } from './l10n'

onMounted(loadMe)

// An absolute URL makes NcAppNavigationItem open the link in a new tab (target="_blank").
const publicPortalAbsoluteUrl = window.location.origin + publicPortalUrl()
</script>

<template>
	<NcContent app-name="openagenda">
		<NcAppNavigation aria-label="OpenAgenda navigation">
			<template #list>
				<NcAppNavigationItem :name="t('Overview')" :to="{ name: 'dashboard' }">
					<template #icon>
						<NcIconSvgWrapper :path="mdiViewDashboard" />
					</template>
				</NcAppNavigationItem>
				<NcAppNavigationItem :name="t('Meetings')" :to="{ name: 'meetings' }">
					<template #icon>
						<NcIconSvgWrapper :path="mdiCalendarMonth" />
					</template>
				</NcAppNavigationItem>
				<NcAppNavigationItem :name="t('Committees')" :to="{ name: 'committees' }">
					<template #icon>
						<NcIconSvgWrapper :path="mdiAccountGroup" />
					</template>
				</NcAppNavigationItem>
				<NcAppNavigationItem :name="t('Politicians')" :to="{ name: 'politicians' }">
					<template #icon>
						<NcIconSvgWrapper :path="mdiAccountTie" />
					</template>
				</NcAppNavigationItem>
				<NcAppNavigationItem :name="t('Follow-up')" :to="{ name: 'follow-ups' }">
					<template #icon>
						<NcIconSvgWrapper :path="mdiClipboardCheckOutline" />
					</template>
				</NcAppNavigationItem>
				<NcAppNavigationItem v-if="can('searchOpenCase')" :name="t('Search OpenCase')" :to="{ name: 'opencase' }">
					<template #icon>
						<NcIconSvgWrapper :path="mdiFolderSearch" />
					</template>
				</NcAppNavigationItem>
				<NcAppNavigationItem :name="t('Public page')" :href="publicPortalAbsoluteUrl">
					<template #icon>
						<NcIconSvgWrapper :path="mdiEarth" />
					</template>
				</NcAppNavigationItem>
			</template>
			<template #footer>
				<ul class="app-navigation-entry__settings">
					<NcAppNavigationItem v-if="can('configure')" :name="t('Settings')" :to="{ name: 'settings' }">
						<template #icon>
							<NcIconSvgWrapper :path="mdiCog" />
						</template>
					</NcAppNavigationItem>
				</ul>
				<p v-if="session.me" :class="$style.footer">
					{{ session.me.municipalityName }}<br>
					{{ t('Roles: {roles}', { roles: session.me.roles.map(r => r.label).join(', ') || t('none') }) }}<br>
					{{ t('OpenCase: {adapter}', { adapter: session.me.openCaseSimulated ? t('simulated (demo)') : session.me.openCaseAdapter }) }}
				</p>
			</template>
		</NcAppNavigation>
		<NcAppContent>
			<div :class="$style.content">
				<p v-if="session.me?.openCaseSimulated !== false" :class="$style.demo">
					{{ t('Demo – all cases, people and documents are fictitious.') }}
				</p>
				<NcLoadingIcon v-if="session.loading && !session.me" :size="44" />
				<NcEmptyContent v-else-if="session.error" :name="t('Error')" :description="session.error" />
				<NcEmptyContent v-else-if="session.me && !session.me.capabilities.useApp"
					:name="t('No access')"
					:description="t('You have no role in OpenAgenda. Ask an administrator to add you to one of the OpenAgenda groups.')" />
				<router-view v-else-if="session.me" :key="$route.fullPath" />
			</div>
		</NcAppContent>
	</NcContent>
</template>

<style module>
.content {
	padding: 16px 24px 48px 56px;
	max-width: 1100px;
}

.demo {
	display: inline-block;
	margin-bottom: 12px;
	padding: 2px 10px;
	border-radius: var(--border-radius-pill, 16px);
	background: var(--color-warning-hover, #fff3cd);
	color: var(--color-main-text);
	font-size: 0.9em;
}

.footer {
	padding: 8px 12px;
	font-size: 0.85em;
	color: var(--color-text-maxcontrast);
}
</style>
