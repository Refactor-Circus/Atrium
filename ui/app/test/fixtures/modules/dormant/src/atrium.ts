import { defineAtriumModule } from '@refactor-circus/atrium'
import { defineComponent, h } from 'vue'

/*
 * The module of an integration that is not active for the user (AC 6): the
 * app skips it, so its route never registers and its `setup()` never runs.
 */
const log = ((window as unknown as { __atriumBootLog?: string[] }).__atriumBootLog ??= [])

log.push('dormant:declared')

const DormantPage = defineComponent({
  name: 'DormantPage',
  setup: () => () => h('div', { 'data-testid': 'dormant-page' }, 'Dormant page')
})

export default defineAtriumModule({
  key: 'dormant',
  routes: [{ path: '/dormant/home', name: 'dormant-home', component: DormantPage }],
  setup() {
    log.push('dormant:setup')
  }
})
