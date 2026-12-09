import { defineAtriumModule } from '@refactor-circus/atrium'

/*
 * A module that throws while it registers (AC 6): the app reports it with
 * `console.error` and a boot-state flag (`failedAtriumModules()`), skips
 * it, and still loads the others.
 */
const log = ((window as unknown as { __atriumBootLog?: string[] }).__atriumBootLog ??= [])

log.push('broken:declared')

export default defineAtriumModule({
  key: 'broken',
  integration: null,
  setup() {
    log.push('broken:setup')

    throw new Error('The broken fixture module throws while it registers.')
  }
})
