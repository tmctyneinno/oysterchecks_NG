/*
========================================================================
   OYSTERCHECKS ADMIN · Shell interactions
   Sidebar, fullscreen and date range behaviour come from the Spark Admin
   template; confirm dialogs, row links and checklists are OysterChecks additions.
========================================================================
*/
document.addEventListener('DOMContentLoaded', function () {
    // ---------------------------------------------------------------
    // 1. Mobile sidebar toggle + backdrop overlay
    // ---------------------------------------------------------------
    const sidebar = document.querySelector('.sidebar-wrapper');
    const toggleBtn = document.querySelector('.sidebar-toggle-btn');
    const overlay = document.createElement('div');
    overlay.className = 'sidebar-overlay';
    document.body.appendChild(overlay);

    if (toggleBtn && sidebar) {
        toggleBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            sidebar.classList.toggle('show');
            overlay.classList.toggle('show', sidebar.classList.contains('show'));
        });
        overlay.addEventListener('click', function () {
            sidebar.classList.remove('show');
            overlay.classList.remove('show');
        });
    }

    // ---------------------------------------------------------------
    // 2. Desktop sidebar minimise (remembered between pages)
    // ---------------------------------------------------------------
    const desktopToggleBtn = document.querySelector('#desktop-sidebar-toggle');
    const storageKey = 'oyster.sidebarMinimized';
    const setMinimized = function (minimized) {
        document.body.classList.toggle('sidebar-minimized', minimized);
        const icon = desktopToggleBtn && desktopToggleBtn.querySelector('i');
        if (icon) icon.className = minimized ? 'bi bi-chevron-bar-right' : 'bi bi-chevron-bar-left';
    };
    try { setMinimized(localStorage.getItem(storageKey) === '1'); } catch (e) { /* storage unavailable */ }

    if (desktopToggleBtn) {
        desktopToggleBtn.addEventListener('click', function () {
            const minimized = !document.body.classList.contains('sidebar-minimized');
            setMinimized(minimized);
            try { localStorage.setItem(storageKey, minimized ? '1' : '0'); } catch (e) { /* ignore */ }
            setTimeout(function () { window.dispatchEvent(new Event('resize')); }, 300);
        });
    }

    // Keep the active menu item in view inside the scrollable sidebar.
    const activeLink = document.querySelector('.sidebar-menu-link.active');
    if (activeLink) activeLink.scrollIntoView({ block: 'nearest' });

    // ---------------------------------------------------------------
    // 3. Fullscreen toggle
    // ---------------------------------------------------------------
    const fullscreenBtn = document.querySelector('#btn-fullscreen');
    if (fullscreenBtn) {
        const updateIcon = function () {
            const icon = fullscreenBtn.querySelector('i');
            if (icon) icon.className = document.fullscreenElement ? 'bi bi-fullscreen-exit' : 'bi bi-arrows-fullscreen';
        };
        fullscreenBtn.addEventListener('click', function () {
            if (!document.fullscreenElement) {
                document.documentElement.requestFullscreen().catch(function () {});
            } else {
                document.exitFullscreen().catch(function () {});
            }
        });
        document.addEventListener('fullscreenchange', updateIcon);
    }

    // ---------------------------------------------------------------
    // 4. Confirmation dialog for any form[data-confirm]
    // ---------------------------------------------------------------
    const confirmModalEl = document.getElementById('confirmModal');
    if (confirmModalEl && window.bootstrap) {
        const confirmModal = new bootstrap.Modal(confirmModalEl);
        const messageEl = document.getElementById('confirmModalMessage');
        const button = document.getElementById('confirmModalButton');
        const icon = confirmModalEl.querySelector('.confirm-icon');
        let pendingForm = null;

        document.addEventListener('submit', function (e) {
            const form = e.target;
            if (!form.matches('form[data-confirm]') || form.dataset.confirmed === '1') return;
            e.preventDefault();
            pendingForm = form;
            messageEl.textContent = form.dataset.confirm;
            const primary = form.dataset.confirmStyle === 'primary';
            button.className = 'btn-custom ' + (primary ? 'btn-custom-primary' : 'btn-custom-danger');
            icon.classList.toggle('is-primary', primary);
            confirmModal.show();
        }, true);

        button.addEventListener('click', function () {
            if (!pendingForm) return;
            pendingForm.dataset.confirmed = '1';
            confirmModal.hide();
            pendingForm.submit();
        });
    }

    // ---------------------------------------------------------------
    // 5. Clickable table rows (ignores clicks on links, buttons, forms)
    // ---------------------------------------------------------------
    document.querySelectorAll('tr.row-link').forEach(function (row) {
        row.addEventListener('click', function (e) {
            if (e.target.closest('a, button, form, input, select, label')) return;
            window.location.href = row.dataset.href;
        });
    });

    // ---------------------------------------------------------------
    // 6. Many-to-many checklist: live filter + selected counter
    // ---------------------------------------------------------------
    document.querySelectorAll('[data-checklist]').forEach(function (box) {
        const filter = box.querySelector('[data-checklist-filter]');
        const count = box.querySelector('[data-checklist-count]');
        const items = box.querySelectorAll('.checklist-item');
        const refresh = function () {
            count.textContent = box.querySelectorAll('.checklist-item input:checked').length + ' selected';
        };
        if (filter) {
            filter.addEventListener('input', function () {
                const term = filter.value.trim().toLowerCase();
                items.forEach(function (item) {
                    item.style.display = item.dataset.label.indexOf(term) === -1 ? 'none' : '';
                });
            });
        }
        box.addEventListener('change', refresh);
    });

    // ---------------------------------------------------------------
    // 7. Re-open an action modal that came back with validation errors
    // ---------------------------------------------------------------
    const erroredModal = document.querySelector('.modal[data-open-on-load]');
    if (erroredModal && window.bootstrap) new bootstrap.Modal(erroredModal).show();

    // ---------------------------------------------------------------
    // 8. Dashboard date range (Flatpickr) reloads with ?from=&to=
    // ---------------------------------------------------------------
    const datePickerTrigger = document.querySelector('#date-picker-trigger');
    const selectedRangeText = document.querySelector('#selected-date-range');
    if (datePickerTrigger && selectedRangeText && window.flatpickr) {
        flatpickr(datePickerTrigger, {
            mode: 'range',
            dateFormat: 'Y-m-d',
            maxDate: 'today',
            defaultDate: [datePickerTrigger.dataset.from, datePickerTrigger.dataset.to],
            onClose: function (dates, str, instance) {
                if (dates.length !== 2) return;
                selectedRangeText.textContent = instance.formatDate(dates[0], 'F j, Y') + ' - ' + instance.formatDate(dates[1], 'F j, Y');
                const url = new URL(window.location.href);
                url.searchParams.set('from', instance.formatDate(dates[0], 'Y-m-d'));
                url.searchParams.set('to', instance.formatDate(dates[1], 'Y-m-d'));
                window.location.href = url.toString();
            }
        });
    }

    // ---------------------------------------------------------------
    // 9. Auto-dismiss success flash messages
    // ---------------------------------------------------------------
    document.querySelectorAll('.flash-message.alert-custom-success').forEach(function (el) {
        setTimeout(function () {
            el.style.transition = 'opacity .4s ease';
            el.style.opacity = '0';
            setTimeout(function () { el.remove(); }, 400);
        }, 6000);
    });
});
