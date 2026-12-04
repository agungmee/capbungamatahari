<script setup lang="ts">
/**
 * Tombol salin. navigator.clipboard butuh konteks aman & izin; browser dalam
 * aplikasi (WhatsApp/Instagram) kadang menolaknya — fallback textarea +
 * execCommand('copy') agar nilai tetap tersalin.
 */
const props = withDefaults(defineProps<{ value: string; label?: string }>(), { label: 'Salin' });
const copied = ref(false);

function fallbackCopy(text: string): boolean {
  const ta = document.createElement('textarea');
  ta.value = text;
  ta.setAttribute('readonly', '');
  ta.style.position = 'fixed';
  ta.style.opacity = '0';
  document.body.appendChild(ta);
  ta.select();
  ta.setSelectionRange(0, text.length);
  let ok = false;
  try { ok = document.execCommand('copy'); } catch { ok = false; }
  document.body.removeChild(ta);
  return ok;
}

async function copy() {
  let ok = false;
  try {
    await navigator.clipboard.writeText(props.value);
    ok = true;
  } catch {
    ok = fallbackCopy(props.value);
  }
  if (ok) {
    copied.value = true;
    setTimeout(() => { copied.value = false; }, 1600);
  } else {
    useToastStore().error('Gagal menyalin — tekan lama teksnya untuk menyalin manual.');
  }
}
</script>

<template>
  <button
    type="button"
    class="tap inline-flex shrink-0 items-center gap-1.5 rounded-full px-3 py-1.5 text-[12px] font-700 transition-colors focus-visible:ring-2 focus-visible:ring-brand-teal focus-visible:outline-none"
    :class="copied ? 'bg-brand-teal text-white' : 'bg-pastel-mint text-brand-teal-dark hover:bg-brand-teal hover:text-white'"
    :aria-label="`${label}: ${value}`"
    @click="copy"
  >
    <svg v-if="!copied" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="12" height="12" rx="2" /><path d="M5 15V5a2 2 0 0 1 2-2h10" /></svg>
    <svg v-else width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5" /></svg>
    {{ copied ? 'Tersalin' : label }}
  </button>
</template>
