import { defineAtriumModule } from '@refactor-circus/atrium'
import { defineComponent, h } from 'vue'

/*
 * A module built for shared API 1.x (the v2.0 SDK). Atrium v2.1 provides 2.x,
 * so the page leaves it out (D-009); if it ever ran, the probe would show it.
 */
const probe = ((window as unknown as { __atriumSpike?: Record<string, unknown> }).__atriumSpike ??= {})

probe.legacyLoaded = true

export default defineAtriumModule({
  key: 'legacy',
  integration: null,
  widgets: {
    'legacy.widget': defineComponent({ name: 'LegacyWidget', setup: () => () => h('div', { 'data-testid': 'legacy-widget' }, 'Legacy') })
  }
})
