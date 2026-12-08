/**
 * Cetak hanya salinan `el` pada kertas berukuran `pageSize` (CSS @page size,
 * mis. "100mm 150mm" atau "A4"). Elemen lain di halaman disembunyikan
 * selama dialog cetak, lalu dibersihkan.
 */
export function printElement(el: HTMLElement, pageSize: string): void {
  const root = document.createElement('div');
  root.id = 'cbm-print-root';
  root.appendChild(el.cloneNode(true));

  const style = document.createElement('style');
  style.textContent = `
    #cbm-print-root { display: none; }
    @media print {
      @page { size: ${pageSize}; margin: 0; }
      html, body.cbm-printing { margin: 0 !important; padding: 0 !important; background: #fff !important; }
      body.cbm-printing > *:not(#cbm-print-root) { display: none !important; }
      body.cbm-printing #cbm-print-root { display: block; }
      #cbm-print-root * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    }`;

  document.head.appendChild(style);
  document.body.appendChild(root);
  document.body.classList.add('cbm-printing');

  let done = false;
  const cleanup = () => {
    if (done) return;
    done = true;
    document.body.classList.remove('cbm-printing');
    root.remove();
    style.remove();
    window.removeEventListener('afterprint', cleanup);
  };
  window.addEventListener('afterprint', cleanup);
  window.print();
  // Sebagian browser tidak memicu afterprint — bersihkan setelah dialog.
  setTimeout(cleanup, 1000);
}
