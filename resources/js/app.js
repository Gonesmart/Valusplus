// Copy-to-clipboard: Clipboard API with an execCommand fallback for
// older / non-secure (plain-http, non-localhost) contexts and iOS Safari.
function copyToClipboard(text) {
    if (navigator.clipboard && window.isSecureContext) {
        return navigator.clipboard.writeText(text);
    }
    return new Promise((resolve, reject) => {
        const ta = document.createElement('textarea');
        ta.value = text;
        ta.setAttribute('readonly', '');
        ta.style.position = 'fixed';
        ta.style.top = '0';
        ta.style.left = '0';
        ta.style.opacity = '0';
        document.body.appendChild(ta);
        // iOS Safari needs a selectable range rather than just .select()
        const range = document.createRange();
        range.selectNodeContents(ta);
        const sel = window.getSelection();
        sel.removeAllRanges();
        sel.addRange(range);
        ta.setSelectionRange(0, text.length);
        let ok = false;
        try {
            ok = document.execCommand('copy');
        } catch (e) {
            ok = false;
        }
        document.body.removeChild(ta);
        ok ? resolve() : reject(new Error('Copy command failed'));
    });
}

document.querySelectorAll('[data-copy]').forEach((el) => {
    el.addEventListener('click', () => {
        const text = el.dataset.copy;
        copyToClipboard(text).then(() => {
            const container = el.closest('[data-copyable]');
            if (!container) return;
            const idle = container.querySelector('.copy-idle');
            const done = container.querySelector('.copy-done');
            const toast = container.querySelector('.copy-toast');
            idle?.classList.add('hidden');
            done?.classList.remove('hidden');
            toast?.classList.remove('hidden');
            setTimeout(() => {
                idle?.classList.remove('hidden');
                done?.classList.add('hidden');
                toast?.classList.add('hidden');
            }, 2000);
        }).catch(() => {});
    });
});

// Bank-transfer instructions: poll for confirmation, redirect when credited
const transferRoot = document.querySelector('[data-transfer-poll]');
if (transferRoot) {
    const statusUrl = transferRoot.dataset.transferPoll;
    const doneUrl = transferRoot.dataset.doneUrl;
    const label = document.querySelector('[data-transfer-status-label]');
    const transferTimer = setInterval(() => {
        fetch(statusUrl, { headers: { Accept: 'application/json' } })
            .then((res) => res.json())
            .then((data) => {
                if (data.status === 'completed') {
                    clearInterval(transferTimer);
                    if (label) label.textContent = 'Payment received! Redirecting…';
                    window.location.href = doneUrl;
                } else if (data.status === 'failed') {
                    clearInterval(transferTimer);
                    if (label) label.textContent = 'This payment failed. Please start a new deposit.';
                }
            })
            .catch(() => {});
    }, 5000);
}

// Fund Wallet: quick-amount preset buttons fill the amount input
const depositAmountInput = document.querySelector('[data-deposit-amount]');
document.querySelectorAll('[data-preset-amount]').forEach((btn) => {
    btn.addEventListener('click', () => {
        if (depositAmountInput) depositAmountInput.value = btn.dataset.presetAmount;
    });
});

// Dashboard shell: mobile sidebar toggle
const sidebar = document.querySelector('[data-sidebar]');
const sidebarOverlay = document.querySelector('[data-sidebar-overlay]');
function openSidebar() {
    sidebar?.classList.remove('-translate-x-full');
    sidebarOverlay?.classList.remove('hidden');
}
function closeSidebar() {
    sidebar?.classList.add('-translate-x-full');
    sidebarOverlay?.classList.add('hidden');
}
document.querySelector('[data-sidebar-open]')?.addEventListener('click', openSidebar);
document.querySelectorAll('[data-sidebar-close]').forEach((el) => el.addEventListener('click', closeSidebar));
sidebarOverlay?.addEventListener('click', closeSidebar);

// Public landing: mobile nav toggle
const mobileNav = document.querySelector('[data-mobile-nav]');
document.querySelector('[data-mobile-nav-toggle]')?.addEventListener('click', (e) => {
    const hidden = mobileNav?.classList.toggle('hidden');
    e.currentTarget.setAttribute('aria-expanded', hidden ? 'false' : 'true');
});
mobileNav?.querySelectorAll('a').forEach((a) => a.addEventListener('click', () => mobileNav.classList.add('hidden')));

// Topbar: dropdown menus (notifications, user), click to toggle, click-away to close
document.querySelectorAll('[data-dropdown]').forEach((dropdown) => {
    const toggle = dropdown.querySelector('[data-dropdown-toggle]');
    const panel = dropdown.querySelector('[data-dropdown-panel]');
    toggle?.addEventListener('click', (e) => {
        e.stopPropagation();
        // close any other open panels first
        document.querySelectorAll('[data-dropdown-panel]').forEach((p) => {
            if (p !== panel) p.classList.add('hidden');
        });
        panel?.classList.toggle('hidden');
    });
});
document.addEventListener('click', () => {
    document.querySelectorAll('[data-dropdown-panel]').forEach((p) => p.classList.add('hidden'));
});

// Auto-rotating promo carousel (Buy a Number). Advances every N ms
// (data-carousel-interval); arrows/swipe move exactly one step in the visual
// direction (seamless infinite loop via first/last clones); pauses while
// hovered (desktop) or touched (mobile). No-ops with 0/1 slides.
document.querySelectorAll('[data-carousel]').forEach((root) => {
    const track = root.querySelector('[data-carousel-track]');
    const dotsWrap = root.querySelector('[data-carousel-dots]');
    if (!track) return;
    const realSlides = Array.from(track.children);
    const count = realSlides.length;
    if (count <= 1) return;

    const interval = parseInt(root.dataset.carouselInterval || '2000', 10);
    const TRANSITION = 'transform 500ms ease-out';

    // Clone first + last so moving past either end can snap back invisibly,
    // every arrow press then moves ONE slide in the arrow's direction, never
    // flying back through the whole strip on a wrap.
    const firstClone = realSlides[0].cloneNode(true);
    const lastClone = realSlides[count - 1].cloneNode(true);
    [firstClone, lastClone].forEach((c) => c.setAttribute('aria-hidden', 'true'));
    track.appendChild(firstClone);
    track.insertBefore(lastClone, realSlides[0]);

    // Track layout is now [lastClone, s0..s(n-1), firstClone]; real slide i is
    // at position i+1. Start on the first real slide.
    let pos = 1;

    const paint = (animate) => {
        track.style.transition = animate ? TRANSITION : 'none';
        track.style.transform = `translateX(-${pos * 100}%)`;
        if (!animate) void track.offsetWidth; // flush the instant jump
    };
    const realIndex = () => (((pos - 1) % count) + count) % count;

    const dots = realSlides.map((_, i) => {
        const dot = document.createElement('button');
        dot.type = 'button';
        dot.className = 'carousel-dot';
        dot.setAttribute('aria-label', `Go to slide ${i + 1}`);
        dot.addEventListener('click', () => { pos = i + 1; paint(true); syncDots(); restart(); });
        dotsWrap?.appendChild(dot);
        return dot;
    });
    const syncDots = () => dots.forEach((d, i) => d.classList.toggle('is-active', i === realIndex()));

    // Snap a clone-edge position back to its real slide (no animation). Belt +
    // braces: called both on transitionend AND before the next move, so a click
    // faster than the 500ms slide can never leave the strip stranded on a clone.
    const normalize = () => {
        if (pos === 0) { pos = count; paint(false); }
        else if (pos === count + 1) { pos = 1; paint(false); }
    };
    const go = (delta) => { normalize(); pos += delta; paint(true); syncDots(); restart(); };
    const next = () => go(1);
    const prev = () => go(-1);

    track.addEventListener('transitionend', normalize);

    // --- Play/pause model -------------------------------------------------
    // `paused` is true while the pointer hovers (desktop) or is held (mobile),
    // and start() refuses to run then, so a tap on a slide can't resume it.
    let timer = null;
    let paused = false;
    const start = () => { if (paused || timer) return; timer = setInterval(next, interval); };
    const stop = () => { clearInterval(timer); timer = null; };
    const restart = () => { stop(); start(); };

    // Hover pause on devices that actually hover (mouse/trackpad).
    if (window.matchMedia('(hover: hover)').matches) {
        root.addEventListener('mouseenter', () => { paused = true; stop(); });
        root.addEventListener('mouseleave', () => { paused = false; start(); });
    }

    root.querySelector('[data-carousel-next]')?.addEventListener('click', next);
    root.querySelector('[data-carousel-prev]')?.addEventListener('click', prev);

    // Manual drag / swipe + touch-hold pause (pointer covers mouse and touch).
    let startX = null;
    let dragging = false;
    track.addEventListener('pointerdown', (e) => { startX = e.clientX; dragging = true; paused = true; stop(); });
    window.addEventListener('pointerup', (e) => {
        if (!dragging) return;
        dragging = false;
        const dx = e.clientX - startX;
        // On touch, releasing ends the "hold"; on hover the mouse is still over
        // it, so keep it paused until mouseleave fires.
        paused = window.matchMedia('(hover: hover)').matches
            ? root.matches(':hover')
            : false;
        if (Math.abs(dx) > 40) {
            if (dx < 0) next(); else prev();
        } else {
            start();
        }
    });

    syncDots();
    paint(false);
    start();
});

// Admin-editable announcement popup: dismiss posts to the server so the
// session remembers it (keyed to the announcement's version, see
// AnnouncementDismissalController), then removes the popup from the DOM.
document.querySelectorAll('[data-announcement-popup]').forEach((popup) => {
    const requireConsent = popup.dataset.requireConsent === '1';
    const consent = popup.querySelector('[data-announcement-consent]');
    const dismissBtn = popup.querySelector('[data-announcement-dismiss]');

    const dismiss = () => {
        // Consent gate: never remove the popup until the box is ticked.
        if (requireConsent && !consent?.checked) return;
        const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
        popup.remove();
        fetch('/announcement/dismiss', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token, Accept: 'application/json' },
        });
    };

    // Enable the Continue button only once consent is given.
    if (requireConsent && consent && dismissBtn) {
        consent.addEventListener('change', () => { dismissBtn.disabled = !consent.checked; });
    }

    dismissBtn?.addEventListener('click', dismiss);
    // Backdrop click dismisses only when consent isn't required.
    popup.addEventListener('click', (event) => {
        if (event.target === popup && !requireConsent) dismiss();
    });
});

// Storefront: favorite (heart) toggle (US-style flat-list rows only).
document.querySelectorAll('[data-favorite-toggle]').forEach((btn) => {
    btn.addEventListener('click', (event) => {
        event.stopPropagation();

        const serviceId = btn.dataset.favoriteToggle;
        const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
        btn.classList.toggle('is-favorited');
        fetch('/favorites/toggle', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token, Accept: 'application/json' },
            body: JSON.stringify({ service_id: serviceId }),
        }).catch(() => btn.classList.toggle('is-favorited')); // revert on failure
    });
});

// Storefront: one flat 4-tab strip (US 1 / US 2 / Intl 1 / Intl 2), each tab IS
// a masked server directly, no server sub-toggle nested inside a number-type
// tab anymore. The flat search bar only makes sense for US-style tabs (a plain
// row list); International tabs search inside their own dropdowns instead.
document.querySelectorAll('[data-tab-button]').forEach((button) => {
    button.addEventListener('click', () => {
        const target = button.dataset.tabButton;

        document.querySelectorAll('[data-tab-button]').forEach((b) => b.classList.remove('is-active'));
        button.classList.add('is-active');

        document.querySelectorAll('[data-tab-panel]').forEach((panel) => {
            panel.classList.toggle('hidden', panel.dataset.tabPanel !== target);
        });

        document.querySelector('[data-flat-search-bar]')?.classList.toggle('hidden', button.dataset.tabInternational === '1');
        applyFilters();
    });
});

// Storefront: search (client-side, US-style flat lists only, International
// tabs have no [data-service-row] elements, so this is naturally a no-op there).
const searchInput = document.querySelector('[data-service-search]');

function applyFilters() {
    const activeTabPanel = document.querySelector('[data-tab-panel]:not(.hidden)');
    if (!activeTabPanel) return;

    const term = (searchInput?.value ?? '').trim().toLowerCase();
    let visibleCount = 0;

    activeTabPanel.querySelectorAll('[data-service-row]').forEach((row) => {
        const visible = !term || row.dataset.serviceName.includes(term);
        row.classList.toggle('hidden', !visible);
        if (visible) visibleCount += 1;
    });

    document.querySelector('[data-no-results]')?.classList.toggle('hidden', visibleCount !== 0);
}

searchInput?.addEventListener('input', applyFilters);

// Generic searchable dropdown (resources/views/components/combobox.blade.php).
// Click/search delegation is bound to the static wrapper elements (toggle,
// panel), so injecting new <li> options via fetch, see the country-first
// wiring below, keeps working without re-binding anything.
document.querySelectorAll('[data-combobox]').forEach((combo) => {
    const toggle = combo.querySelector('[data-combobox-toggle]');
    const panel = combo.querySelector('[data-combobox-panel]');
    const search = combo.querySelector('[data-combobox-search]');
    const valueInput = combo.querySelector('[data-combobox-value]');
    const labelEl = combo.querySelector('[data-combobox-label]');
    const emptyEl = combo.querySelector('[data-combobox-empty]');
    if (!toggle || !panel || !search || !valueInput || !labelEl) return;

    function filterOptions() {
        const term = search.value.trim().toLowerCase();
        let visible = 0;

        combo.querySelectorAll('[data-combobox-option]').forEach((opt) => {
            const match = !term || (opt.dataset.label ?? '').includes(term);
            opt.classList.toggle('hidden', !match);
            if (match) visible += 1;
        });

        emptyEl?.classList.toggle('hidden', visible !== 0);
    }

    function closePanel() {
        panel.classList.add('hidden');
    }

    function openPanel() {
        if (toggle.disabled) return;
        document.querySelectorAll('[data-combobox-panel]').forEach((p) => { if (p !== panel) p.classList.add('hidden'); });
        panel.classList.remove('hidden');
        search.value = '';
        filterOptions();
        search.focus();
    }

    toggle.addEventListener('click', () => (panel.classList.contains('hidden') ? openPanel() : closePanel()));
    search.addEventListener('input', filterOptions);

    panel.addEventListener('click', (event) => {
        const option = event.target.closest('[data-combobox-option]');
        if (!option || !option.dataset.value) return;

        valueInput.value = option.dataset.value;
        labelEl.textContent = option.textContent.trim();
        labelEl.classList.remove('text-slate-400');
        closePanel();
        combo.dispatchEvent(new CustomEvent('combobox:change', { detail: { value: option.dataset.value, option } }));
    });

    document.addEventListener('click', (event) => {
        if (!combo.contains(event.target)) closePanel();
    });
});

// International tabs: country-first cascade. Picking a country fetches that
// country's services on demand (DashboardController::servicesForCountry()) and
// injects them into the (until-now disabled) service dropdown; picking a
// service reveals the result row using data already on the chosen <li>, no
// third request needed. This is the fix for the catalog being too large to
// pre-render as one flat list, inverted from the earlier service-first build.
document.querySelectorAll('[data-country-first-panel]').forEach((panel) => {
    const countryCombo = panel.querySelector('[data-country-combobox] [data-combobox]');
    const serviceCombo = panel.querySelector('[data-service-combobox] [data-combobox]');
    const serviceToggle = serviceCombo?.querySelector('[data-combobox-toggle]');
    const serviceOptions = serviceCombo?.querySelector('[data-combobox-options]');
    const serviceLabel = serviceCombo?.querySelector('[data-combobox-label]');
    const serviceValue = serviceCombo?.querySelector('[data-combobox-value]');
    const result = panel.querySelector('[data-country-first-result]');
    const placeholder = panel.querySelector('[data-country-first-placeholder]');
    if (!countryCombo || !serviceCombo || !serviceToggle || !serviceOptions || !serviceLabel || !serviceValue) return;

    function resetService() {
        serviceOptions.innerHTML = '';
        serviceLabel.textContent = 'Search or select a service';
        serviceLabel.classList.add('text-slate-400');
        serviceValue.value = '';
        serviceToggle.disabled = true;
        result?.classList.add('hidden');
        placeholder?.classList.remove('hidden');
    }

    countryCombo.addEventListener('combobox:change', (event) => {
        resetService();

        fetch(`/dashboard/countries/${event.detail.value}/services`)
            .then((res) => res.text())
            .then((html) => {
                serviceOptions.innerHTML = html;
                serviceToggle.disabled = false;
            })
            .catch(() => {}); // stays disabled, no broken partial state shown
    });

    serviceCombo.addEventListener('combobox:change', (event) => {
        const option = event.detail.option;
        const countryLabel = countryCombo.querySelector('[data-combobox-label]')?.textContent ?? '';

        panel.querySelector('[data-result-service]').textContent = option.textContent.trim();
        panel.querySelector('[data-result-country]').textContent = countryLabel;
        panel.querySelector('[data-result-price]').textContent = option.dataset.priceDisplay ?? '';
        panel.querySelector('[data-result-service-id]').value = option.dataset.value;
        panel.querySelector('[data-result-country-id]').value = option.dataset.countryId ?? '';

        placeholder?.classList.add('hidden');
        result?.classList.remove('hidden');
    });
});

// Dashboard: poll the "Recent SMS Orders" panel every few seconds
const recentOrdersPanel = document.querySelector('[data-recent-orders-panel]');
if (recentOrdersPanel && recentOrdersPanel.dataset.pollUrl) {
    setInterval(() => {
        fetch(recentOrdersPanel.dataset.pollUrl)
            .then((res) => res.text())
            .then((html) => {
                recentOrdersPanel.innerHTML = html;
            })
            .catch(() => {});
    }, 5000);
}

// Order show page: expiry countdown + status polling for the code
const orderRoot = document.querySelector('[data-order-poll]');
if (orderRoot) {
    const statusUrl = orderRoot.dataset.orderPoll;
    const expiresAt = new Date(orderRoot.dataset.expiresAt).getTime();
    const countdownEl = document.querySelector('[data-countdown]');

    function tickCountdown() {
        const remainingMs = expiresAt - Date.now();
        if (!countdownEl) return;

        if (remainingMs <= 0) {
            countdownEl.textContent = 'Expired';
            return;
        }

        const minutes = Math.floor(remainingMs / 60000);
        const seconds = Math.floor((remainingMs % 60000) / 1000);
        countdownEl.textContent = `${minutes}:${String(seconds).padStart(2, '0')}`;
    }

    tickCountdown();
    const countdownTimer = setInterval(tickCountdown, 1000);

    function poll() {
        fetch(statusUrl, { headers: { Accept: 'application/json' } })
            .then((res) => res.json())
            .then((data) => {
                if (data.status !== 'pending') {
                    clearInterval(countdownTimer);
                    clearInterval(pollTimer);
                    window.location.reload();
                }
            })
            .catch(() => {});
    }

    const pollTimer = setInterval(poll, 3000);
}

// Crypto deposit pay page: countdown only, deliberately NO status polling, // nothing credits this rail yet (increment 4's IPN path doesn't exist), so a
// poller would spin forever against a permanently-pending deposit.
const cryptoPayRoot = document.querySelector('[data-crypto-countdown]');
if (cryptoPayRoot) {
    const expiresAt = new Date(cryptoPayRoot.dataset.expiresAt).getTime();
    const countdownEl = cryptoPayRoot.querySelector('[data-countdown]');

    function tickCryptoCountdown() {
        const remainingMs = expiresAt - Date.now();
        if (!countdownEl) return;

        if (remainingMs <= 0) {
            countdownEl.textContent = 'Expired';
            return;
        }

        const minutes = Math.floor(remainingMs / 60000);
        const seconds = Math.floor((remainingMs % 60000) / 1000);
        countdownEl.textContent = `${minutes}:${String(seconds).padStart(2, '0')}`;
    }

    tickCryptoCountdown();
    setInterval(tickCryptoCountdown, 1000);
}

// Admin Services & Pricing: bulk selection + toolbar. select_mode distinguishes
// "the rows I checked on this page" from "every service matching my filters", // deliberately explicit (a separate button, not implied by a header checkbox)
// since silently applying to hundreds of filtered rows is the accident-prone case.
const bulkForm = document.querySelector('[data-bulk-form]');
if (bulkForm) {
    const selectAllPage = bulkForm.querySelector('[data-select-all-page]');
    const toolbar = bulkForm.querySelector('[data-bulk-toolbar]');
    const summary = bulkForm.querySelector('[data-bulk-selection-summary]');
    const selectModeInput = bulkForm.querySelector('[data-select-mode-input]');
    const selectAllFilteredBtn = bulkForm.querySelector('[data-select-all-filtered]');
    const actionInput = bulkForm.querySelector('[data-bulk-action-input]');
    const markupHiddenInput = bulkForm.querySelector('[data-bulk-markup-input]');
    const markupField = bulkForm.querySelector('[data-markup-percent-field]');

    function rowCheckboxes() {
        return Array.from(bulkForm.querySelectorAll('[data-row-checkbox]'));
    }

    function updateToolbar() {
        const checked = rowCheckboxes().filter((cb) => cb.checked);
        const allFiltered = selectModeInput.value === 'all_filtered';

        if (!allFiltered && checked.length === 0) {
            toolbar.classList.add('hidden');
            return;
        }

        toolbar.classList.remove('hidden');
        summary.textContent = allFiltered
            ? 'All services matching your filters are selected.'
            : `${checked.length} selected`;
    }

    selectAllPage?.addEventListener('change', () => {
        rowCheckboxes().forEach((cb) => { cb.checked = selectAllPage.checked; });
        selectModeInput.value = 'page';
        updateToolbar();
    });

    // Any manual row change breaks out of "all filtered" mode back to the
    // explicit set of checked rows, adjusting the selection shouldn't silently
    // keep the broader scope active.
    bulkForm.addEventListener('change', (event) => {
        if (!event.target.matches('[data-row-checkbox]')) return;
        selectModeInput.value = 'page';
        updateToolbar();
    });

    selectAllFilteredBtn?.addEventListener('click', () => {
        selectModeInput.value = 'all_filtered';
        rowCheckboxes().forEach((cb) => { cb.checked = true; });
        if (selectAllPage) selectAllPage.checked = true;
        updateToolbar();
    });

    markupField?.addEventListener('input', () => {
        if (markupHiddenInput) markupHiddenInput.value = markupField.value;
    });

    bulkForm.querySelectorAll('[data-bulk-submit]').forEach((button) => {
        button.addEventListener('click', () => {
            if (actionInput) actionInput.value = button.dataset.bulkSubmit;
        });
    });
}

/*
 * Notification click-to-read. Marks the clicked notification read server-side,
 * then follows the link. Because the feed only returns unread items, the item
 * is gone on the next render. Navigation always proceeds, even if the mark
 * request fails, so the click is never swallowed.
 */
document.addEventListener('click', (event) => {
    const link = event.target.closest('[data-notification-key]');
    if (!link) return;
    event.preventDefault();

    const key = link.getAttribute('data-notification-key');
    const href = link.getAttribute('href');
    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const go = () => { window.location.href = href; };

    fetch('/account/notifications/read', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
            'X-CSRF-TOKEN': token,
            'Accept': 'application/json',
        },
        body: 'key=' + encodeURIComponent(key),
    }).then(go, go);
});

/*
 * On-scroll reveal for dashboard & admin content. Progressive enhancement: we
 * only add the hiding class from JS (so content is never invisible without JS),
 * and skip entirely under reduced-motion. Works on mobile and desktop via
 * IntersectionObserver; anything already on screen reveals immediately.
 */
(function () {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    if (!('IntersectionObserver' in window)) return;

    const targets = document.querySelectorAll('.card, [data-reveal]');
    if (!targets.length) return;

    const io = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (entry.isIntersecting) {
                entry.target.classList.add('is-visible');
                io.unobserve(entry.target);
            }
        });
    }, { threshold: 0.08, rootMargin: '0px 0px -6% 0px' });

    targets.forEach((el) => {
        el.classList.add('js-reveal');
        io.observe(el);
    });

    // Safety net: if anything hasn't revealed shortly after load, show it.
    window.addEventListener('load', () => {
        setTimeout(() => targets.forEach((el) => el.classList.add('is-visible')), 1400);
    });
})();

/*
 * Searchable select: progressively enhances any <select data-searchable> into a
 * filterable dropdown so a long country/destination list can be searched
 * instead of scrolled. The native <select> stays in the DOM (visually hidden)
 * as the source of truth, on choose we set its value and dispatch a native
 * 'change' event so the existing inline onchange (submit the form) still fires.
 * Without JS the plain <select> works unchanged.
 */
document.querySelectorAll('select[data-searchable]').forEach((select) => {
    const options = Array.from(select.options).map((o) => ({ value: o.value, label: o.textContent.trim(), flag: o.dataset.flag || '' }));
    if (options.length === 0) return;

    const optionFor = (val) => options.find((o) => o.value === val) || options[0];

    // Fill a node with an optional left-hand flag image plus the label text. Built
    // as DOM nodes (not innerHTML) so a label can never inject markup; a flag that
    // fails to load quietly removes itself.
    function fillContent(target, o) {
        target.textContent = '';
        if (o.flag) {
            const img = document.createElement('img');
            img.className = 'ss-combo-flag';
            img.src = o.flag;
            img.alt = '';
            img.loading = 'lazy';
            img.addEventListener('error', () => img.remove());
            target.appendChild(img);
        }
        target.appendChild(document.createTextNode(o.label));
    }

    const combo = document.createElement('div');
    combo.className = 'ss-combo';

    const trigger = document.createElement('button');
    trigger.type = 'button';
    trigger.className = select.className + ' ss-combo-trigger';
    trigger.setAttribute('aria-haspopup', 'listbox');
    trigger.setAttribute('aria-expanded', 'false');
    trigger.innerHTML =
        '<span class="ss-combo-value"></span>' +
        '<svg class="ss-combo-caret" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 8l4 4 4-4" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    fillContent(trigger.querySelector('.ss-combo-value'), optionFor(select.value));

    const panel = document.createElement('div');
    panel.className = 'ss-combo-panel';
    panel.hidden = true;
    const placeholder = select.dataset.searchPlaceholder || 'Search...';
    panel.innerHTML =
        '<div class="ss-combo-search-wrap"><input type="text" class="ss-combo-search" autocomplete="off" spellcheck="false" placeholder="' + placeholder + '"></div>' +
        '<ul class="ss-combo-list" role="listbox"></ul>' +
        '<p class="ss-combo-empty" hidden>No matches</p>';

    const list = panel.querySelector('.ss-combo-list');
    const search = panel.querySelector('.ss-combo-search');
    const empty = panel.querySelector('.ss-combo-empty');

    let filtered = options.slice();
    let activeIndex = -1;

    function render() {
        list.innerHTML = '';
        filtered.forEach((o, i) => {
            const li = document.createElement('li');
            li.className = 'ss-combo-option' + (o.value === select.value ? ' is-selected' : '') + (i === activeIndex ? ' is-active' : '');
            li.setAttribute('role', 'option');
            fillContent(li, o);
            li.addEventListener('mousedown', (e) => { e.preventDefault(); choose(o); });
            list.appendChild(li);
        });
        empty.hidden = filtered.length > 0;
    }

    function scrollActiveIntoView() {
        const el = list.children[activeIndex];
        if (el) el.scrollIntoView({ block: 'nearest' });
    }

    function open() {
        panel.hidden = false;
        combo.dataset.open = 'true';
        trigger.setAttribute('aria-expanded', 'true');
        search.value = '';
        filtered = options.slice();
        activeIndex = Math.max(0, filtered.findIndex((o) => o.value === select.value));
        render();
        scrollActiveIntoView();
        search.focus();
    }

    function close() {
        panel.hidden = true;
        combo.dataset.open = 'false';
        trigger.setAttribute('aria-expanded', 'false');
    }

    function choose(o) {
        close();
        fillContent(trigger.querySelector('.ss-combo-value'), o);
        if (select.value !== o.value) {
            select.value = o.value;
            select.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }

    trigger.addEventListener('click', () => (panel.hidden ? open() : close()));

    search.addEventListener('input', () => {
        const q = search.value.trim().toLowerCase();
        filtered = q === '' ? options.slice() : options.filter((o) => o.label.toLowerCase().includes(q));
        activeIndex = filtered.length ? 0 : -1;
        render();
    });

    search.addEventListener('keydown', (e) => {
        if (e.key === 'ArrowDown') { e.preventDefault(); activeIndex = Math.min(activeIndex + 1, filtered.length - 1); render(); scrollActiveIntoView(); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); activeIndex = Math.max(activeIndex - 1, 0); render(); scrollActiveIntoView(); }
        else if (e.key === 'Enter') { e.preventDefault(); if (filtered[activeIndex]) choose(filtered[activeIndex]); }
        else if (e.key === 'Escape') { e.preventDefault(); close(); trigger.focus(); }
    });

    document.addEventListener('click', (e) => { if (!combo.contains(e.target)) close(); });

    // Hide the native control but keep it submitting; mount the combo after it.
    select.classList.add('ss-native-hidden');
    select.setAttribute('tabindex', '-1');
    select.setAttribute('aria-hidden', 'true');
    select.after(combo);
    combo.appendChild(trigger);
    combo.appendChild(panel);
});

// Faster in-app navigation: prefetch same-origin pages on hover intent (and on
// touchstart for mobile) so clicking a tab or menu item feels near-instant. The
// browser fetches the next page while the pointer is still moving toward it.
// Progressive enhancement, fully safe if it never runs. It deliberately skips:
//  - external / new-tab / download / hash-only links,
//  - [data-no-prefetch] links (GET routes with side effects, e.g. the history
//    tabs that stamp their "new since seen" badge as read on visit),
//  - metered / very slow connections (Save-Data, 2g).
(function () {
    const conn = navigator.connection;
    if (conn && (conn.saveData || /(^|-)2g$/.test(conn.effectiveType || ''))) return;

    const seen = new Set();
    let hoverTimer = null;

    function eligible(a) {
        if (!a || !a.href || a.origin !== location.origin) return false;
        if (a.hasAttribute('data-no-prefetch') || a.hasAttribute('download')) return false;
        if (a.target && a.target !== '_self') return false;
        const rel = (a.getAttribute('rel') || '').toLowerCase();
        if (rel.includes('external') || rel.includes('nofollow')) return false;
        if (a.pathname === location.pathname && a.hash) return false; // same-page anchor
        if (a.href === location.href) return false;
        return !seen.has(a.href);
    }

    function prefetch(href) {
        if (seen.has(href)) return;
        seen.add(href);
        const link = document.createElement('link');
        link.rel = 'prefetch';
        link.as = 'document';
        link.href = href;
        document.head.appendChild(link);
    }

    function prefetchFrom(target) {
        const a = target && target.closest && target.closest('a');
        if (eligible(a)) prefetch(a.href);
    }

    // Hover intent: start fetching while the pointer moves toward the link.
    document.addEventListener('mouseover', function (e) {
        const a = e.target.closest && e.target.closest('a');
        if (!eligible(a)) return;
        clearTimeout(hoverTimer);
        hoverTimer = setTimeout(() => prefetch(a.href), 50);
    });
    document.addEventListener('mouseout', () => clearTimeout(hoverTimer));
    // Imminent click: mouse/tap down fires ~100-200ms before the click lands, so
    // the page is usually already fetched by the time navigation happens.
    document.addEventListener('mousedown', (e) => prefetchFrom(e.target), true);
    document.addEventListener('touchstart', (e) => prefetchFrom(e.target), { passive: true, capture: true });
    // Keyboard focus (tabbing to a link) is also an intent signal.
    document.addEventListener('focusin', (e) => prefetchFrom(e.target));
})();
