/**
 * Tombol "kembali" yang aman: hanya mundur bila halaman sebelumnya ada di
 * dalam toko ini (Vue Router mencatatnya di history.state.back). Bila
 * pelanggan masuk langsung dari luar — link WhatsApp/Instagram, Google, tab
 * baru — `history.back()` akan keluar dari situs atau tidak berbuat apa-apa
 * di browser in-app, jadi arahkan ke `fallback` (default beranda).
 */
export function useGoBack(fallback = '/') {
  const router = useRouter();

  return function goBack(): void {
    const state = window.history.state as { back?: string | null } | null;
    if (state?.back) router.back();
    else router.replace(fallback);
  };
}
