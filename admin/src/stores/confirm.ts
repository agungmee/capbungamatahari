import { defineStore } from 'pinia';

export interface ConfirmOptions {
  title: string;
  message?: string;
  confirmText?: string;
  cancelText?: string;
  danger?: boolean;
}

const DEFAULTS: Required<ConfirmOptions> = {
  title: 'Konfirmasi',
  message: '',
  confirmText: 'Ya, lanjutkan',
  cancelText: 'Batal',
  danger: false,
};

/** Resolver promise dipisah dari state agar nilai reaktif pinia tetap serializable. */
let pending: ((approved: boolean) => void) | null = null;

export const useConfirmStore = defineStore('confirm', {
  state: () => ({
    open: false,
    options: { ...DEFAULTS } as Required<ConfirmOptions>,
  }),
  actions: {
    /** Dialog konfirmasi global: `if (await confirm.ask({ title: 'Hapus?' })) …` */
    ask(options: ConfirmOptions): Promise<boolean> {
      pending?.(false);
      this.options = { ...DEFAULTS, ...options };
      this.open = true;
      return new Promise<boolean>((resolve) => {
        pending = resolve;
      });
    },
    settle(approved: boolean) {
      this.open = false;
      const resolve = pending;
      pending = null;
      resolve?.(approved);
    },
  },
});
