<script setup lang="ts">
import { SOCIAL_LINKS, formatWaNumber } from '~/config/site';

const config = useRuntimeConfig();
useHead({
  title: 'Kontak — Cap Bunga Matahari',
  meta: [{ name: 'description', content: 'Hubungi Cap Bunga Matahari via WhatsApp atau media sosial untuk bantuan belanja, pesanan, dan retur.' }],
});
const wa = computed(() => `https://wa.me/${config.public.waNumber}?text=${encodeURIComponent('Halo Cap Bunga Matahari, saya butuh bantuan.')}`);
</script>

<template>
  <div class="pb-24">
    <AppHeader back title="Kontak" />
    <div class="space-y-3 p-4">
      <p class="text-[14px] leading-relaxed text-muted">Butuh bantuan seputar produk, pesanan, atau retur? Kami siap membantu lewat WhatsApp pada jam operasional.</p>
      <a :href="wa" target="_blank" rel="noopener" class="tap flex items-center justify-center gap-2 rounded-full bg-[#25D366] py-3.5 text-[15px] font-700 text-white" @click="track('click_whatsapp', { location: 'kontak' })">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12.05 21.785h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884" /></svg>
        Chat WhatsApp {{ formatWaNumber(config.public.waNumber) }}
      </a>

      <div class="rounded-md bg-surface p-4 shadow-card">
        <h2 class="heading-font mb-3 text-[14px] font-700 text-ink">Media Sosial</h2>
        <p class="mb-3 text-[13px] text-muted">Ikuti akun resmi Cap Bunga Matahari untuk tips masak dan promo.</p>
        <ul class="space-y-2">
          <li v-for="s in SOCIAL_LINKS" :key="s.label">
            <a
              :href="s.href"
              target="_blank"
              rel="noopener"
              class="tap flex items-center gap-3 rounded-md px-2 py-2.5 text-[14px] font-600 text-ink hover:bg-bg focus-visible:ring-2 focus-visible:ring-brand-teal focus-visible:outline-none"
            >
              <span class="flex h-9 w-9 items-center justify-center rounded-full bg-pastel-mint/50">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="#6B4226" aria-hidden="true"><path :d="s.path" /></svg>
              </span>
              {{ s.label }}
              <svg class="ml-auto" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#6B7B7C" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 18l6-6-6-6" /></svg>
            </a>
          </li>
        </ul>
      </div>

      <div class="rounded-md bg-surface p-4 shadow-card">
        <h2 class="heading-font mb-2 text-[14px] font-700 text-ink">Jam Operasional</h2>
        <p class="text-[13px] text-muted">Senin - Sabtu, 09.00 - 17.00 WIB</p>
        <p class="mt-2 text-[13px] text-muted">Pesanan dapat dilakukan kapan saja. Pertanyaan dibalas pada jam operasional.</p>
      </div>
      <NuxtLink to="/faq" class="tap flex items-center justify-between rounded-md bg-surface p-4 shadow-card">
        <span class="text-[14px] font-600 text-ink">Pertanyaan Umum (FAQ)</span>
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#6B7B7C" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 18l6-6-6-6" /></svg>
      </NuxtLink>
    </div>
  </div>
</template>
