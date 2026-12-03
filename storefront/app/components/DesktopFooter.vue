<script setup lang="ts">
/**
 * Footer desktop (lg ke atas): 4 kolom di atas latar teal gelap —
 * versi lebar dari AppFooter mobile.
 */
import { BUSINESS_EMAIL, FOOTER_HELP_LINKS, FOOTER_SHOP_LINKS, PAYMENT_METHODS_LABEL, SOCIAL_LINKS, formatWaNumber } from '~/config/site';

const config = useRuntimeConfig();
const year = new Date().getFullYear();
const wa = computed(
  () => `https://wa.me/${config.public.waNumber}?text=${encodeURIComponent('Halo Cap Bunga Matahari, saya butuh bantuan.')}`,
);
</script>

<template>
  <footer class="hidden bg-brand-teal-dark text-white lg:block">
    <div class="mx-auto max-w-7xl px-8 py-14">
      <div class="grid grid-cols-4 gap-10">
        <!-- Brand -->
        <div>
          <div class="flex items-center gap-2.5">
            <BrandLogo :size="44" mono decorative />
            <div>
              <p class="heading-font text-[17px] font-700 text-white">Cap Bunga Matahari</p>
              <p class="text-[11px] text-white/85">Bumbu &amp; Rempah Nusantara</p>
            </div>
          </div>
          <p class="mt-4 text-[13px] leading-relaxed text-white/70">
            Saus &amp; dressing, minyak, cuka, dan bumbu masak instant — bahan dapur untuk masak sehari-hari.
          </p>
          <div class="mt-5 flex gap-3">
            <a
              v-for="social in SOCIAL_LINKS"
              :key="social.label"
              :href="social.href"
              :aria-label="`Cap Bunga Matahari di ${social.label}`"
              target="_blank"
              rel="noopener"
              class="flex h-10 w-10 items-center justify-center rounded-full bg-white/10 transition-colors hover:bg-white/20 focus-visible:ring-2 focus-visible:ring-white focus-visible:outline-none"
            >
              <svg width="17" height="17" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path :d="social.path" /></svg>
            </a>
          </div>
        </div>

        <!-- Belanja -->
        <nav aria-label="Belanja">
          <h3 class="heading-font text-[15px] font-700 text-white">Belanja</h3>
          <ul class="mt-4 space-y-2.5">
            <li v-for="l in FOOTER_SHOP_LINKS" :key="l.to">
              <NuxtLink :to="l.to" class="text-[13px] text-white/70 transition-colors hover:text-white focus-visible:ring-2 focus-visible:ring-white focus-visible:outline-none rounded">{{ l.label }}</NuxtLink>
            </li>
          </ul>
        </nav>

        <!-- Bantuan -->
        <nav aria-label="Bantuan">
          <h3 class="heading-font text-[15px] font-700 text-white">Bantuan</h3>
          <ul class="mt-4 space-y-2.5">
            <li v-for="l in FOOTER_HELP_LINKS" :key="l.to">
              <NuxtLink :to="l.to" class="text-[13px] text-white/70 transition-colors hover:text-white focus-visible:ring-2 focus-visible:ring-white focus-visible:outline-none rounded">{{ l.label }}</NuxtLink>
            </li>
          </ul>
        </nav>

        <!-- Hubungi kami -->
        <div>
          <h3 class="heading-font text-[15px] font-700 text-white">Hubungi Kami</h3>
          <ul class="mt-4 space-y-3">
            <li>
              <a
                :href="wa"
                target="_blank"
                rel="noopener"
                class="flex items-center gap-2.5 text-[13px] text-white/70 transition-colors hover:text-white focus-visible:ring-2 focus-visible:ring-white focus-visible:outline-none rounded"
                @click="track('click_whatsapp', { location: 'footer_desktop' })"
              >
                <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M17.47 14.38c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.16-.17.2-.35.22-.64.08-.3-.15-1.25-.46-2.39-1.48-.88-.79-1.48-1.76-1.65-2.06-.17-.3-.02-.46.13-.6.13-.14.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.03-.52-.07-.15-.67-1.61-.92-2.2-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.79.37-.27.3-1.04 1.02-1.04 2.48 0 1.46 1.07 2.87 1.22 3.07.15.2 2.1 3.2 5.08 4.49.71.31 1.26.49 1.69.62.71.23 1.36.2 1.87.12.57-.09 1.76-.72 2-1.41.25-.7.25-1.29.18-1.41-.08-.13-.27-.2-.57-.35M12.05 21.8h-.01a9.87 9.87 0 0 1-5.03-1.38l-.36-.21-3.74.98 1-3.65-.24-.37a9.86 9.86 0 0 1-1.51-5.26c0-5.45 4.44-9.89 9.89-9.89 2.64 0 5.12 1.03 6.99 2.9a9.83 9.83 0 0 1 2.89 6.99c0 5.45-4.43 9.89-9.88 9.89" /></svg>
                Chat WhatsApp {{ formatWaNumber(config.public.waNumber) }}
              </a>
            </li>
            <li>
              <a
                :href="`mailto:${BUSINESS_EMAIL}`"
                class="flex items-center gap-2.5 text-[13px] text-white/70 transition-colors hover:text-white focus-visible:ring-2 focus-visible:ring-white focus-visible:outline-none rounded"
              >
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="4" width="20" height="16" rx="2" /><path d="m2 7 10 6 10-6" /></svg>
                {{ BUSINESS_EMAIL }}
              </a>
            </li>
            <li class="text-[13px] text-white/70">Senin–Sabtu, 09.00–17.00 WIB</li>
          </ul>
        </div>
      </div>

      <!-- Baris bawah -->
      <div class="mt-12 flex items-center justify-between border-t border-white/15 pt-6">
        <p class="text-[12px] text-white/85">© {{ year }} Cap Bunga Matahari. Semua hak dilindungi.</p>
        <p class="text-[12px] text-white/85">Pembayaran: {{ PAYMENT_METHODS_LABEL }}</p>
      </div>
    </div>
  </footer>
</template>
