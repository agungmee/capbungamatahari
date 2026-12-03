<script setup lang="ts">
import { reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';

import AppIcon from '@/components/ui/AppIcon.vue';
import FormField from '@/components/ui/FormField.vue';
import { ApiError } from '@/api/client';
import { useAuthStore } from '@/stores/auth';
import { homePathFor } from '@/utils/rbac';

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();

const form = reactive({ email: '', password: '' });
const loading = ref(false);
const errorMessage = ref('');
const fieldErrors = ref<Record<string, string>>({});

async function submit() {
  errorMessage.value = '';
  fieldErrors.value = {};
  const errors: Record<string, string> = {};
  if (!form.email.trim()) errors.email = 'Email wajib diisi.';
  if (!form.password) errors.password = 'Sandi wajib diisi.';
  if (Object.keys(errors).length > 0) {
    fieldErrors.value = errors;
    return;
  }

  loading.value = true;
  try {
    await auth.login(form.email.trim(), form.password);
    const redirect = typeof route.query.redirect === 'string' ? route.query.redirect : '';
    await router.replace(redirect && redirect !== '/login' ? redirect : homePathFor(auth.user?.role));
  } catch (error) {
    if (error instanceof ApiError) {
      errorMessage.value = error.message;
      fieldErrors.value = error.fieldErrors;
    } else {
      errorMessage.value = 'Terjadi kesalahan tak terduga. Coba lagi.';
    }
  } finally {
    loading.value = false;
  }
}
</script>

<template>
  <div class="flex min-h-screen items-center justify-center bg-paper px-4 py-10">
    <div class="w-full max-w-md">
      <div class="card overflow-hidden">
        <div class="h-1.5 bg-brand-yellow"></div>
        <div class="px-6 pt-6 pb-7 sm:px-8">
          <div class="flex items-center gap-3">
            <span
              class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-brand-yellow text-lg font-bold text-ink"
            >
              CBM
            </span>
            <div>
              <p class="text-lg leading-tight font-semibold text-teal-dark">Cap Bunga Matahari</p>
              <p class="text-xs leading-tight text-muted">Panel Admin · Bumbu &amp; Rempah Nusantara</p>
            </div>
          </div>

          <h1 class="mt-6 text-base font-semibold text-ink">Masuk ke akun admin</h1>

          <div
            v-if="errorMessage"
            class="mt-4 flex items-start gap-2 rounded-lg border border-bad/30 bg-bad/10 px-3 py-2.5 text-sm text-[#b03a30]"
            role="alert"
          >
            <AppIcon name="alert" :size="16" class="mt-0.5" />
            <span>{{ errorMessage }}</span>
          </div>

          <form class="mt-5 space-y-4" novalidate @submit.prevent="submit">
            <FormField label="Email" required :error="fieldErrors.email">
              <input
                v-model="form.email"
                type="email"
                name="email"
                autocomplete="username"
                placeholder="admin@cbm.example"
                class="input"
                :class="{ 'input-err': fieldErrors.email }"
              />
            </FormField>

            <FormField label="Sandi" required :error="fieldErrors.password">
              <input
                v-model="form.password"
                type="password"
                name="password"
                autocomplete="current-password"
                placeholder="••••••••"
                class="input"
                :class="{ 'input-err': fieldErrors.password }"
              />
            </FormField>

            <button type="submit" class="btn btn-primary w-full" :disabled="loading">
              <AppIcon v-if="loading" name="refresh" :size="16" class="animate-spin" />
              {{ loading ? 'Memeriksa…' : 'Masuk' }}
            </button>
          </form>
        </div>
      </div>
      <p class="mt-4 text-center text-xs text-muted">capbungamatahari.com — akses terbatas staf toko</p>
    </div>
  </div>
</template>
