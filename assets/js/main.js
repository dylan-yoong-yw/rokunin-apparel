/* =========================================================
   Rokunin Apparel - shared JavaScript (loaded on every page)
   ========================================================= */

document.addEventListener('DOMContentLoaded', function () {

    // ---------- 1. Mobile menu button ----------
    const toggle = document.querySelector('.nav-toggle');
    const nav = document.querySelector('.main-nav');

    if (toggle && nav) {
        toggle.addEventListener('click', function () {
            const isOpen = nav.classList.toggle('open');      // show or hide the menu
            toggle.setAttribute('aria-expanded', isOpen);     // tell screen readers
        });
    }

    // ---------- 2. "Are you sure?" before deleting ----------
    // Usage in HTML: <button class="btn btn-danger" data-confirm="Delete this product?">Delete</button>
    document.querySelectorAll('[data-confirm]').forEach(function (el) {
        el.addEventListener('click', function (event) {
            if (!confirm(el.dataset.confirm)) {
                event.preventDefault();                       // cancel if the user clicks "Cancel"
            }
        });
    });
});

/* ---------- 3. Escape text before putting it into innerHTML (stops XSS) ---------- */
function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text ?? '';
    return div.innerHTML;
}

/* ---------- 4. Talk to PHP without reloading the page ----------
   GET:  const data = await apiRequest('api/search.php?q=' + encodeURIComponent(word));
   POST: const data = await apiRequest('api/cart.php', { action: 'add', product_id: 1, qty: 1 });
*/
async function apiRequest(path, body = null) {
    // Find the site folder from the style.css link, so it works on XAMPP and online
    const cssHref = document.querySelector('link[href$="assets/css/style.css"]').getAttribute('href');
    const base = cssHref.replace('assets/css/style.css', '');

    const options = {
        method: body ? 'POST' : 'GET',
        headers: {
            'Accept': 'application/json',
            'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').content
        }
    };
    if (body) {
        options.headers['Content-Type'] = 'application/x-www-form-urlencoded';
        options.body = new URLSearchParams(body).toString();
    }

    const response = await fetch(base + path, options);
    return response.json();
}