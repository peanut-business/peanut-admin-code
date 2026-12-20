import { createApp } from 'vue';
import { ElLoading } from 'element-plus';
import 'element-plus/dist/index.css';
import App from './App.vue';
import '../../web/src/assets/style/admin-foundation.css';
import './style.css';

// Optional application overrides belong in the initial stylesheet.
import.meta.glob('./application.css', { eager: true });

createApp(App).use(ElLoading).mount('#app');
