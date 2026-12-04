/**
 * Wrapper fetch untuk API admin (contract: docs/api/contract.md).
 * - Envelope { data, meta?, errors? }
 * - Bearer token dari localStorage
 * - 401 -> handler khusus (redirect /login), kecuali saat POST /admin/login
 */

import type { Meta } from '@cbm/shared';

const API_BASE = (import.meta.env.VITE_API_BASE ?? 'http://localhost:8000/api/v1').replace(/\/+$/, '');
const TOKEN_KEY = 'cbm_admin_token';

let token: string | null = localStorage.getItem(TOKEN_KEY);
let unauthorizedHandler: (() => void) | null = null;

/** Simpan/buang Bearer token (dipakai auth store). */
export function apiSetToken(value: string | null): void {
  token = value;
  if (value) localStorage.setItem(TOKEN_KEY, value);
  else localStorage.removeItem(TOKEN_KEY);
}

/** Dipanggil bootstrap aplikasi: bersihkan sesi + redirect saat 401. */
export function apiSetUnauthorizedHandler(handler: () => void): void {
  unauthorizedHandler = handler;
}

export class ApiError extends Error {
  readonly status: number;
  readonly errors: Record<string, string[]>;

  constructor(status: number, message: string, errors: Record<string, string[]> = {}) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.errors = errors;
  }

  /** Pesan error per field untuk validasi inline (HTTP 422). */
  get fieldErrors(): Record<string, string> {
    const out: Record<string, string> = {};
    for (const [key, list] of Object.entries(this.errors)) {
      if (Array.isArray(list) && list.length > 0) out[key] = list[0];
    }
    return out;
  }
}

export interface ApiResponse<T> {
  data: T;
  meta?: Meta;
}

type QueryValue = string | number | boolean | null | undefined;

function buildQuery(params?: Record<string, QueryValue>): string {
  if (!params) return '';
  const usp = new URLSearchParams();
  for (const [key, value] of Object.entries(params)) {
    if (value === undefined || value === null || value === '') continue;
    usp.set(key, String(value));
  }
  const qs = usp.toString();
  return qs ? `?${qs}` : '';
}

/** URL absolut untuk gambar (path backend bisa relatif: /storage/...). */
export function assetUrl(path: string | null | undefined): string {
  if (!path) return '';
  if (/^https?:\/\//i.test(path)) return path;
  const origin = API_BASE.replace(/\/api\/v1$/, '');
  if (path.startsWith('/')) return `${origin}${path}`;
  return `${API_BASE}/${path}`;
}

async function request<T>(
  method: string,
  path: string,
  options: { body?: unknown; params?: Record<string, QueryValue>; formData?: FormData } = {},
): Promise<ApiResponse<T>> {
  const headers: Record<string, string> = { Accept: 'application/json' };
  let body: BodyInit | undefined;

  if (options.formData) {
    body = options.formData; // biarkan browser set multipart boundary
  } else if (options.body !== undefined) {
    headers['Content-Type'] = 'application/json';
    body = JSON.stringify(options.body);
  }

  if (token) headers.Authorization = `Bearer ${token}`;

  const url = `${API_BASE}${path}${buildQuery(options.params)}`;
  let res: Response;
  try {
    res = await fetch(url, { method, headers, body });
  } catch {
    throw new ApiError(0, 'Tidak dapat terhubung ke server. Periksa koneksi atau backend.');
  }

  const isLogin = path === '/admin/login';

  if (res.status === 401 && !isLogin) {
    unauthorizedHandler?.();
    throw new ApiError(401, 'Sesi berakhir. Silakan masuk kembali.');
  }

  if (res.status === 204) return { data: null as T };

  let payload: unknown = null;
  const text = await res.text();
  if (text) {
    try {
      payload = JSON.parse(text) as unknown;
    } catch {
      if (!res.ok) throw new ApiError(res.status, `Respons tidak valid dari server (${res.status}).`);
    }
  }

  const envelope = (payload ?? {}) as {
    data?: T;
    meta?: Meta;
    errors?: Record<string, string[]> & { message?: string };
  };

  if (!res.ok) {
    const errors = envelope.errors ?? {};
    const message =
      (Array.isArray(errors.message) ? errors.message[0] : errors.message) ||
      Object.values(errors).find((v) => Array.isArray(v) && v.length > 0)?.[0] ||
      defaultErrorMessage(res.status);
    throw new ApiError(res.status, message, errors);
  }

  return { data: envelope.data as T, meta: envelope.meta };
}

function defaultErrorMessage(status: number): string {
  if (status === 403) return 'Anda tidak punya akses untuk tindakan ini.';
  if (status === 404) return 'Data tidak ditemukan.';
  if (status === 409) return 'Terjadi konflik data, muat ulang halaman.';
  if (status === 422) return 'Data belum lengkap, periksa isian formulir.';
  return `Permintaan gagal (HTTP ${status}).`;
}

export function apiGet<T>(path: string, params?: Record<string, QueryValue>): Promise<ApiResponse<T>> {
  return request<T>('GET', path, { params });
}

export function apiPost<T>(path: string, body?: unknown): Promise<ApiResponse<T>> {
  return request<T>('POST', path, { body });
}

export function apiPut<T>(path: string, body?: unknown): Promise<ApiResponse<T>> {
  return request<T>('PUT', path, { body });
}

export function apiPatch<T>(path: string, body?: unknown): Promise<ApiResponse<T>> {
  return request<T>('PATCH', path, { body });
}

export function apiDelete<T>(path: string): Promise<ApiResponse<T>> {
  return request<T>('DELETE', path);
}

/** Upload multipart (POST). */
export function apiUpload<T>(path: string, formData: FormData): Promise<ApiResponse<T>> {
  return request<T>('POST', path, { formData });
}

/**
 * Upload multipart dengan PUT (mis. update banner — contract tak punya endpoint
 * upload terpisah). Catatan: body multipart pada PUT hanya diparse PHP >= 8.4.
 */
export function apiPutUpload<T>(path: string, formData: FormData): Promise<ApiResponse<T>> {
  return request<T>('PUT', path, { formData });
}

/**
 * Ambil berkas privat (mis. bukti pembayaran) sebagai Blob ber-Bearer —
 * <img src> biasa tidak membawa header Authorization.
 */
export async function apiBlob(path: string): Promise<Blob> {
  const headers: Record<string, string> = {};
  if (token) headers.Authorization = `Bearer ${token}`;
  let res: Response;
  try {
    res = await fetch(`${API_BASE}${path}`, { headers });
  } catch {
    throw new ApiError(0, 'Tidak dapat terhubung ke server.');
  }
  if (res.status === 401) {
    unauthorizedHandler?.();
    throw new ApiError(401, 'Sesi berakhir. Silakan masuk kembali.');
  }
  if (!res.ok) throw new ApiError(res.status, defaultErrorMessage(res.status));
  return res.blob();
}

/**
 * Unduh file CSV lewat Authorization header (anchor biasa tidak membawa header).
 * Nama file diambil dari Content-Disposition bila ada.
 */
export async function apiDownload(path: string, params?: Record<string, QueryValue>): Promise<void> {
  const headers: Record<string, string> = {};
  if (token) headers.Authorization = `Bearer ${token}`;
  const url = `${API_BASE}${path}${buildQuery(params)}`;

  let res: Response;
  try {
    res = await fetch(url, { headers });
  } catch {
    throw new ApiError(0, 'Tidak dapat terhubung ke server.');
  }
  if (res.status === 401) {
    unauthorizedHandler?.();
    throw new ApiError(401, 'Sesi berakhir. Silakan masuk kembali.');
  }
  if (!res.ok) throw new ApiError(res.status, `Gagal mengunduh file (${res.status}).`);

  const blob = await res.blob();
  const disposition = res.headers.get('Content-Disposition') ?? '';
  const match = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(disposition);
  const filename = match ? decodeURIComponent(match[1]) : 'download.csv';

  const objectUrl = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = objectUrl;
  a.download = filename;
  document.body.appendChild(a);
  a.click();
  a.remove();
  URL.revokeObjectURL(objectUrl);
}
