import { createApp } from 'vue'
import App from './App.vue'
import { focusDialog } from './directives/focusDialog'
import { router } from './router'
import { restaurarSesion } from './composables/useSession'
import './styles/tokens.css'
import './styles/base.css'

async function bootstrap() {
  await restaurarSesion()
  createApp(App).directive('focus-dialog', focusDialog).use(router).mount('#app')
}

bootstrap()
