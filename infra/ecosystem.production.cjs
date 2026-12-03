// Ekosistem pm2 untuk Cap Bunga Matahari di produksi.
// Backend HTTP dilayani PHP-FPM langsung oleh Nginx (tanpa proses pm2).
module.exports = {
  apps: [
    {
      name: 'cbm-storefront',
      cwd: '/var/www/capbungamatahari/storefront',
      script: '.output/server/index.mjs',
      instances: 2,
      exec_mode: 'cluster',
      env: {
        NODE_ENV: 'production',
        PORT: '3050',
        HOST: '127.0.0.1',
        NUXT_PUBLIC_API_BASE: 'https://capbungamatahari.com/api/v1',
      },
      max_memory_restart: '300M',
      out_file: '/var/log/capbungamatahari/storefront-out.log',
      error_file: '/var/log/capbungamatahari/storefront-error.log',
      merge_logs: true,
    },
    {
      // Notifikasi & job antrean lain (PRD §9.8) — Redis queue.
      name: 'cbm-queue',
      cwd: '/var/www/capbungamatahari/backend',
      script: 'artisan',
      args: 'queue:work --sleep=3 --tries=3 --max-time=3600',
      interpreter: 'php',
      instances: 1,
      autorestart: true,
      max_memory_restart: '256M',
      out_file: '/var/log/capbungamatahari/queue-out.log',
      error_file: '/var/log/capbungamatahari/queue-error.log',
      merge_logs: true,
    },
    {
      // Pelepas reserve stok order kedaluwarsa tiap menit (PRD §7.8/§16).
      name: 'cbm-schedule',
      cwd: '/var/www/capbungamatahari/backend',
      script: 'artisan',
      args: 'schedule:work',
      interpreter: 'php',
      instances: 1,
      autorestart: true,
      out_file: '/var/log/capbungamatahari/schedule-out.log',
      error_file: '/var/log/capbungamatahari/schedule-error.log',
      merge_logs: true,
    },
  ],
};
