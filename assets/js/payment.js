// Package 5: payment page – checks the file and reference before upload, shows a preview and countdown
(() => {
    // ---------- Countdown to the 48-hour deadline ----------
    const countdown = document.querySelector('#pay-countdown');
    if (countdown) {
        const deadline = Number(countdown.dataset.deadline) * 1000;
        const tick = () => {
            const left = deadline - Date.now();
            if (left <= 0) { countdown.textContent = 'Payment window has ended.'; return; }
            const h = Math.floor(left / 3600000), m = Math.floor((left % 3600000) / 60000);
            countdown.textContent = `Time left: ${h} h ${m} min`;
        };
        tick();
        setInterval(tick, 30000);
    }

    const form = document.querySelector('#payment-form');
    if (!form) return;

    const fileInput = form.querySelector('#proof');
    const fileError = form.querySelector('#proof-error');
    const preview   = form.querySelector('#proof-preview');
    const refInput  = form.querySelector('#reference_no');
    const refError  = form.querySelector('#ref-error');
    const MAX = 5 * 1024 * 1024;
    const TYPES = ['image/jpeg', 'image/png', 'application/pdf'];

    function checkFile() {
        const f = fileInput.files[0];
        let msg = '';
        if (!f) msg = 'Please choose your proof of payment.';
        else if (!TYPES.includes(f.type)) msg = 'Only JPG, PNG or PDF files are accepted.';
        else if (f.size > MAX) msg = 'The file must be smaller than 5 MB.';
        fileError.textContent = msg;
        fileInput.classList.toggle('input-error', !!msg);
        fileInput.setAttribute('aria-invalid', msg ? 'true' : 'false');

        // Preview
        preview.innerHTML = '';
        preview.hidden = !f || !!msg;
        if (f && !msg) {
            const info = document.createElement('div');
            info.textContent = `${f.name} (${(f.size / 1024 / 1024).toFixed(2)} MB)`;
            preview.appendChild(info);
            if (f.type.startsWith('image/')) {
                const img = document.createElement('img');
                img.alt = 'Preview of your payment proof';
                img.src = URL.createObjectURL(f);
                preview.appendChild(img);
            }
        }
        return !msg;
    }

    function checkRef() {
        refInput.value = refInput.value.replace(/\s+/g, '').toUpperCase();
        const ok = /^[A-Z0-9]{4,30}$/.test(refInput.value);
        refError.textContent = ok ? '' : 'Enter 4–30 letters or digits (no spaces or symbols).';
        refInput.classList.toggle('input-error', !ok);
        refInput.setAttribute('aria-invalid', ok ? 'false' : 'true');
        return ok;
    }

    fileInput.addEventListener('change', checkFile);
    refInput.addEventListener('blur', checkRef);   // errors show when the user leaves the field (UIR-13)

    form.addEventListener('submit', (ev) => {
        const ok = checkFile() & checkRef();
        if (!ok) { ev.preventDefault(); return; }
        const btn = form.querySelector('#pay-submit');
        btn.disabled = true;                          // stop double submission
        btn.textContent = 'Uploading…';
    });
})();
