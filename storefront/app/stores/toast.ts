import { defineStore } from 'pinia';

export interface ToastMsg {
  id: number;
  text: string;
  type: 'success' | 'error' | 'info';
}

let seq = 0;

export const useToastStore = defineStore('toast', {
  state: () => ({
    toasts: [] as ToastMsg[],
  }),
  actions: {
    show(text: string, type: ToastMsg['type'] = 'success') {
      const id = ++seq;
      this.toasts.push({ id, text, type });
      setTimeout(() => this.dismiss(id), 2500);
    },
    success(text: string) { this.show(text, 'success'); },
    error(text: string) { this.show(text, 'error'); },
    info(text: string) { this.show(text, 'info'); },
    dismiss(id: number) {
      this.toasts = this.toasts.filter((t) => t.id !== id);
    },
  },
});
