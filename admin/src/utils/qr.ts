import QRCode from 'qrcode';

/** Alamat storefront (admin dilayani di domain yang sama: /admin). */
export function storefrontUrl(path = '/', params: Record<string, string> = {}): string {
  const url = new URL(path, window.location.origin);
  for (const [key, value] of Object.entries(params)) url.searchParams.set(key, value);
  return url.toString();
}

/** Domain tanpa protokol untuk dicetak (mis. capbungamatahari.com). */
export function storefrontHost(): string {
  return window.location.host;
}

/** QR code sebagai markup SVG hitam-putih (tajam untuk printer thermal). */
export function qrSvg(text: string): Promise<string> {
  return QRCode.toString(text, {
    type: 'svg',
    margin: 0,
    errorCorrectionLevel: 'M',
    color: { dark: '#000000', light: '#ffffff' },
  });
}
