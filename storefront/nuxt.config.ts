import { fileURLToPath } from 'node:url';
import tailwindcss from '@tailwindcss/vite';

export default defineNuxtConfig({
  compatibilityDate: '2025-07-15',
  devtools: { enabled: false },

  modules: ['@pinia/nuxt'],

  vite: {
    plugins: [tailwindcss()],
  },

  css: [
    '@fontsource/poppins/400.css',
    '@fontsource/poppins/600.css',
    '@fontsource/poppins/700.css',
    '@fontsource/inter/400.css',
    '@fontsource/inter/600.css',
    '@fontsource/inter/700.css',
    '@cbm/shared/tokens.css',
    '~/assets/css/main.css',
  ],

  alias: {
    '@cbm/shared/tokens.css': fileURLToPath(new URL('../packages/shared/src/tokens.css', import.meta.url)),
    '@cbm/shared': fileURLToPath(new URL('../packages/shared/src/index.ts', import.meta.url)),
  },

  // Pengujian lewat tunnel (cloudflared): NUXT_DEV_ALLOWED_HOSTS=*.trycloudflare.com
  // atau '*' (izinkan semua host — hanya untuk dev).
  devServer: {
    allowedHosts: process.env.NUXT_DEV_ALLOWED_HOSTS === '*'
      ? true
      : (process.env.NUXT_DEV_ALLOWED_HOSTS ?? '').split(',').filter(Boolean),
  },

  runtimeConfig: {
    public: {
      apiBase: 'http://localhost:8000/api/v1',
      waNumber: '6285173056635',
      siteUrl: 'https://capbungamatahari.com',
    },
  },

  app: {
    head: {
      htmlAttrs: { lang: 'id' },
      meta: [
        { charset: 'utf-8' },
        { name: 'viewport', content: 'width=device-width, initial-scale=1, viewport-fit=cover' },
        { name: 'theme-color', content: '#F9EBB8' },
      ],
      link: [
        // Ikon tab disediakan layout default (favicon dari pengaturan admin,
        // fallback /favicon.ico) — tag statis di sini sengaja tidak dipakai
        // agar ikon upload-an tidak bersaing dengan ikon hardcoded.
        { rel: 'preconnect', href: 'https://fonts.gstatic.com', crossorigin: '' },
      ],
    },
    pageTransition: { name: 'page', mode: 'out-in' },
  },

  nitro: {
    prerender: {
      routes: ['/robots.txt', '/sitemap.xml'],
    },
  },

  experimental: {
    payloadExtraction: false,
  },

  typescript: { strict: true },
});
