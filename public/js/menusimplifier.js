(function () {
    'use strict';

    function init() {
        const root = document.getElementById('menusimplifier-settings');
        if (!root) {
            return;
        }

        const searchInput = root.querySelector('[data-ms-group-search]');
        if (searchInput) {
            const groupItems = Array.from(root.querySelectorAll('[data-ms-group-item]'));
            searchInput.addEventListener('input', function () {
                const term = searchInput.value.trim().toLowerCase();
                groupItems.forEach(function (item) {
                    const name = item.getAttribute('data-group-name') || '';
                    item.classList.toggle('d-none', term !== '' && !name.includes(term));
                });
            });
        }

        const form = root.querySelector('[data-ms-form]');
        if (!form) {
            return;
        }

        const actionInput = form.querySelector('[data-ms-action]');
        const enabledToggle = form.querySelector('[data-ms-enabled]');
        const sectionsGrid = form.querySelector('[data-ms-sections-grid]');
        const sectionCards = Array.from(form.querySelectorAll('[data-ms-section]'));

        function syncSectionCard(card) {
            const master = card.querySelector('[data-ms-section-toggle]');
            const items = Array.from(card.querySelectorAll('[data-ms-item-toggle]'));
            const counter = card.querySelector('[data-ms-section-count]');
            const checkedCount = items.filter(function (cb) {
                return cb.checked;
            }).length;

            if (counter) {
                counter.textContent = checkedCount + ' / ' + items.length;
            }
            card.classList.toggle('is-hidden-section', !master.checked || checkedCount === 0);
        }

        function syncPausedState() {
            if (sectionsGrid && enabledToggle) {
                sectionsGrid.classList.toggle('is-paused-grid', !enabledToggle.checked);
            }
        }

        sectionCards.forEach(function (card) {
            const master = card.querySelector('[data-ms-section-toggle]');
            const items = Array.from(card.querySelectorAll('[data-ms-item-toggle]'));

            if (master) {
                master.addEventListener('change', function () {
                    items.forEach(function (cb) {
                        cb.checked = master.checked;
                    });
                    syncSectionCard(card);
                });
            }

            items.forEach(function (cb) {
                cb.addEventListener('change', function () {
                    const anyChecked = items.some(function (item) {
                        return item.checked;
                    });
                    if (master) {
                        master.checked = anyChecked;
                    }
                    syncSectionCard(card);
                });
            });

            syncSectionCard(card);
        });

        if (enabledToggle) {
            enabledToggle.addEventListener('change', syncPausedState);
            syncPausedState();
        }

        const selectAllBtn = form.querySelector('[data-ms-select-all]');
        if (selectAllBtn) {
            selectAllBtn.addEventListener('click', function () {
                sectionCards.forEach(function (card) {
                    const master = card.querySelector('[data-ms-section-toggle]');
                    if (master) {
                        master.checked = true;
                    }
                    card.querySelectorAll('[data-ms-item-toggle]').forEach(function (cb) {
                        cb.checked = true;
                    });
                    syncSectionCard(card);
                });
            });
        }

        const deselectAllBtn = form.querySelector('[data-ms-deselect-all]');
        if (deselectAllBtn) {
            deselectAllBtn.addEventListener('click', function () {
                sectionCards.forEach(function (card) {
                    const master = card.querySelector('[data-ms-section-toggle]');
                    if (master) {
                        master.checked = false;
                    }
                    card.querySelectorAll('[data-ms-item-toggle]').forEach(function (cb) {
                        cb.checked = false;
                    });
                    syncSectionCard(card);
                });
            });
        }

        const resetBtn = form.querySelector('[data-ms-reset]');
        if (resetBtn && actionInput) {
            resetBtn.addEventListener('click', function () {
                if (window.confirm('¿Restablecer el menú por defecto de GLPI para este grupo?')) {
                    actionInput.value = 'reset';
                    form.submit();
                }
            });
        }

        const copyBtn = form.querySelector('[data-ms-copy]');
        const copySelect = form.querySelector('#ms-copy-source');
        if (copyBtn && copySelect && actionInput) {
            copyBtn.addEventListener('click', function () {
                if (!copySelect.value) {
                    copySelect.focus();
                    return;
                }
                actionInput.value = 'copy';
                form.submit();
            });
        }

        form.addEventListener('submit', function () {
            if (actionInput && actionInput.value === '') {
                actionInput.value = 'save';
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
