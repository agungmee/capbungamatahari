import type { RouteRecordRaw } from 'vue-router';
import { createRouter, createWebHistory } from 'vue-router';

import { useAuthStore } from '@/stores/auth';
import { homePathFor } from '@/utils/rbac';

const ALL_ROLES = ['super_admin', 'admin', 'gudang', 'cs'] as const;
const STAFF_ROLES = ['super_admin', 'admin'] as const;

const routes: RouteRecordRaw[] = [
  {
    path: '/login',
    name: 'login',
    component: () => import('@/pages/LoginPage.vue'),
    meta: { public: true },
  },
  {
    path: '/',
    component: () => import('@/components/layout/AdminLayout.vue'),
    children: [
      {
        path: '',
        name: 'dashboard',
        component: () => import('@/pages/DashboardPage.vue'),
        meta: { roles: STAFF_ROLES },
      },
      {
        path: 'produk',
        name: 'products',
        component: () => import('@/pages/ProductListPage.vue'),
        meta: { roles: STAFF_ROLES },
      },
      {
        path: 'produk/baru',
        name: 'product-create',
        component: () => import('@/pages/ProductFormPage.vue'),
        meta: { roles: STAFF_ROLES },
      },
      {
        path: 'produk/:id',
        name: 'product-edit',
        component: () => import('@/pages/ProductFormPage.vue'),
        meta: { roles: STAFF_ROLES },
      },
      {
        path: 'kategori',
        name: 'categories',
        component: () => import('@/pages/CategoryPage.vue'),
        meta: { roles: STAFF_ROLES },
      },
      {
        path: 'stok',
        name: 'stock',
        component: () => import('@/pages/StockPage.vue'),
        meta: { roles: ['super_admin', 'admin', 'gudang'] },
      },
      {
        path: 'pesanan',
        name: 'orders',
        component: () => import('@/pages/OrderListPage.vue'),
        meta: { roles: ALL_ROLES },
      },
      {
        path: 'pesanan/:id',
        name: 'order-detail',
        component: () => import('@/pages/OrderDetailPage.vue'),
        meta: { roles: ALL_ROLES },
      },
      {
        path: 'pelanggan',
        name: 'customers',
        component: () => import('@/pages/CustomerListPage.vue'),
        meta: { roles: ['super_admin', 'admin', 'cs'] },
      },
      {
        path: 'pelanggan/:id',
        name: 'customer-detail',
        component: () => import('@/pages/CustomerDetailPage.vue'),
        meta: { roles: ['super_admin', 'admin', 'cs'] },
      },
      {
        path: 'voucher',
        name: 'vouchers',
        component: () => import('@/pages/VoucherPage.vue'),
        meta: { roles: STAFF_ROLES },
      },
      {
        path: 'flash-sale',
        name: 'flash-sales',
        component: () => import('@/pages/FlashSaleListPage.vue'),
        meta: { roles: STAFF_ROLES },
      },
      {
        path: 'flash-sale/baru',
        name: 'flash-sale-create',
        component: () => import('@/pages/FlashSaleFormPage.vue'),
        meta: { roles: STAFF_ROLES },
      },
      {
        path: 'flash-sale/:id',
        name: 'flash-sale-edit',
        component: () => import('@/pages/FlashSaleFormPage.vue'),
        meta: { roles: STAFF_ROLES },
      },
      {
        path: 'banner',
        name: 'banners',
        component: () => import('@/pages/BannerPage.vue'),
        meta: { roles: STAFF_ROLES },
      },
      {
        path: 'halaman',
        name: 'pages',
        component: () => import('@/pages/StaticPageListPage.vue'),
        meta: { roles: STAFF_ROLES },
      },
      {
        path: 'halaman/baru',
        name: 'page-create',
        component: () => import('@/pages/StaticPageFormPage.vue'),
        meta: { roles: STAFF_ROLES },
      },
      {
        path: 'halaman/:id',
        name: 'page-edit',
        component: () => import('@/pages/StaticPageFormPage.vue'),
        meta: { roles: STAFF_ROLES },
      },
      {
        path: 'laporan',
        name: 'reports',
        component: () => import('@/pages/ReportPage.vue'),
        meta: { roles: STAFF_ROLES },
      },
      {
        path: 'tutorial',
        name: 'tutorials',
        component: () => import('@/pages/TutorialPage.vue'),
        meta: { roles: STAFF_ROLES },
      },
      {
        path: 'pengaturan',
        name: 'settings',
        component: () => import('@/pages/SettingsPage.vue'),
        meta: { roles: STAFF_ROLES },
      },
    ],
  },
  { path: '/:pathMatch(.*)*', redirect: '/' },
];

export const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes,
});

router.beforeEach((to) => {
  const auth = useAuthStore();

  if (to.meta.public === true) {
    // Sudah login -> langsung ke halaman yang berhak.
    if (auth.token && auth.user) {
      const home = homePathFor(auth.user.role);
      if (home !== '/login') return home;
      // Role tidak dikenal semua halaman -> jangan loop, paksa masuk ulang.
      auth.clearSession();
    } else if (auth.token) {
      auth.clearSession();
    }
    return true;
  }

  if (!auth.token || !auth.user) {
    if (auth.token) auth.clearSession();
    return { path: '/login', query: { redirect: to.fullPath } };
  }

  // RBAC route guard: role di luar `meta.roles` dialihkan ke halamannya sendiri.
  if (to.meta.roles && !to.meta.roles.includes(auth.user.role)) {
    return homePathFor(auth.user.role);
  }
  return true;
});
