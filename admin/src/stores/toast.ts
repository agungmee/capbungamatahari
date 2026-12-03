import { defineStore } from 'pinia';

export type ToastType = 'success' | 'error' | 'info';

export interface ToastItem {
  id: number;
  type: ToastType;
  message: string;
}

let nextId = 1;

export const useToastStore = defineStore('toast', {
  state: () => ({ items: [] as ToastItem[] }),
  actions: {
    push(message: string, type: ToastType = 'info') {
      const id = nextId++;
      this.items.push({ id, type, message });
      setTimeout(() => this.dismiss(id), type === 'error' ? 6000 : 3500);
    },
    dismiss(id: number) {
      this.items = this.items.filter((item) => item.id !== id);
    },
  },
});
