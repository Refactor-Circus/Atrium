<script setup lang="ts">
import { AtriumDashboardPage } from '@refactor-circus/atrium'

/** One dashboard (`d-slug`). */
const route = useRoute()
</script>

<template>
  <AtriumDashboardPage :slug="String(route.params.slug)" />
</template>
