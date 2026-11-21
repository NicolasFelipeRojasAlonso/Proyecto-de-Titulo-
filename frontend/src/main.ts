import { createApp } from 'vue'
import App from './App.vue'
import { router } from './router'
import { restaurarSesion } from './composables/useSession'
import './styles/tokens.css'
import './styles/base.css'

async function bootstrap() {
  await restaurarSesion()
  createApp(App).use(router).mount('#app')
}

bootstrap()
