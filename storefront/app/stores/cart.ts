import { defineStore } from 'pinia';
import type { Cart, VoucherType } from '@cbm/shared';
import { apiFetch } from '~/utils/api';
import { useToastStore } from './toast';

const CART_TOKEN_KEY = 'cbm_cart_token';

function uuid(): string {
  if (import.meta.client && typeof crypto !== 'undefined' && 'randomUUID' in crypto) {
    return crypto.randomUUID();
  }
  return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
    const r = (Math.random() * 16) | 0;
    const v = c === 'x' ? r : (r & 0x3) | 0x8;
    return v.toString(16);
  });
}

interface CartState {
  cart: Cart | null;
  loading: boolean;
  badgeBounce: boolean;
  /** Item yang ikut dibayar (null = belum ada pilihan → semua dianggap terpilih). */
  selectedIds: number[] | null;
}

export const useCartStore = defineStore('cart', {
  state: (): CartState => ({
    cart: null,
    loading: false,
    badgeBounce: false,
    selectedIds: null,
  }),
  getters: {
    itemCount: (s) => s.cart?.item_count ?? 0,
    /** Voucher aktif — server menyimpannya di cart (GET /cart). */
    voucher: (s) => s.cart?.voucher ?? null,
    /** Item yang terpilih utk dibayar (null = semua). */
    selectedItems: (s) => {
      const items = s.cart?.items ?? [];
      return s.selectedIds === null ? items : items.filter((i) => s.selectedIds!.includes(i.id));
    },
    selectedSubtotal(): number {
      return this.selectedItems.reduce((sum, i) => sum + i.subtotal, 0);
    },
    selectedCount(): number {
      return this.selectedItems.length;
    },
    allSelected: (s) => {
      const items = s.cart?.items ?? [];
      if (s.selectedIds === null) return items.length > 0;
      return items.length > 0 && items.every((i) => s.selectedIds!.includes(i.id));
    },
  },
  actions: {
    /** Pastikan cart token tamu ada (client only). */
    ensureCartToken(): string {
      let t = localStorage.getItem(CART_TOKEN_KEY);
      if (!t) {
        t = uuid();
        localStorage.setItem(CART_TOKEN_KEY, t);
      }
      return t;
    },
    async fetch() {
      this.loading = true;
      try {
        this.ensureCartToken();
        const { data } = await apiFetch<Cart>('/cart');
        this.cart = data;
        this.syncSelection();
      } catch {
        this.cart = null;
      } finally {
        this.loading = false;
      }
    },
    /** Buang id yang sudah tidak ada di keranjang; null (semua) dibiarkan. */
    syncSelection(): void {
      if (this.selectedIds === null) return;
      const valid = new Set((this.cart?.items ?? []).map((i) => i.id));
      this.selectedIds = this.selectedIds.filter((id) => valid.has(id));
    },
    isItemSelected(id: number): boolean {
      return this.selectedIds === null || this.selectedIds.includes(id);
    },
    toggleSelect(id: number): void {
      const current = this.selectedIds ?? (this.cart?.items ?? []).map((i) => i.id);
      this.selectedIds = current.includes(id) ? current.filter((x) => x !== id) : [...current, id];
    },
    setAllSelected(checked: boolean): void {
      this.selectedIds = checked ? (this.cart?.items ?? []).map((i) => i.id) : [];
    },
    bounce() {
      this.badgeBounce = true;
      setTimeout(() => { this.badgeBounce = false; }, 450);
    },
    async add(variantId: number, quantity = 1) {
      const toast = useToastStore();
      try {
        const idsSebelum = new Set((this.cart?.items ?? []).map((i) => i.id));
        const { data } = await apiFetch<Cart>('/cart/items', {
          method: 'POST',
          body: { variant_id: variantId, quantity },
        });
        this.cart = data;
        this.syncSelection();
        // Item yang benar-benar baru dianggap terpilih untuk dibayar.
        if (this.selectedIds !== null) {
          for (const item of data.items) {
            if (!idsSebelum.has(item.id) && !this.selectedIds.includes(item.id)) {
              this.selectedIds.push(item.id);
            }
          }
        }
        this.bounce();
        toast.success('Ditambahkan ke keranjang');
        track('add_to_cart', { variant_id: variantId, quantity });
      } catch (err) {
        const msg = err instanceof Error ? err.message : 'Gagal menambah ke keranjang';
        toast.error(msg);
        throw err;
      }
    },
    async updateQty(itemId: number, quantity: number) {
      if (quantity < 1) return;
      try {
        const { data } = await apiFetch<Cart>(`/cart/items/${itemId}`, {
          method: 'PATCH',
          body: { quantity },
        });
        this.cart = data;
        this.syncSelection();
      } catch (err) {
        const msg = err instanceof Error ? err.message : 'Gagal memperbarui jumlah';
        useToastStore().error(msg);
      }
    },
    async remove(itemId: number) {
      try {
        const { data } = await apiFetch<Cart>(`/cart/items/${itemId}`, { method: 'DELETE' });
        this.cart = data;
        this.syncSelection();
        useToastStore().info('Item dihapus');
      } catch {
        useToastStore().error('Gagal menghapus item');
      }
    },
    /** Panggil setelah login untuk menggabung cart tamu. */
    async merge() {
      try {
        const { data } = await apiFetch<Cart>('/cart/merge', { method: 'POST' });
        this.cart = data;
        this.syncSelection();
      } catch {
        /* abaikan */
      }
    },
    async validateVoucher(code: string, subtotal: number) {
      const { data } = await apiFetch<{ code: string; type: string; value: number; discount: number }>('/vouchers/validate', {
        method: 'POST',
        body: { code, subtotal },
      });
      // Server menyimpan voucher_code di cart; sinkronkan resource lokal agar
      // keranjang dan checkout langsung melihat diskonnya.
      if (this.cart) {
        this.cart.voucher = { code: data.code, type: data.type as VoucherType, discount: data.discount };
        this.cart.discount = data.discount;
        this.cart.total = Math.max(0, this.cart.subtotal - data.discount);
      }
      return data;
    },
    async clearVoucher() {
      try {
        const { data } = await apiFetch<Cart>('/cart/voucher', { method: 'DELETE' });
        this.cart = data;
      } catch {
        if (this.cart) {
          this.cart.voucher = null;
          this.cart.discount = 0;
          this.cart.total = this.cart.subtotal;
        }
      }
    },
  },
});
