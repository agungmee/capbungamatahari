import { defineStore } from 'pinia';
import type { WishlistItem, ProductCard as Product } from '@cbm/shared';
import { apiFetch } from '~/utils/api';
import { useAuthStore } from './auth';
import { useToastStore } from './toast';

const LS_KEY = 'cbm_wishlist';

interface WishlistState {
  ids: number[]; // product ids
}

export const useWishlistStore = defineStore('wishlist', {
  state: (): WishlistState => ({ ids: [] }),
  actions: {
    init() {
      if (!import.meta.client) return;
      try {
        const raw = localStorage.getItem(LS_KEY);
        this.ids = raw ? (JSON.parse(raw) as number[]) : [];
      } catch { this.ids = []; }
    },
    has(id: number): boolean {
      return this.ids.includes(id);
    },
    async toggle(product: Product) {
      const auth = useAuthStore();
      const toast = useToastStore();
      const idx = this.ids.indexOf(product.id);
      const adding = idx === -1;

      // Optimis lokal
      if (adding) this.ids.push(product.id);
      else this.ids.splice(idx, 1);
      if (import.meta.client) localStorage.setItem(LS_KEY, JSON.stringify(this.ids));

      if (!auth.isAuthenticated) {
        toast.info('Masuk untuk menyinkronkan wishlist');
        return;
      }
      try {
        if (adding) {
          await apiFetch('/me/wishlist', { method: 'POST', body: { product_id: product.id } });
          toast.success('Ditambahkan ke wishlist');
        } else {
          await apiFetch(`/me/wishlist/${product.id}`, { method: 'DELETE' });
          toast.info('Dihapus dari wishlist');
        }
      } catch {
        /* biarkan status lokal */
      }
    },
  },
});

export type { WishlistItem };
