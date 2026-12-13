/* =========================================================
   Size Guide, Reviews and Bulk Orders pages
   Everything here updates the page with the DOM (no reload).
   ========================================================= */

document.addEventListener('DOMContentLoaded', function () {
    setupSizeFinder();
    setupReviewFilter();
    setupReviewForm();
    setupBulkForm();
    setupContactForm();
});

/* ---------- Helpers: show / clear an error under a field ---------- */
function showFieldError(form, fieldName, message) {
    const box = form.querySelector('[data-error-for="' + fieldName + '"]');
    const field = form.elements[fieldName];

    if (box) {
        box.textContent = message;
        box.hidden = message === '';
    }
    // Radio groups return a list, so only mark single inputs
    if (field && field.classList) {
        field.classList.toggle('input-error', message !== '');
    }
}

/* ---------- 1. Size finder (Size Guide page) ---------- */
function setupSizeFinder() {
    const form = document.getElementById('size-finder');
    const dataTag = document.getElementById('size-data');
    if (!form || !dataTag) return;

    const sizes = JSON.parse(dataTag.textContent).filter(s => s.chest !== null);
    const input = document.getElementById('chest-cm');
    const error = document.getElementById('chest-error');
    const result = document.getElementById('size-result');

    form.addEventListener('submit', function (event) {
        event.preventDefault();

        // Remove the previous highlight
        document.querySelectorAll('[data-size-row]').forEach(row => row.classList.remove('size-row-match'));

        const chest = parseFloat(input.value);
        if (isNaN(chest) || chest < 70 || chest > 160) {
            error.textContent = 'Enter a chest measurement between 70 and 160 cm.';
            error.hidden = false;
            input.classList.add('input-error');
            result.textContent = '';
            return;
        }
        error.hidden = true;
        input.classList.remove('input-error');

        // Smallest size whose chest is at least the body measurement + 4 cm of room
        const needed = chest + 4;
        const match = sizes.find(s => s.chest >= needed);

        if (!match) {
            result.textContent = 'Your measurement is above our largest size. Contact us for a custom order.';
            return;
        }

        result.textContent = 'Recommended size: ' + match.label;
        const row = document.querySelector('[data-size-row="' + match.label + '"]');
        if (row) row.classList.add('size-row-match');
    });
}

/* ---------- 2. Filter reviews by design (Reviews page) ---------- */
function setupReviewFilter() {
    const select = document.getElementById('review-filter');
    const list = document.getElementById('review-list');
    const empty = document.getElementById('review-filter-empty');
    if (!select || !list) return;

    select.addEventListener('change', function () {
        let shown = 0;
        list.querySelectorAll('.review-card').forEach(function (card) {
            const visible = select.value === 'all' || card.dataset.product === select.value;
            card.hidden = !visible;
            if (visible) shown++;
        });
        if (empty) empty.hidden = shown > 0;
    });
}

/* ---------- 3. Review form: live counter + validation ---------- */
function setupReviewForm() {
    const form = document.getElementById('review-form');
    if (!form) return;

    const comment = form.elements.comment;
    const counter = document.getElementById('comment-count');
    comment.addEventListener('input', function () {
        counter.textContent = comment.value.length;
    });

    form.addEventListener('submit', function (event) {
        let ok = true;

        const product = form.elements.product_id.value;
        showFieldError(form, 'product_id', product ? '' : 'Choose a design.');
        if (!product) ok = false;

        const rating = form.querySelector('input[name="rating"]:checked');
        showFieldError(form, 'rating', rating ? '' : 'Choose a rating from 1 to 5 stars.');
        if (!rating) ok = false;

        const length = comment.value.trim().length;
        const commentOk = length >= 5 && length <= 500;
        showFieldError(form, 'comment', commentOk ? '' : 'Write between 5 and 500 characters.');
        if (!commentOk) ok = false;

        if (!ok) event.preventDefault();
    });
}

/* ---------- 4. Bulk order form: validation under each field ---------- */
function setupBulkForm() {
    const form = document.getElementById('bulk-form');
    if (!form) return;

    const minQty = parseInt(form.dataset.minQty, 10);
    const earliest = form.dataset.earliestDate;

    // Each rule returns an error message, or '' when the value is fine
    const rules = {
        rep_name: v => /^[A-Za-z]+(?: [A-Za-z]+)*$/.test(v) ? '' : 'Enter a name using letters and spaces only.',
        organisation: v => v.length > 0 ? '' : 'Enter your club, faculty or team name.',
        email: v => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v) ? '' : 'Enter a valid email address.',
        phone: v => /^\+?[0-9]{10,14}$/.test(v.replace(/[\s-]/g, '')) ? '' : 'Enter a phone number with 10–14 digits.',
        design: v => v ? '' : 'Choose a design.',
        style: v => v ? '' : 'Choose a jersey style.',
        est_quantity: v => (/^\d+$/.test(v) && +v >= minQty && +v <= 1000) ? '' : 'Bulk orders start from ' + minQty + ' pieces (maximum 1000).',
        required_date: v => (v && v >= earliest) ? '' : 'Choose a date at least two weeks from today.'
    };

    function check(name) {
        const message = rules[name](form.elements[name].value.trim());
        showFieldError(form, name, message);
        return message === '';
    }

    // Check a field as soon as the user leaves it
    Object.keys(rules).forEach(function (name) {
        const field = form.elements[name];
        field.addEventListener('blur', function () { check(name); });
        // Clear an error as soon as it is fixed, so the Send button doesn't jump under the mouse
        field.addEventListener('input', function () {
            if (field.classList.contains('input-error')) check(name);
        });
    });

    form.addEventListener('submit', function (event) {
        const allOk = Object.keys(rules).map(check).every(Boolean);
        if (!allOk) {
            event.preventDefault();
            const firstError = form.querySelector('.input-error');
            if (firstError) firstError.focus();
        }
    });
}

/* ---------- 5. Contact form (Contact page) ---------- */
function setupContactForm() {
    const form = document.getElementById('contact-form');
    if (!form) return;

    const minLen = parseInt(form.dataset.minMessage, 10);
    const maxLen = parseInt(form.dataset.maxMessage, 10);
    const typeSelect = form.elements['inquiry_type'];
    const orderField = document.getElementById('order-field');
    const message = form.elements['message'];
    const counter = document.getElementById('message-count');

    const rules = {
        name: v => /^[A-Za-z][A-Za-z .'\/@-]*$/.test(v) ? '' : "Enter your name (letters, spaces and . ' / @ - only).",
        email: v => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v) ? '' : 'Enter a valid email address.',
        inquiry_type: v => v ? '' : 'Choose what your inquiry is about.',
        message: v => (v.length >= minLen && v.length <= maxLen) ? '' : 'Write a message between ' + minLen + ' and ' + maxLen + ' characters.'
    };

    function check(name) {
        const msg = rules[name](form.elements[name].value.trim());
        showFieldError(form, name, msg);
        return msg === '';
    }

    // Show the "Related order" box only for order questions
    function toggleOrderField() {
        if (!orderField) return;
        const show = typeSelect.value === 'Order Update';
        orderField.hidden = !show;
        if (!show && form.elements['order_id']) form.elements['order_id'].value = '';
    }

    // Live character counter
    function updateCounter() {
        const len = message.value.trim().length;
        counter.textContent = len + ' / ' + maxLen;
        counter.classList.toggle('char-count-low', len > 0 && len < minLen);
    }

    Object.keys(rules).forEach(function (name) {
        const field = form.elements[name];
        field.addEventListener('blur', function () { check(name); });
        // Clear an error as soon as it is fixed, so the Send button doesn't jump under the mouse
        field.addEventListener('input', function () {
            if (field.classList.contains('input-error')) check(name);
        });
    });
    typeSelect.addEventListener('change', function () { toggleOrderField(); check('inquiry_type'); });
    message.addEventListener('input', updateCounter);

    toggleOrderField();
    updateCounter();

    form.addEventListener('submit', function (event) {
        const allOk = Object.keys(rules).map(check).every(Boolean);
        if (!allOk) {
            event.preventDefault();
            const firstError = form.querySelector('.input-error');
            if (firstError) firstError.focus();
        }
    });
}
