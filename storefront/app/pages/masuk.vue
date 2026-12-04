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
const showPw = ref(false);

function switchMode(m: 'login' | 'register'): void {
  mode.value = m;
  pwError.value = '';
}

// Sudah masuk -> langsung ke halaman akun.
onMounted(() => {
  if (auth.isAuthenticated) navigateTo('/akun', { replace: true });
});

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
  <div class="pb-24 lg:pb-16">
    <AppHeader back title="Masuk / Daftar" :search="false" />

    <div class="px-3 pt-5 lg:pt-12">
      <div class="mx-auto w-full max-w-[440px] rounded-2xl bg-surface p-5 shadow-card lg:p-8">
        <div class="text-center">
          <BrandLogo :size="64" class="mx-auto" />
          <h1 class="heading-font mt-3 text-[20px] font-700 text-ink">
            {{ mode === 'register' ? 'Buat akun baru' : 'Selamat datang kembali' }}
          </h1>
          <p class="mt-1 text-[13px] text-muted">
            {{ mode === 'register'
              ? 'Daftar sekali, belanja bumbu dapur jadi lebih cepat.'
              : 'Masuk untuk melacak pesanan, menyimpan alamat, dan wishlist.' }}
          </p>
        </div>

        <!-- Pilihan Masuk / Daftar -->
        <div class="mt-5 grid grid-cols-2 rounded-full bg-bg p-1" role="tablist">
          <button
            type="button"
            role="tab"
            :aria-selected="mode === 'login'"
            class="tap rounded-full py-2 text-[14px] font-600 transition-colors"
            :class="mode === 'login' ? 'bg-brand-teal text-white shadow-card' : 'text-muted'"
            @click="switchMode('login')"
          >Masuk</button>
          <button
            type="button"
            role="tab"
            :aria-selected="mode === 'register'"
            class="tap rounded-full py-2 text-[14px] font-600 transition-colors"
            :class="mode === 'register' ? 'bg-brand-teal text-white shadow-card' : 'text-muted'"
            @click="switchMode('register')"
          >Daftar</button>
        </div>

        <form class="mt-5 space-y-3.5" @submit.prevent="submitPassword">
          <template v-if="mode === 'register'">
            <div>
              <label for="reg-username" class="mb-1 block text-[13px] font-600 text-ink">Username</label>
              <input id="reg-username" v-model="username" type="text" autocapitalize="none" autocomplete="username" placeholder="mis. bundarina" class="w-full rounded-xl border border-line bg-white px-3.5 py-3 text-[16px] focus:border-brand-teal focus:outline-none" />
            </div>
            <div>
              <label for="reg-name" class="mb-1 block text-[13px] font-600 text-ink">Nama Lengkap</label>
              <input id="reg-name" v-model="name" type="text" autocomplete="name" placeholder="Nama lengkap" class="w-full rounded-xl border border-line bg-white px-3.5 py-3 text-[16px] focus:border-brand-teal focus:outline-none" />
            </div>
            <div>
              <label for="reg-phone" class="mb-1 block text-[13px] font-600 text-ink">Nomor WhatsApp</label>
              <input id="reg-phone" v-model="regPhone" type="tel" inputmode="tel" autocomplete="tel" placeholder="08xxxxxxxxxx" class="w-full rounded-xl border border-line bg-white px-3.5 py-3 text-[16px] focus:border-brand-teal focus:outline-none" />
            </div>
            <div>
              <label for="reg-email" class="mb-1 block text-[13px] font-600 text-ink">Email</label>
              <input id="reg-email" v-model="regEmail" type="email" autocomplete="email" placeholder="email@domain.com" class="w-full rounded-xl border border-line bg-white px-3.5 py-3 text-[16px] focus:border-brand-teal focus:outline-none" />
            </div>
          </template>
          <div v-else>
            <label for="login-id" class="mb-1 block text-[13px] font-600 text-ink">Username atau email</label>
            <input id="login-id" v-model="identifier" type="text" autocapitalize="none" autocomplete="username" placeholder="username atau email@domain.com" class="w-full rounded-xl border border-line bg-white px-3.5 py-3 text-[16px] focus:border-brand-teal focus:outline-none" />
          </div>
          <div>
            <label for="pw" class="mb-1 block text-[13px] font-600 text-ink">Kata Sandi</label>
            <div class="relative">
              <input
                id="pw"
                v-model="password"
                :type="showPw ? 'text' : 'password'"
                :autocomplete="mode === 'register' ? 'new-password' : 'current-password'"
                placeholder="••••••••"
                class="w-full rounded-xl border border-line bg-white py-3 pl-3.5 pr-12 text-[16px] focus:border-brand-teal focus:outline-none"
              />
              <button
                type="button"
                class="tap absolute inset-y-0 right-1 flex w-10 items-center justify-center text-muted"
                :aria-label="showPw ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'"
                @click="showPw = !showPw"
              >
                <svg v-if="!showPw" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z" /><circle cx="12" cy="12" r="3" /></svg>
                <svg v-else width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19" /><path d="M1 1l22 22" /></svg>
              </button>
            </div>
          </div>
          <p v-if="pwError" class="rounded-lg bg-danger/10 px-3 py-2 text-[13px] text-danger" role="alert">{{ pwError }}</p>
          <button type="submit" class="tap w-full rounded-full bg-brand-teal py-3.5 text-[15px] font-700 text-white disabled:opacity-60" :disabled="pwLoading">
            {{ pwLoading ? 'Memproses…' : mode === 'register' ? 'Daftar &amp; Masuk' : 'Masuk' }}
          </button>
        </form>

        <p class="mt-4 text-center text-[13px] text-muted">
          {{ mode === 'login' ? 'Belum punya akun?' : 'Sudah punya akun?' }}
          <button type="button" class="font-600 text-brand-teal" @click="switchMode(mode === 'login' ? 'register' : 'login')">
            {{ mode === 'login' ? 'Daftar sekarang' : 'Masuk' }}
          </button>
        </p>
      </div>

      <!-- Belanja tanpa akun tetap bisa -->
      <p class="mx-auto mt-4 max-w-[440px] text-center text-[12px] text-muted">
        Tidak wajib punya akun — Anda tetap bisa
        <NuxtLink to="/" class="font-600 text-brand-teal">belanja sebagai tamu</NuxtLink>.
      </p>
    </div>
  </div>
</template>
