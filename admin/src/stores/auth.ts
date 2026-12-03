import { defineStore } from 'pinia';

import type { AdminUser } from '@/api/admin-types';
import { apiPost, apiSetToken } from '@/api/client';

const USER_KEY = 'cbm_admin_user';

interface StoredUser {
  user: AdminUser | null;
}

function readStoredUser(): AdminUser | null {
  try {
    const raw = localStorage.getItem(USER_KEY);
    return raw ? (JSON.parse(raw) as StoredUser).user : null;
  } catch {
    return null;
  }
}

export const useAuthStore = defineStore('auth', {
  state: () => ({
    token: localStorage.getItem('cbm_admin_token'),
    user: readStoredUser(),
  }),
  actions: {
    /** POST /admin/login -> { token, user } */
    async login(email: string, password: string) {
      const { data } = await apiPost<{ token: string; user: AdminUser }>('/admin/login', {
        email,
        password,
      });
      apiSetToken(data.token);
      localStorage.setItem(USER_KEY, JSON.stringify({ user: data.user }));
      this.token = data.token;
      this.user = data.user;
    },

    /** Buang sesi lokal (dipanggil guard 401 dan tombol keluar). */
    clearSession() {
      apiSetToken(null);
      localStorage.removeItem(USER_KEY);
      this.token = null;
      this.user = null;
    },

    /** POST /logout (token wajib) — best effort, sesi lokal tetap dibuang. */
    async logout() {
      try {
        await apiPost('/logout');
      } catch {
        /* token mungkin sudah kedaluwarsa */
      }
      this.clearSession();
    },
  },
});
