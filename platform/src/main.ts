import { createApp } from 'vue';
import ElementPlus from 'element-plus';
import zhCn from 'element-plus/es/locale/lang/zh-cn';
import 'element-plus/dist/index.css';
import App from './App.vue';
import '../../web/src/assets/style/admin-foundation.css';
import './style.css';

const applicationStyles = import.meta.glob('./application.css');

async function mount() {
  await applicationStyles['./application.css']?.();

  createApp(App).use(ElementPlus, { locale: zhCn }).mount('#app');
}

void mount();
