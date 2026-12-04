import { defineConfig } from 'vitest/config'

/*
 * The browser layer (AC 1, D-010): the Nuxt-built app, booted in Chromium
 * (Playwright) from a page laid out as the Blade page is, with fixture
 * modules built against the SDK. The global setup builds the app once.
 */
export default defineConfig({
  test: {
    include: ['test/browser/**/*.test.ts'],
    environment: 'node',
    globalSetup: ['test/browser/global-setup.ts'],
    testTimeout: 60_000,
    hookTimeout: 60_000,
    fileParallelism: false
  }
})
