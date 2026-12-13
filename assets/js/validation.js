/* =========================================================
   Account forms (Register, Reset Password)
   Checks each field and shows the error under it (no alert, no reload).
   The server still checks everything again in PHP.
   ========================================================= */

document.querySelectorAll('form[data-account]').forEach(function (form) {
    form.noValidate = true; // use our messages instead of the browser pop-ups

    const passwordField = form.querySelector('[data-new-password]');

    // Each rule returns an error message, or '' when the value is fine
    const rules = {
        full_name: v => /^[A-Za-z]+(?: [A-Za-z]+)*$/.test(v) ? '' : 'Name must contain letters and spaces only.',
        email: v => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v) ? '' : 'Enter a valid email address.',
        phone: v => /^[0-9]{10,15}$/.test(v) ? '' : 'Phone must be 10–15 digits, numbers only.',
        password: v => /^(?=.*[A-Z])(?=.*[0-9])(?=.*[^A-Za-z0-9\s])[!-~]{6,8}$/.test(v)
            ? '' : 'Password must be 6–8 characters with an uppercase letter, a number, a special character and no spaces.',
        confirm_password: v => (v !== '' && passwordField && v === passwordField.value) ? '' : 'Passwords do not match.'
    };

    // Only use the rules for fields this form actually has
    const names = Object.keys(rules).filter(name => form.elements[name]);

    // Add an empty error line under each field
    names.forEach(function (name) {
        const field = form.elements[name];
        const box = document.createElement('p');
        box.className = 'field-error';
        box.id = 'error-' + name;
        box.hidden = true;
        box.setAttribute('aria-live', 'polite');
        (field.closest('label') || field).insertAdjacentElement('afterend', box);
        field.setAttribute('aria-describedby', box.id);
    });

    function check(name) {
        const field = form.elements[name];
        const value = name.includes('password') ? field.value : field.value.trim();
        const message = rules[name](value);
        const box = document.getElementById('error-' + name);
        box.textContent = message;
        box.hidden = message === '';
        field.classList.toggle('input-error', message !== '');
        field.setAttribute('aria-invalid', message !== '' ? 'true' : 'false');
        return message === '';
    }

    names.forEach(function (name) {
        const field = form.elements[name];
        // Check when the user leaves the field
        field.addEventListener('blur', function () { check(name); });
        // Clear the error as soon as it is fixed
        field.addEventListener('input', function () {
            if (field.classList.contains('input-error')) check(name);
            // Changing the password re-checks the confirmation
            if (name === 'password' && form.elements.confirm_password && form.elements.confirm_password.value !== '') {
                check('confirm_password');
            }
        });
    });

    form.addEventListener('submit', function (event) {
        const allOk = names.map(check).every(Boolean);
        if (!allOk) {
            event.preventDefault();
            const firstError = form.querySelector('.input-error');
            if (firstError) firstError.focus();
        }
    });
});
