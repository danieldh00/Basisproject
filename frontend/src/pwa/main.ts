import { createApp } from 'vue'

import PwaApp from './PwaApp.vue'
import { setAuthFailure } from './client'
import '../assets/tokens.css'
import '../assets/controls.css'
import './pwa.css'
import router from './router'
import { resetPageAfterKeyboard } from './scroll'
import { resetConfig } from './state'
import { registerServiceWorker } from './updates'
import { forgetUser } from '@/session'

// An expired session or missing 2FA: back to the sign-in screen, whichever screen asked.
setAuthFailure((reason) => {
  forgetUser()
  resetConfig()
  const current = router.currentRoute.value
  if (reason === 'unauthenticated' && current.name !== 'login') {
    void router.replace({ name: 'login', query: { terug: current.fullPath } })
  } else if (reason === 'two-factor-required') {
    void router.replace({ name: 'unavailable' })
  }
})

createApp(PwaApp).use(router).mount('#app')
resetPageAfterKeyboard()
registerServiceWorker().catch(() => undefined)
