export default defineEventHandler(async (event) => {
  const config = useRuntimeConfig(event);
  const site = config.public.siteUrl as string;
  const base = config.public.apiBase as string;

  const staticPaths = [
    '/', '/kategori', '/tentang', '/panduan-simpan', '/kebijakan-retur', '/faq', '/kontak',
  ];

  const urls: string[] = [...staticPaths];

  // Kategori: telusuri pohon (root + anak) agar semua halaman kategori terindeks.
  const categoryPaths: string[] = [];
  const productSlugs = new Set<string>();

  try {
    type CatNode = { slug: string; children?: CatNode[] };
    const cats = await $fetch<{ data: CatNode[] }>(`${base}/categories`);

    const walk = (nodes: CatNode[]) => {
      for (const n of nodes ?? []) {
        categoryPaths.push(`/kategori/${n.slug}`);
        if (n.children?.length) walk(n.children);
      }
    };
    walk(cats.data ?? []);
    urls.push(...categoryPaths);

    // Produk: union listing tiap kategori root. /search?q='' mengembalikan 0,
    // jadi listing kategori dipakai sebagai sumber lengkap (28 produk aktif).
    const roots = (cats.data ?? []).map((c) => c.slug);
    const lists = await Promise.all(
      roots.map((slug) =>
        $fetch<{ data: { slug: string }[] }>(`${base}/categories/${slug}/products`, {
          query: { per_page: 100 },
        }).catch(() => null),
      ),
    );
    for (const list of lists) {
      for (const p of list?.data ?? []) productSlugs.add(p.slug);
    }
    urls.push(...[...productSlugs].map((s) => `/produk/${s}`));
  } catch { /* backend mungkin belum tersedia */ }

  const today = new Date().toISOString().slice(0, 10);
  const body = [
    '<?xml version="1.0" encoding="UTF-8"?>',
    '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">',
    ...urls.map((u) => `  <url><loc>${site}${u}</loc><lastmod>${today}</lastmod></url>`),
    '</urlset>',
  ].join('\n');

  setHeader(event, 'Content-Type', 'application/xml; charset=utf-8');
  return body;
});
