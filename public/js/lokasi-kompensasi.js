/* Saring kartu ruang tanpa memuat ulang halaman. Tanpa JavaScript,
   toolbar tetap tersembunyi dan semua ruang tampil. */
(() => {
    'use strict';

    const alat = document.querySelector('[data-lokasi-alat]');
    const grid = document.querySelector('[data-lokasi-grid]');
    if (!alat || !grid) return;

    const kartu = Array.from(grid.querySelectorAll('[data-lokasi-kartu]'));
    if (kartu.length === 0) return;

    const cari = alat.querySelector('[data-lokasi-cari]');
    const tombol = Array.from(alat.querySelectorAll('[data-lokasi-filter]'));
    const hasil = document.querySelector('[data-lokasi-hasil]');
    const kosong = document.querySelector('[data-lokasi-kosong]');
    const reset = document.querySelector('[data-lokasi-reset]');
    const total = kartu.length;
    const label = { semua: 'semua status', tersedia: 'tersedia', penuh: 'penuh', tutup: 'tutup' };
    let status = 'semua';

    alat.hidden = false;
    if (hasil) hasil.hidden = false;

    const normalisasi = (nilai) => (nilai || '')
        .toLocaleLowerCase('id-ID')
        .replace(/\s+/g, ' ')
        .trim();

    function terapkan() {
        const kata = normalisasi(cari?.value);
        let tampil = 0;

        kartu.forEach((item) => {
            const cocokStatus = status === 'semua' || item.dataset.status === status;
            const cocokCari = kata === '' || normalisasi(item.dataset.cari).includes(kata);
            const cocok = cocokStatus && cocokCari;
            item.hidden = !cocok;
            if (cocok) tampil++;
        });

        if (hasil) {
            const info = kata === ''
                ? `Menampilkan ${tampil} dari ${total} ruang`
                : `Menampilkan ${tampil} dari ${total} ruang untuk “${cari.value.trim()}”`;
            hasil.textContent = status === 'semua' ? info : `${info} · status ${label[status]}`;
        }

        if (kosong) kosong.hidden = tampil !== 0;
        grid.hidden = tampil === 0;
    }

    tombol.forEach((btn) => {
        btn.addEventListener('click', () => {
            status = btn.dataset.lokasiFilter || 'semua';
            tombol.forEach((lain) => {
                const aktif = lain === btn;
                lain.classList.toggle('is-aktif', aktif);
                lain.setAttribute('aria-pressed', aktif ? 'true' : 'false');
            });
            terapkan();
        });
    });

    cari?.addEventListener('input', terapkan);
    cari?.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && cari.value !== '') {
            cari.value = '';
            terapkan();
        }
    });

    reset?.addEventListener('click', () => {
        if (cari) cari.value = '';
        tombol.find((btn) => btn.dataset.lokasiFilter === 'semua')?.click();
        cari?.focus();
    });

    terapkan();
})();
