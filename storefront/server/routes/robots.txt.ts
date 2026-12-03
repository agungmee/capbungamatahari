export default defineEventHandler((event) => {
  const config = useRuntimeConfig(event);
  const site = config.public.siteUrl as string;
  setHeader(event, 'Content-Type', 'text/plain; charset=utf-8');
  return [
    'User-agent: *',
    'Allow: /',
    'Disallow: /checkout',
    'Disallow: /keranjang',
    'Disallow: /pembayaran',
    'Disallow: /pesanan',
    'Disallow: /akun',
    'Disallow: /masuk',
    `Sitemap: ${site}/sitemap.xml`,
  ].join('\n');
});
