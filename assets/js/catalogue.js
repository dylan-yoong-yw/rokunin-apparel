/* =========================================================
   Rokunin Apparel - Package 3 JavaScript
   - Live AJAX search & category filtering (Req #8 / LU4)
   - Product gallery switcher, size surcharge & qty stepper
   - Client-side validation (UIR-13) & Size Guide modal (UIR-11)
   ========================================================= */

document.addEventListener('DOMContentLoaded', function () {
    initShopLiveCatalogue();
    initProductGallery();
    initProductCartForm();
    initSizeGuideModal();
});

/* ---------- 1. Shop page: live search & category filtering ---------- */
function initShopLiveCatalogue() {
    const shopRoot = document.querySelector('[data-catalogue-shop]');
    if (!shopRoot) {
        return;
    }

    const form = document.querySelector('#catalogue-search-form');
    const queryInput = document.querySelector('#catalogue-query');
    const categoryInput = document.querySelector('#catalogue-category-input');
    const categoriesNav = document.querySelector('#catalogue-categories');
    const statusEl = document.querySelector('#catalogue-status');
    const resultsEl = document.querySelector('#catalogue-results');
    const errorEl = document.querySelector('#catalogue-error');
    const shopUrl = shopRoot.dataset.shopUrl || 'shop.php';

    if (!form || !queryInput || !categoryInput || !categoriesNav || !resultsEl) {
        return;
    }

    let activeCategory = shopRoot.dataset.activeCategory || '';
    let debounceTimer = null;
    let requestCounter = 0;

    function buildShopHref(q, category) {
        const params = new URLSearchParams();
        if (category) {
            params.set('category', category);
        }
        if (q) {
            params.set('q', q);
        }
        const qs = params.toString();
        return qs ? shopUrl + '?' + qs : shopUrl;
    }

    function updateCategoryChips(selectedCategory, q) {
        categoriesNav.querySelectorAll('.category-chip').forEach(function (chip) {
            const chipCat = chip.dataset.categoryId || '';
            const isSelected = chipCat === selectedCategory;
            chip.classList.toggle('is-selected', isSelected);
            if (isSelected) {
                chip.setAttribute('aria-current', 'page');
            } else {
                chip.removeAttribute('aria-current');
            }
            chip.href = buildShopHref(q, chipCat);
        });
    }

    function showError(message) {
        if (!errorEl) {
            return;
        }
        errorEl.textContent = message;
        errorEl.classList.toggle('is-hidden', !message);
    }

    function renderProducts(data) {
        const q = data.query || '';
        const cat = data.category;
        const count = data.count || 0;
        const products = Array.isArray(data.products) ? data.products : [];

        // Update result summary text safely using escapeHtml() from main.js
        if (statusEl) {
            const parts = [];
            if (cat) {
                parts.push('Category: <strong>' + escapeHtml(cat.name) + '</strong>');
            }
            if (q) {
                parts.push('Search: <strong>' + escapeHtml(q) + '</strong>');
            }
            const countLabel = count + ' product' + (count === 1 ? '' : 's');
            if (parts.length > 0) {
                parts.push(countLabel);
                parts.push(
                    '<a class="catalogue-clear-link" href="' + escapeHtml(shopUrl) + '" data-clear-filters>Clear filters</a>'
                );
                statusEl.innerHTML = parts.join(' &middot; ');
            } else {
                statusEl.textContent = 'Showing ' + countLabel;
            }
        }

        if (products.length === 0) {
            resultsEl.innerHTML =
                '<p class="catalogue-empty" role="status">No products match your search. Try another term or category.</p>';
            return;
        }

        const cardsHtml = products.map(function (product) {
            const safeName = escapeHtml(product.name);
            const safeUrl = escapeHtml(product.product_url);
            const safeImg = escapeHtml(product.image_url);
            const safePrice = escapeHtml(product.formatted_price);
            const categoryHtml = product.category_name
                ? '<span class="catalogue-card-category">' + escapeHtml(product.category_name) + '</span>'
                : '';

            let ratingHtml = '<p class="catalogue-card-rating muted">No reviews yet</p>';
            if (product.review_count > 0 && product.average_rating !== null) {
                const avgText = Number(product.average_rating).toFixed(1);
                const reviewWord = product.review_count === 1 ? 'review' : 'reviews';
                ratingHtml =
                    '<p class="catalogue-card-rating" aria-label="' + escapeHtml(avgText) + ' out of 5 from ' + product.review_count + ' ' + reviewWord + '">' +
                    '<span class="rating-star" aria-hidden="true">&#9733;</span> ' +
                    escapeHtml(avgText) + '/5 ' +
                    '<span class="muted">(' + product.review_count + ' ' + reviewWord + ')</span>' +
                    '</p>';
            }

            return (
                '<article class="product-card">' +
                    '<a class="catalogue-card-image" href="' + safeUrl + '" aria-label="View ' + safeName + '">' +
                        '<img src="' + safeImg + '" alt="' + safeName + ' jersey design" loading="lazy">' +
                    '</a>' +
                    '<div class="product-card-body">' +
                        categoryHtml +
                        '<h2>' + safeName + '</h2>' +
                        '<p class="price">From ' + safePrice + '</p>' +
                        ratingHtml +
                        '<a class="btn btn-primary" href="' + safeUrl + '">View Design</a>' +
                    '</div>' +
                '</article>'
            );
        }).join('');

        resultsEl.innerHTML = '<div class="product-grid">' + cardsHtml + '</div>';
    }

    async function fetchCatalogue(q, category) {
        const trimmed = q.trim();
        if (trimmed.length > 100) {
            showError('Search terms are limited to 100 characters.');
            return;
        }

        const currentRequest = ++requestCounter;
        const params = new URLSearchParams();
        if (trimmed) {
            params.set('q', trimmed);
        }
        if (category) {
            params.set('category', category);
        }

        try {
            const path = 'api/search.php' + (params.toString() ? '?' + params.toString() : '');
            const data = await apiRequest(path);
            if (currentRequest !== requestCounter) {
                return;
            }
            if (!data || !data.ok) {
                showError((data && data.error) || 'Could not load products. Please try again.');
                return;
            }

            showError('');
            activeCategory = category;
            categoryInput.value = category;
            updateCategoryChips(category, trimmed);
            renderProducts(data);

            // Keep browser URL synced so refresh/bookmark preserves current filter.
            if (window.history && window.history.replaceState) {
                window.history.replaceState(null, '', buildShopHref(trimmed, category));
            }
        } catch (err) {
            if (currentRequest === requestCounter) {
                showError('Unable to update results right now. Please try again.');
            }
        }
    }

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        clearTimeout(debounceTimer);
        fetchCatalogue(queryInput.value, activeCategory);
    });

    queryInput.addEventListener('input', function () {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(function () {
            fetchCatalogue(queryInput.value, activeCategory);
        }, 250);
    });

    categoriesNav.addEventListener('click', function (event) {
        const chip = event.target.closest('.category-chip');
        if (!chip) {
            return;
        }
        event.preventDefault();
        clearTimeout(debounceTimer);
        fetchCatalogue(queryInput.value, chip.dataset.categoryId || '');
    });

    if (statusEl) {
        statusEl.addEventListener('click', function (event) {
            const clearLink = event.target.closest('[data-clear-filters]');
            if (!clearLink) {
                return;
            }
            event.preventDefault();
            clearTimeout(debounceTimer);
            queryInput.value = '';
            fetchCatalogue('', '');
        });
    }
}

/* ---------- 2. Product page: thumbnail gallery switcher ---------- */
function initProductGallery() {
    const mainImage = document.querySelector('#product-main-image');
    if (!mainImage) {
        return;
    }

    const thumbnails = document.querySelectorAll('.product-thumbnail');
    thumbnails.forEach(function (thumbnail) {
        thumbnail.addEventListener('click', function () {
            mainImage.src = thumbnail.dataset.imageSrc;
            mainImage.alt = thumbnail.dataset.imageAlt;
            thumbnails.forEach(function (button) {
                const active = button === thumbnail;
                button.classList.toggle('is-active', active);
                button.setAttribute('aria-pressed', String(active));
            });
        });
    });
}

/* ---------- 3. Product page: size price updates, qty stepper & validation ---------- */
function initProductCartForm() {
    const form = document.querySelector('#product-cart-form');
    if (!form) {
        return;
    }

    const priceEl = document.querySelector('#product-price');
    const priceNoteEl = document.querySelector('#product-price-note');
    const sizeRadios = form.querySelectorAll('input[name="size_id"]');
    const sizeErrorEl = document.querySelector('#size-error');
    const qtyInput = document.querySelector('#product-qty');
    const qtyErrorEl = document.querySelector('#qty-error');
    const qtyDecrease = document.querySelector('#qty-decrease');
    const qtyIncrease = document.querySelector('#qty-increase');

    const basePrice = priceEl ? Number(priceEl.dataset.basePrice) : 0;

    function getSelectedSize() {
        return form.querySelector('input[name="size_id"]:checked');
    }

    function showFieldError(el, message) {
        if (!el) {
            return;
        }
        el.textContent = message;
        el.classList.toggle('is-hidden', !message);
    }

    function validateSize() {
        const selected = getSelectedSize();
        if (!selected) {
            showFieldError(sizeErrorEl, 'Please select a jersey size before adding to cart.');
            return false;
        }
        showFieldError(sizeErrorEl, '');
        return true;
    }

    function validateQty() {
        if (!qtyInput) {
            return true;
        }
        const raw = qtyInput.value.trim();
        const value = Number(raw);
        if (raw === '' || !Number.isInteger(value) || value < 1 || value > 20) {
            qtyInput.classList.add('input-error');
            showFieldError(qtyErrorEl, 'Quantity must be a whole number between 1 and 20.');
            return false;
        }
        qtyInput.classList.remove('input-error');
        showFieldError(qtyErrorEl, '');
        return true;
    }

    function updatePriceDisplay() {
        if (!priceEl) {
            return;
        }
        const selected = getSelectedSize();
        const surcharge = selected ? Number(selected.dataset.surcharge || 0) : 0;
        const unitPrice = basePrice + surcharge;
        const qty = qtyInput ? Math.min(20, Math.max(1, parseInt(qtyInput.value, 10) || 1)) : 1;

        priceEl.textContent = 'RM' + unitPrice.toFixed(2);

        if (priceNoteEl) {
            if (!selected) {
                priceNoteEl.textContent =
                    'Base price RM' + basePrice.toFixed(2) + '. Final price includes any larger-size surcharge.';
            } else if (surcharge > 0) {
                priceNoteEl.textContent =
                    'Size ' + selected.dataset.sizeLabel + ': RM' + basePrice.toFixed(2) +
                    ' + RM' + surcharge.toFixed(2) + ' surcharge' +
                    (qty > 1 ? ' (Subtotal for ' + qty + ': RM' + (unitPrice * qty).toFixed(2) + ')' : '') + '.';
            } else {
                priceNoteEl.textContent =
                    'Size ' + selected.dataset.sizeLabel + ': standard price' +
                    (qty > 1 ? ' (Subtotal for ' + qty + ': RM' + (unitPrice * qty).toFixed(2) + ')' : '') + '.';
            }
        }
    }

    sizeRadios.forEach(function (radio) {
        radio.addEventListener('change', function () {
            validateSize();
            updatePriceDisplay();
        });
    });

    if (qtyDecrease && qtyInput) {
        qtyDecrease.addEventListener('click', function () {
            const current = parseInt(qtyInput.value, 10) || 1;
            qtyInput.value = String(Math.max(1, current - 1));
            validateQty();
            updatePriceDisplay();
        });
    }

    if (qtyIncrease && qtyInput) {
        qtyIncrease.addEventListener('click', function () {
            const current = parseInt(qtyInput.value, 10) || 1;
            qtyInput.value = String(Math.min(20, current + 1));
            validateQty();
            updatePriceDisplay();
        });
    }

    if (qtyInput) {
        qtyInput.addEventListener('blur', validateQty);
        qtyInput.addEventListener('input', function () {
            validateQty();
            updatePriceDisplay();
        });
    }

    form.addEventListener('submit', function (event) {
        const sizeOk = validateSize();
        const qtyOk = validateQty();
        if (!sizeOk || !qtyOk) {
            event.preventDefault();
            if (!sizeOk && sizeRadios.length > 0) {
                sizeRadios[0].focus();
            } else if (!qtyOk && qtyInput) {
                qtyInput.focus();
            }
        }
    });

    // Sync price on initial load (handles browser back/form restoration).
    updatePriceDisplay();
}

/* ---------- 4. Product page: interactive size guide modal pop-up ---------- */
function initSizeGuideModal() {
    const modal = document.querySelector('#size-guide-modal');
    const openBtn = document.querySelector('#open-size-guide');
    const closeBtn = document.querySelector('#close-size-guide');

    if (!modal || !openBtn) {
        return;
    }

    openBtn.addEventListener('click', function () {
        if (typeof modal.showModal === 'function') {
            modal.showModal();
        } else {
            modal.setAttribute('open', 'open');
        }
    });

    if (closeBtn) {
        closeBtn.addEventListener('click', function () {
            if (typeof modal.close === 'function') {
                modal.close();
            } else {
                modal.removeAttribute('open');
            }
        });
    }

    // Close modal when clicking the dimmed backdrop outside the dialog box.
    modal.addEventListener('click', function (event) {
        if (event.target === modal && typeof modal.close === 'function') {
            modal.close();
        }
    });

    // Chest measurement size recommender (SRS FR-13)
    const chestInput = document.querySelector('#chest-input');
    const chestUnit = document.querySelector('#chest-unit');
    const recommendBtn = document.querySelector('#recommend-size-btn');
    const outputEl = document.querySelector('#size-recommender-output');
    const rows = Array.from(modal.querySelectorAll('tr[data-size-row]'));

    if (!chestInput || !chestUnit || !recommendBtn || !outputEl) {
        return;
    }

    function recommendSize() {
        const value = parseFloat(chestInput.value);
        rows.forEach(function (row) {
            row.classList.remove('is-recommended');
        });

        if (isNaN(value) || value <= 0) {
            outputEl.textContent = 'Enter a valid chest measurement to get a size recommendation.';
            return;
        }

        const chestCm = chestUnit.value === 'in' ? value * 2.54 : value;
        const availableRows = rows
            .map(function (row) {
                return {
                    row: row,
                    sizeId: row.dataset.sizeId,
                    label: row.dataset.sizeLabel,
                    chestCm: parseFloat(row.dataset.chestCm),
                };
            })
            .filter(function (item) {
                return !isNaN(item.chestCm);
            })
            .sort(function (a, b) {
                return a.chestCm - b.chestCm;
            });

        if (availableRows.length === 0) {
            outputEl.textContent = 'Size measurements are not available yet. Please contact us for help.';
            return;
        }

        // Recommend the smallest size whose garment chest is >= the user's chest measurement.
        let match = availableRows.find(function (item) {
            return item.chestCm >= chestCm;
        });
        let fitNote = '';
        if (!match) {
            match = availableRows[availableRows.length - 1];
            fitNote = ' (largest available size)';
        }

        match.row.classList.add('is-recommended');

        const safeLabel = escapeHtml(match.label);
        const safeId = escapeHtml(match.sizeId);
        outputEl.innerHTML =
            'Recommended size: <strong>' + safeLabel + '</strong>' + escapeHtml(fitNote) +
            ' <button type="button" class="btn btn-primary btn-apply-size" data-apply-size="' + safeId + '">Select ' + safeLabel + '</button>';
    }

    recommendBtn.addEventListener('click', recommendSize);
    chestInput.addEventListener('keydown', function (event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            recommendSize();
        }
    });

    outputEl.addEventListener('click', function (event) {
        const applyBtn = event.target.closest('[data-apply-size]');
        if (!applyBtn) {
            return;
        }
        const radio = document.querySelector('#product-cart-form input[name="size_id"][value="' + applyBtn.dataset.applySize + '"]');
        if (radio) {
            radio.checked = true;
            radio.dispatchEvent(new Event('change', { bubbles: true }));
        }
        if (typeof modal.close === 'function') {
            modal.close();
        } else {
            modal.removeAttribute('open');
        }
    });
}
