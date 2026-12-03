/**
 * Offset bar bawah untuk elemen mengambang (toast, FAB WhatsApp).
 *
 * Bottom nav mobile hadir di setiap halaman (tinggi --bottom-bar-h). Beberapa
 * halaman punya sticky action bar sendiri di atas nav; elemen mengambang harus
 * naik lagi agar tidak menumpuk. Tinggi action bar bervariasi per halaman, jadi
 * dipakai nilai aman (72px) yang menutupi semua varian.
 *
 * Catatan: toast/FAB dirender di app.vue, DI LUAR div root halaman, sehingga
 * tidak mewarisi variabel CSS per-halaman — dihitung dari route di sini.
 */
import { computed } from 'vue';
import { useRoute } from '#imports';

/** Halaman yang punya sticky action bar sendiri di atas bottom nav. */
const ACTION_BAR_ROUTES = ['/produk/', '/keranjang', '/checkout'];
const ACTION_BAR_FALLBACK_PX = 72;

export function useBottomBarOffset() {
  const route = useRoute();

  const hasActionBar = computed(() =>
    ACTION_BAR_ROUTES.some((p) => route.path.startsWith(p)),
  );

  /** Nilai CSS `bottom` utk mobile; null = serahkan ke kelas lg: desktop. */
  const mobileBottom = computed(() =>
    `calc(var(--bottom-bar-h) + ${hasActionBar.value ? `${ACTION_BAR_FALLBACK_PX}px + ` : ''}16px)`,
  );

  return { hasActionBar, mobileBottom };
}
