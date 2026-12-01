/* =====================================================================
   saring.js - filter otomatis untuk formulir [data-form-saring]
   Begitu pilihan dropdown diganti, formulir langsung dikirim.
   Pencarian tetap dikirim dengan menekan Enter atau tombol Cari.
   ===================================================================== */

(function () {
    'use strict';

    document.querySelectorAll('[data-form-saring]').forEach(function (form) {
        form.querySelectorAll('select[data-otomatis]').forEach(function (pilihan) {
            pilihan.addEventListener('change', function () {
                // form.submit() memuat ulang halaman tanpa parameter page, jadi kembali ke halaman 1
                form.submit();
            });
        });
    });
})();
