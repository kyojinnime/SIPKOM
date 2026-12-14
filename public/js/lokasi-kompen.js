/* Konfirmasi aksi batal dan cegah klik ganda pada form ajuan. */
(() => {
    'use strict';

    document.querySelectorAll('[data-konfirmasi]').forEach((pemicu) => {
        const form = pemicu.closest('form');
        if (!form) return;

        form.addEventListener('submit', (event) => {
            if (!window.confirm(pemicu.dataset.konfirmasi)) {
                event.preventDefault();
            }
        });
    });

    document.querySelectorAll('form.form-ajuan').forEach((form) => {
        form.addEventListener('submit', () => {
            const tombol = form.querySelector('button[type="submit"]');
            if (!tombol || tombol.disabled) return;

            tombol.disabled = true;
            tombol.textContent = 'Mengirim...';
            form.setAttribute('aria-busy', 'true');
        });
    });
})();
