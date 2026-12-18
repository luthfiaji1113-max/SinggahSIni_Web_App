/* =====================================================
   SinggahSini POS – ubah_transaksi.js  (TAMBAHAN BARU)
   Melengkapi CRUD transaksi penjualan dengan UPDATE:
   tombol "Ubah transaksi" pada Detail transaksi (menu
   Riwayat transaksi). Dipanggil lewat satu baris <script>
   di index.html. TIDAK mengubah app.js / style.css.

   Memakai milik app.js: db, api(), toast(), loadMaster(), rwLoad().
   Server: api/penjualan_ubah.php
   ===================================================== */
(function () {
  const fmt = n => 'Rp' + Math.round(n).toLocaleString('id-ID');
  const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const info = m => (typeof toast === 'function' ? toast(m) : alert(m));
  const stokSekarang = pid => { const p = db.prods.find(x => x.id === pid); return p ? p.stock : 0; };
  let st = null;                      // keadaan jendela yang sedang terbuka

  /* ---------- tombol di panel Detail transaksi ---------- */
  function pasangTombol() {
    const area = document.getElementById('rwDetail');
    if (!area || area.querySelector('.btn-ubah-trx')) return;
    const batal = area.querySelector('button[onclick^="cancelTx("]');
    if (!batal) return;
    const m = /cancelTx\((\d+)\)/.exec(batal.getAttribute('onclick'));
    if (!m) return;
    const b = document.createElement('button');
    b.type = 'button';
    b.className = 'btn btn-outline-dark btn-sm w-100 mt-2 btn-ubah-trx';
    b.innerHTML = '<i class="fa-solid fa-pen-to-square me-1"></i> Ubah transaksi';
    b.addEventListener('click', () => buka(+m[1]));
    batal.insertAdjacentElement('beforebegin', b);
  }

  /* ---------- jendela ubah ---------- */
  async function buka(id) {
    try { await loadMaster(); } catch (e) { info(e.message); return; }      // stok terbaru
    const t = db.tx.find(x => x.id === id);
    if (!t) return info('Transaksi tidak ditemukan.');
    st = {
      id, no: t.no, paid: t.paid, menyimpan: false,
      items: t.items.map(i => ({ pid: i.pid, name: i.name, price: i.price, qty: i.qty, lama: i.qty }))
    };
    gambar();
  }
  function tutup() {
    const m = document.getElementById('ubahTrxModal'); if (m) m.remove();
    document.removeEventListener('keydown', escTutup); st = null;
  }
  const escTutup = e => { if (e.key === 'Escape') tutup(); };
  const maks = it => stokSekarang(it.pid) + it.lama;      // stok sekarang + jumlah yang sudah ada di transaksi ini
  const totalNow = () => st.items.reduce((a, i) => a + i.qty * i.price, 0);

  function gambar() {
    let m = document.getElementById('ubahTrxModal');
    if (!m) {
      m = document.createElement('div'); m.id = 'ubahTrxModal';
      m.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:2000;display:flex;align-items:center;justify-content:center;padding:16px';
      document.body.appendChild(m); document.addEventListener('keydown', escTutup);
    }
    const sudah = new Set(st.items.map(i => i.pid));
    const pilihan = db.prods.filter(p => !sudah.has(p.id) && p.stock > 0)
      .map(p => `<option value="${p.id}">${esc(p.name)} - ${fmt(p.price)} (stok ${p.stock})</option>`).join('');
    m.innerHTML = `
    <div style="background:#fff;border-radius:14px;width:100%;max-width:620px;max-height:92vh;overflow:auto;padding:20px;box-shadow:0 10px 40px rgba(0,0,0,.25)">
      <div class="d-flex justify-content-between align-items-start mb-2">
        <div><h5 class="mb-0 fw-bold">Ubah transaksi</h5><small class="text-muted">${esc(st.no)} &bull; nomor, tanggal, dan kasir tidak berubah</small></div>
        <button type="button" class="btn btn-sm btn-light border" data-aksi="tutup" aria-label="Tutup">&times;</button>
      </div>
      <table class="table table-sm align-middle" style="font-size:12px">
        <thead><tr><th>Produk</th><th style="width:96px">Jumlah</th><th class="text-end">Subtotal</th><th style="width:36px"></th></tr></thead>
        <tbody>${st.items.map((it, i) => `
          <tr><td>${esc(it.name)}<br><small class="text-muted">${fmt(it.price)} &bull; maks ${maks(it)}</small></td>
          <td><input type="number" min="1" max="${maks(it)}" step="1" class="form-control form-control-sm" data-qty="${i}" value="${it.qty}"></td>
          <td class="text-end" data-sub="${i}">${fmt(it.qty * it.price)}</td>
          <td><button type="button" class="btn btn-sm btn-outline-danger py-0 px-2" data-hapus="${i}" title="Hapus item">&times;</button></td></tr>`).join('')}
        </tbody>
      </table>
      <div class="d-flex gap-2 mb-3">
        <select class="form-select form-select-sm" id="ubahTrxProduk"><option value="">+ Tambah produk ke transaksi...</option>${pilihan}</select>
        <button type="button" class="btn btn-sm btn-outline-dark text-nowrap" data-aksi="tambah">Tambah</button>
      </div>
      <div class="bg-light p-2 rounded small mb-3">
        <div class="d-flex justify-content-between mb-1"><span>Total penjualan</span><strong id="ubahTrxTotal"></strong></div>
        <div class="d-flex justify-content-between align-items-center mb-1"><span>Uang diterima (Rp)</span>
          <input type="number" min="0" class="form-control form-control-sm" id="ubahTrxUang" style="width:150px" value="${st.paid}"></div>
        <div class="d-flex justify-content-between"><span>Kembalian</span><strong id="ubahTrxKembali"></strong></div>
      </div>
      <small class="text-muted d-block mb-3">Stok produk disesuaikan otomatis. Jumlah maksimal = stok saat ini + jumlah pada transaksi ini. Item lama tetap memakai harga saat transaksi.</small>
      <div class="d-flex gap-2">
        <button type="button" class="btn btn-outline-secondary btn-sm w-50" data-aksi="tutup">Batal</button>
        <button type="button" class="btn btn-custom-dark btn-sm w-50" data-aksi="simpan" id="ubahTrxSimpan">Simpan perubahan</button>
      </div>
    </div>`;
    hitung();
  }

  function hitung() {
    st.items.forEach((it, i) => { const c = document.querySelector('[data-sub="' + i + '"]'); if (c) c.textContent = fmt(it.qty * it.price); });
    const t = totalNow(), paid = +document.getElementById('ubahTrxUang').value || 0;
    document.getElementById('ubahTrxTotal').textContent = fmt(t);
    document.getElementById('ubahTrxKembali').textContent = fmt(Math.max(0, paid - t));
  }

  async function simpan() {
    if (!st || st.menyimpan) return;
    if (!st.items.length) return info('Pilih minimal satu produk. Untuk menghapus seluruh transaksi, gunakan Batalkan transaksi.');
    for (const it of st.items) {
      if (!Number.isInteger(it.qty) || it.qty <= 0) return info('Jumlah (qty) harus lebih dari 0.');
      if (it.qty > maks(it)) return info('Stok ' + it.name + ' hanya ' + maks(it) + '.');
    }
    const paid = +document.getElementById('ubahTrxUang').value || 0;
    if (paid < totalNow()) return info('Uang diterima belum cukup.');
    st.menyimpan = true;
    const tombol = document.getElementById('ubahTrxSimpan'); tombol.disabled = true; tombol.textContent = 'Menyimpan...';
    const no = st.no;
    try {
      await api('penjualan_ubah.php', { id: st.id, uang_diterima: paid, items: st.items.map(i => ({ id: i.pid, qty: i.qty })) });
      tutup();
      await loadMaster(); await rwLoad();
      info('Transaksi ' + no + ' diperbarui, stok disesuaikan.');
    } catch (e) {
      info(e.message);
      if (st) { st.menyimpan = false; tombol.disabled = false; tombol.textContent = 'Simpan perubahan'; }
    }
  }

  /* ---------- peristiwa di dalam jendela (satu pendengar) ---------- */
  document.addEventListener('click', e => {
    if (!st || !e.target.closest('#ubahTrxModal')) return;
    const t = e.target.closest('button'); if (!t) return;
    if (t.dataset.aksi === 'tutup') return tutup();
    if (t.dataset.aksi === 'simpan') return simpan();
    if (t.dataset.hapus !== undefined) { st.items.splice(+t.dataset.hapus, 1); st.paid = +document.getElementById('ubahTrxUang').value || 0; return gambar(); }
    if (t.dataset.aksi === 'tambah') {
      const pid = +document.getElementById('ubahTrxProduk').value;
      if (!pid) return info('Pilih produk yang akan ditambahkan.');
      const p = db.prods.find(x => x.id === pid); if (!p) return;
      st.paid = +document.getElementById('ubahTrxUang').value || 0;
      st.items.push({ pid: p.id, name: p.name, price: p.price, qty: 1, lama: 0 });
      gambar();
    }
  });
  document.addEventListener('input', e => {
    if (!st || !e.target.closest('#ubahTrxModal')) return;
    if (e.target.dataset.qty !== undefined) st.items[+e.target.dataset.qty].qty = e.target.value === '' ? 0 : Number(e.target.value);
    if (e.target.id === 'ubahTrxUang' || e.target.dataset.qty !== undefined) hitung();
  });

  /* app.js menulis ulang panel Detail setiap kali transaksi dipilih,
     jadi tombol dipasang ulang otomatis begitu isinya berubah */
  function mulai() {
    pasangTombol();
    const v = document.getElementById('view-riwayat');
    if (v) new MutationObserver(pasangTombol).observe(v, { childList: true, subtree: true });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', mulai); else mulai();
})();
