import { defineStore } from 'pinia';
import type { User } from '@cbm/shared';
import { apiFetch, ApiError } from '~/utils/api';

interface AuthState {
  user: User | null;
  token: string | null;
  ready: boolean;
}

export const useAuthStore = defineStore('auth', {
  state: (): AuthState => ({
    user: null,
    token: null,
    ready: false,
  }),
  getters: {
    isAuthenticated: (s) => !!s.token,
  },
  actions: {
    /** Muat token dari localStorage saat aplikasi mulai (client only). */
    init() {
      if (!import.meta.client) return;
      this.token = localStorage.getItem('cbm_token');
      this.ready = true;
    },
    setSession(token: string, user: User) {
      this.token = token;
      this.user = user;
      if (import.meta.client) localStorage.setItem('cbm_token', token);
    },
    async fetchMe() {
      if (!this.token) return;
      try {
        const { data } = await apiFetch<User>('/me', { auth: true, cartToken: false });
        this.user = data;
      } catch {
        this.logout();
      }
    },
    /** Login email/atau telepon + password. */
    async login(identifier: string, password: string) {
      const { data } = await apiFetch<{ token: string; user: User }>('/auth/login', {
        method: 'POST',
        body: { identifier, password },
        auth: false,
        cartToken: false,
      });
      this.setSession(data.token, data.user);
    },
    async register(payload: { username: string; name: string; phone: string; email: string; password: string }) {
      const { data } = await apiFetch<{ token: string; user: User }>('/auth/register', {
        method: 'POST',
        body: payload,
        auth: false,
        cartToken: false,
      });
      this.setSession(data.token, data.user);
    },
    logout() {
      this.token = null;
      this.user = null;
      if (import.meta.client) localStorage.removeItem('cbm_token');
    },
  },
});
