import type { ApiEnvelope } from '@cbm/shared';

type HttpMethod = 'GET' | 'POST' | 'PATCH' | 'PUT' | 'DELETE';

export class ApiError extends Error {
  status: number;
  errors: Record<string, string[]>;
  constructor(status: number, message: string, errors: Record<string, string[]> = {}) {
    super(message);
    this.status = status;
    this.errors = errors;
  }
}

interface ApiOptions {
  method?: HttpMethod;
  /** Objek → JSON; FormData → multipart (unggah berkas). */
  body?: unknown;
  query?: Record<string, string | number | undefined | null>;
  auth?: boolean;
  cartToken?: boolean;
}

/** Base URL dari runtimeConfig.public.apiBase (env NUXT_PUBLIC_API_BASE). */
export function useApiBase() {
  const config = useRuntimeConfig();
  return config.public.apiBase as string;
}

function buildQuery(query?: ApiOptions['query']) {
  if (!query) return '';
  const params = new URLSearchParams();
  for (const [k, v] of Object.entries(query)) {
    if (v === undefined || v === null || v === '') continue;
    params.set(k, String(v));
  }
  const s = params.toString();
  return s ? `?${s}` : '';
}

/** GET/POST tiped ke envelope { data, meta, errors } (contract.md). */
export async function apiFetch<T>(path: string, opts: ApiOptions = {}): Promise<{ data: T; meta: Record<string, unknown> }> {
  const base = useApiBase();
  const headers: Record<string, string> = { Accept: 'application/json' };

  // Auth token (Bearer) dari localStorage
  const token = import.meta.client ? localStorage.getItem('cbm_token') : null;
  if (opts.auth !== false && token) headers.Authorization = `Bearer ${token}`;

  // Cart token tamu
  const cartToken = import.meta.client ? localStorage.getItem('cbm_cart_token') : null;
  if (opts.cartToken !== false && cartToken) headers['X-Cart-Token'] = cartToken;

  let body: string | FormData | undefined;
  if (opts.body instanceof FormData) {
    // Browser mengisi Content-Type multipart beserta boundary sendiri.
    body = opts.body;
  } else if (opts.body !== undefined) {
    headers['Content-Type'] = 'application/json';
    body = JSON.stringify(opts.body);
  }

  const url = `${base}${path}${buildQuery(opts.query)}`;
  try {
    const res = await $fetch.raw<ApiEnvelope<T>>(url, {
      method: opts.method || 'GET',
      headers,
      body,
    });
    const envelope = (res._data ?? {}) as ApiEnvelope<T>;
    return { data: envelope.data as T, meta: (envelope.meta as Record<string, unknown>) ?? {} };
  } catch (err: unknown) {
    throw toApiError(err);
  }
}

/** Konversi error $fetch ke ApiError dgn field errors (untuk 422). */
function toApiError(err: unknown): ApiError {
  if (err && typeof err === 'object') {
    const e = err as { status?: number; statusCode?: number; data?: ApiEnvelope<unknown> };
    const status = e.status ?? e.statusCode ?? 500;
    const env = e.data;
    const message =
      (env?.errors?.message as string | undefined) ||
      (Array.isArray(env?.errors?.message) ? (env?.errors?.message as string[])[0] : undefined) ||
      (typeof env?.errors === 'object' && env.errors !== null
        ? Object.values(env.errors as Record<string, string[]>).flat()[0]
        : undefined) ||
      (err instanceof Error ? err.message : 'Terjadi kesalahan');
    const fieldErrors: Record<string, string[]> = {};
    if (env?.errors) {
      for (const [k, v] of Object.entries(env.errors)) {
        if (k !== 'message' && Array.isArray(v)) fieldErrors[k] = v;
      }
    }
    return new ApiError(status, message, fieldErrors);
  }
  return new ApiError(500, err instanceof Error ? err.message : 'Terjadi kesalahan');
}
