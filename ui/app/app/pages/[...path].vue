<script setup lang="ts">
import { useI18n } from 'vue-i18n'

/**
 * A navigation link to a page no module provides (`path`): each package
 * ships its own pages for the links it adds.
 */
const route = useRoute()
const { t } = useI18n()

useHead({ title: () => t('atrium.not_found.title') })
</script>

<template>
  <UDashboardPanel>
    <template #header>
      <UDashboardNavbar :title="t('atrium.not_found.title')" />
    </template>
    <template #body>
      <UAlert
        color="neutral"
        variant="subtle"
        icon="i-lucide-construction"
        :title="t('atrium.not_found.heading')"
        :description="t('atrium.not_found.description', { path: route.path })"
      />
    </template>
  </UDashboardPanel>
</template>
