import type { AdminRole } from '@/api/admin-types';

declare module 'vue-router' {
  interface RouteMeta {
    /** Halaman publik (tanpa token). */
    public?: boolean;
    /** Role yang boleh membuka route; dicek router guard. */
    roles?: readonly AdminRole[];
  }
}

export {};
