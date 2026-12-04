<script setup lang="ts">
import { AtriumDashboardPage } from '@refactor-circus/atrium'

/**
 * One dashboard (`d-slug`). The route keeps v2's name and `slug` param
 * (AC 7), which now holds the dashboard's uuid (D-006).
 */
const route = useRoute()
</script>

<template>
  <AtriumDashboardPage :uuid="String(route.params.slug)" />
</template>
