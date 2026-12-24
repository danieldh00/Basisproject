import { createApp } from 'vue'

import { api } from '@/api/http'
import { forgetUser } from '@/session'

import '../assets/main.css'
import './theme.css'
import { askAhead } from './ahead'
import HouseApp from './HouseApp.vue'
import router from './router'

// An expired session or missing 2FA while the page is open: sign in here, inside the frame.
api.setAuthFailureHandler((reason) => {
  if (reason === 'two-factor-required') {
    void router.replace({ name: 'unavailable' })
    return
  }
  forgetUser()
  if (router.currentRoute.value.name !== 'login') void router.replace({ name: 'login' })
})

// Only for the house itself, not for the example or the sign-in screen.
if (/^\/huis\/?$/.test(window.location.pathname)) askAhead()

createApp(HouseApp).use(router).mount('#app')
