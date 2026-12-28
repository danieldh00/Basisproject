import { createApp } from 'vue'

import App from './App.vue'
import router from './router'
import './assets/tokens.css'
import './assets/main.css'
import './assets/controls.css'

createApp(App).use(router).mount('#app')
