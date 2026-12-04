import { defineAtriumModule } from '@refactor-circus/atrium'
import { defineComponent, h } from 'vue'

/*
 * A second module built against the v2.1 SDK, loaded after the refused 1.x one:
 * the modules around a refused module still load.
 */
export default defineAtriumModule({
  key: 'companion',
  integration: null,
  widgets: {
    'companion.widget': defineComponent({ name: 'CompanionWidget', setup: () => () => h('div', { 'data-testid': 'companion-widget' }, 'Companion') })
  }
})
