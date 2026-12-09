<script setup lang="ts">
import { computed } from 'vue'

/**
 * The app's root (v2 D-079, on Nuxt): Nuxt UI's <UApp>, the route's layout
 * (the shell, `layouts/default.vue`, or `layouts/public.vue` for a page that
 * declares `meta.atrium.public`, a module's page included) and the page.
 * Nuxt's page key remounts a page when its params change, and not when only
 * its query does, as v2 did.
 */
const route = useRoute()
const layout = computed(() => (route.meta.atrium?.public ? 'public' : 'default'))
</script>

<template>
  <UApp>
    <NuxtLayout :name="layout">
      <NuxtPage />
    </NuxtLayout>
  </UApp>
</template>
