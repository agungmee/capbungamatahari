import { createPinia } from 'pinia';
import { createApp } from 'vue';

import App from './App.vue';
import { apiGet, apiSetUnauthorizedHandler } from './api/client';
import { router } from './router';
import { useAuthStore } from './stores/auth';
import './style.css';

const app = createApp(App);
const pinia = createPinia();
app.use(pinia);
app.use(router);

// Favicon mengikuti Pengaturan > Logo & Favicon (GET /brand, endpoint publik).
// Bila belum ada unggahan, tag statis di index.html (aset matahari) tetap berlaku.
void apiGet<{ favicon_url: string | null }>('/brand')
  .then(({ data }) => {
    const href = data?.favicon_url;
    if (!href) return;
    const ext = (href.split('?')[0] ?? '').split('.').pop()?.toLowerCase();
    const type =
      ext === 'svg' ? 'image/svg+xml' :
      ext === 'png' ? 'image/png' :
      ext === 'ico' ? 'image/x-icon' : 'image/png';
    const link = document.querySelector<HTMLLinkElement>('link[rel="icon"]') ?? document.createElement('link');
    link.rel = 'icon';
    link.type = type;
    link.href = href;
    if (!link.parentElement) document.head.appendChild(link);
  })
  .catch(() => {
    // Gagal fetch brand: pakai favicon statis dari index.html.
  });

// 401 dari API -> buang sesi & kembali ke login (dipasang setelah pinia siap).
apiSetUnauthorizedHandler(() => {
  const auth = useAuthStore();
  auth.clearSession();
  const current = router.currentRoute.value;
  if (current.path !== '/login') {
    void router.replace({ path: '/login', query: { redirect: current.fullPath } });
  }
});

void router.isReady().then(() => app.mount('#app'));
