/* =====================================================
   SinggahSini POS – ekspor.js  (TAMBAHAN BARU)
   Menambahkan tombol "Excel" dan "PDF" pada halaman:
   Laporan penjualan, Riwayat transaksi, dan Produk.
   TIDAK mengubah app.js / style.css. Hanya dipanggil
   lewat satu baris <script> di index.html.
   Memakai variabel milik app.js: rPeriod, rDate, hDate, toast().
   ===================================================== */
(function () {
  const KELAS = 'ekspor-bar';
  const info = m => (typeof toast === 'function' ? toast(m) : alert(m));
  const nilai = id => { const e = document.getElementById(id); return e ? e.value.trim() : ''; };

  /* parameter yang dikirim ke api/ekspor.php, dibaca saat tombol diklik
     supaya file selalu sesuai filter yang sedang tampil di layar */
  const PARAM = {
    laporan: () => ({ periode: typeof rPeriod !== 'undefined' ? rPeriod : 'harian', tanggal: typeof rDate !== 'undefined' ? rDate : '' }),
    riwayat: () => { const q = nilai('rwQ'); return q ? { q } : { tanggal: nilai('rwDate') || (typeof hDate !== 'undefined' ? hDate : '') }; },
    produk:  () => ({ q: nilai('productAdminSearch'), kategori: nilai('productFilterCategory') })
  };
  const HALAMAN = [['view-laporan', 'laporan'], ['view-riwayat', 'riwayat'], ['view-produk', 'produk']];

  async function unduh(jenis, format, tombol) {
    const p = Object.assign({ jenis, format }, PARAM[jenis]());
    Object.keys(p).forEach(k => { if (p[k] === '' || p[k] == null) delete p[k]; });
    const asli = tombol.innerHTML;
    tombol.disabled = true;
    tombol.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Menyiapkan...';
    try {
      let r;
      try { r = await fetch('api/ekspor.php?' + new URLSearchParams(p)); }
      catch (e) { throw new Error('Server tidak dapat dihubungi. Pastikan Apache & MySQL XAMPP menyala.'); }
      if ((r.headers.get('Content-Type') || '').includes('application/json')) {
        const d = await r.json(); throw new Error(d.pesan || 'Ekspor gagal.');
      }
      if (!r.ok) throw new Error('Ekspor gagal.');
      const blob = await r.blob();
      const m = /filename="([^"]+)"/.exec(r.headers.get('Content-Disposition') || '');
      const a = document.createElement('a');
      a.href = URL.createObjectURL(blob);
      a.download = m ? m[1] : 'ekspor.' + format;
      document.body.appendChild(a); a.click(); a.remove();
      setTimeout(() => URL.revokeObjectURL(a.href), 5000);
      info('File ' + (format === 'pdf' ? 'PDF' : 'Excel') + ' berhasil dibuat.');
    } catch (e) { info(e.message); }
    tombol.disabled = false; tombol.innerHTML = asli;
  }

  function pasang(idSection, jenis) {
    const sec = document.getElementById(idSection);
    if (!sec || sec.querySelector(':scope > .' + KELAS)) return;
    const kepala = sec.querySelector('.page-heading-area');
    if (!kepala) return;
    const bar = document.createElement('div');
    bar.className = KELAS + ' d-flex justify-content-end align-items-center gap-2 mb-3';
    bar.innerHTML = '<small class="text-muted me-1">Ekspor data:</small>' +
      '<button type="button" class="btn btn-outline-success btn-sm" data-format="xlsx"><i class="fa-solid fa-file-excel me-1"></i> Excel</button>' +
      '<button type="button" class="btn btn-outline-danger btn-sm" data-format="pdf"><i class="fa-solid fa-file-pdf me-1"></i> PDF</button>';
    bar.addEventListener('click', e => {
      const t = e.target.closest('button[data-format]');
      if (t) unduh(jenis, t.dataset.format, t);
    });
    kepala.insertAdjacentElement('afterend', bar);
  }

  function pasangSemua() { HALAMAN.forEach(([id, jenis]) => pasang(id, jenis)); }

  /* app.js menulis ulang isi halaman Laporan & Riwayat setiap kali dibuka,
     jadi tombol dipasang ulang otomatis begitu isinya berubah */
  function mulai() {
    pasangSemua();
    const ob = new MutationObserver(pasangSemua);
    HALAMAN.forEach(([id]) => { const s = document.getElementById(id); if (s) ob.observe(s, { childList: true }); });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', mulai); else mulai();
})();
