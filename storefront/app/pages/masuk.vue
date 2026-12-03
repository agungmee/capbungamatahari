<script setup lang="ts">
import { isValidPhone, normalizePhone } from '@cbm/shared';
import { useAuthStore } from '~/stores/auth';
import { useCartStore } from '~/stores/cart';

useHead({ title: 'Masuk — Cap Bunga Matahari', meta: [{ name: 'robots', content: 'noindex' }] });

const auth = useAuthStore();
const cart = useCartStore();

// Login: username (atau email) + kata sandi — satu-satunya pilihan masuk.
const identifier = ref('');
const password = ref('');
const pwError = ref('');
const pwLoading = ref(false);

// Register
const mode = ref<'login' | 'register'>('login');
const username = ref('');
const name = ref('');
const regPhone = ref('');
const regEmail = ref('');

async function submitPassword() {
  pwError.value = '';
  if (mode.value === 'register') {
    // Pendaftaran penuh: username, nama lengkap, no HP, email, sandi —
    // selesai didaftar langsung masuk (token kembali dari register).
    if (!username.value.trim() || !name.value.trim() || !regPhone.value || !regEmail.value || !password.value) {
      pwError.value = 'Isi semua kolom pendaftaran';
      return;
    }
    if (!isValidPhone(regPhone.value)) { pwError.value = 'Nomor HP tidak valid (08… atau +62…)'; return; }
    pwLoading.value = true;
    try {
      await auth.register({
        username: username.value.trim(),
        name: name.value.trim(),
        phone: normalizePhone(regPhone.value),
        email: regEmail.value.trim(),
        password: password.value,
      });
      await afterLogin();
    } catch (err) {
      pwError.value = err instanceof Error ? err.message : 'Gagal mendaftar';
    } finally { pwLoading.value = false; }
    return;
  }

  if (!identifier.value || !password.value) { pwError.value = 'Isi username dan kata sandi'; return; }
  pwLoading.value = true;
  try {
    await auth.login(identifier.value, password.value);
    await afterLogin();
  } catch (err) {
    pwError.value = err instanceof Error ? err.message : 'Gagal masuk';
  } finally { pwLoading.value = false; }
}

async function afterLogin() {
  await cart.merge(); // gabungkan cart tamu (PRD §9.2)
  await cart.fetch();
  useToastStore().success('Berhasil masuk');
  navigateTo('/akun');
}
</script>

<template>
  <div class="pb-24">
    <AppHeader back title="Masuk / Daftar" />

    <div class="p-3">
      <!-- Login: username + kata sandi (satu-satunya pilihan masuk) -->
      <form class="space-y-3" @submit.prevent="submitPassword">
        <p class="text-[13px] font-600 text-ink">{{ mode === 'register' ? 'Daftar akun baru' : 'Masuk' }}</p>
        <template v-if="mode === 'register'">
          <div>
            <label class="mb-1 block text-[13px] font-600 text-ink">Username</label>
            <input v-model="username" type="text" autocapitalize="none" placeholder="mis. bundarina" class="w-full rounded-md border border-line px-3 py-2.5 text-[16px]" />
          </div>
          <div>
            <label class="mb-1 block text-[13px] font-600 text-ink">Nama Lengkap</label>
            <input v-model="name" type="text" placeholder="Nama lengkap" class="w-full rounded-md border border-line px-3 py-2.5 text-[16px]" />
          </div>
          <div>
            <label class="mb-1 block text-[13px] font-600 text-ink">Nomor WhatsApp</label>
            <input v-model="regPhone" type="tel" inputmode="tel" placeholder="08xxxxxxxxxx" class="w-full rounded-md border border-line px-3 py-2.5 text-[16px]" />
          </div>
          <div>
            <label class="mb-1 block text-[13px] font-600 text-ink">Email</label>
            <input v-model="regEmail" type="email" placeholder="email@domain.com" class="w-full rounded-md border border-line px-3 py-2.5 text-[16px]" />
          </div>
        </template>
        <div v-else>
          <label class="mb-1 block text-[13px] font-600 text-ink">Username</label>
          <input v-model="identifier" type="text" autocapitalize="none" autocomplete="username" placeholder="username atau email@domain.com" class="w-full rounded-md border border-line px-3 py-2.5 text-[16px]" />
        </div>
        <div>
          <label class="mb-1 block text-[13px] font-600 text-ink">Kata Sandi</label>
          <input v-model="password" type="password" placeholder="••••••••" class="w-full rounded-md border border-line px-3 py-2.5 text-[16px]" />
        </div>
        <p v-if="pwError" class="text-[12px] text-danger">{{ pwError }}</p>
        <button type="submit" class="tap w-full rounded-full bg-brand-teal py-3 text-[15px] font-700 text-white" :disabled="pwLoading">{{ pwLoading ? 'Memproses…' : mode === 'register' ? 'Daftar &amp; Masuk' : 'Masuk' }}</button>
        <button type="button" class="w-full text-center text-[13px] text-brand-teal" @click="mode = mode === 'login' ? 'register' : 'login'; pwError = ''">
          {{ mode === 'login' ? 'Belum punya akun? Daftar' : 'Sudah punya akun? Masuk' }}
        </button>
      </form>
    </div>
  </div>
</template>
