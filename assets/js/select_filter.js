(() => {
    'use strict';

    let comboSequence = 0;
    const combos = new Set();

    const selectedLabel = (combo) => {
        const option = combo.select.options[combo.select.selectedIndex];
        return option ? (option.textContent || '').trim() : '';
    };

    const setActive = (combo, activeItem) => {
        combo.items.forEach((item) => {
            const active = item === activeItem;
            item.element.classList.toggle('app-combo-active', active);
            const selected = item.entry.value === combo.select.value;
            item.element.setAttribute('aria-selected', String(selected));
        });
        combo.activeItem = activeItem;
        if (activeItem) {
            combo.input.setAttribute('aria-activedescendant', activeItem.element.id);
            activeItem.element.scrollIntoView({ block: 'nearest' });
        } else {
            combo.input.removeAttribute('aria-activedescendant');
        }
    };

    const closeCombo = (combo) => {
        combo.list.hidden = true;
        combo.input.setAttribute('aria-expanded', 'false');
        setActive(combo, null);
        combo.input.value = selectedLabel(combo);
    };

    const filterItems = (combo, value) => {
        const term = value.trim().toLowerCase();
        combo.items.forEach((item) => {
            item.element.hidden = !item.entry.label.toLowerCase().includes(term);
        });
        setActive(combo, null);
    };

    const openCombo = (combo) => {
        if (!combo.list.hidden) {
            return;
        }
        combo.list.hidden = false;
        combo.input.setAttribute('aria-expanded', 'true');
        combo.input.value = selectedLabel(combo);
        filterItems(combo, '');
        combo.input.select();
    };

    const chooseItem = (combo, entry) => {
        combo.select.value = entry.value;
        combo.select.dispatchEvent(new Event('change', { bubbles: true }));
        closeCombo(combo);
    };

    const moveActive = (combo, direction) => {
        const visibleItems = combo.items.filter((item) => !item.element.hidden);
        if (visibleItems.length === 0) {
            setActive(combo, null);
            return;
        }
        const currentIndex = visibleItems.indexOf(combo.activeItem);
        let nextIndex = currentIndex + direction;
        if (currentIndex < 0) {
            nextIndex = direction > 0 ? 0 : visibleItems.length - 1;
        } else {
            nextIndex = Math.max(0, Math.min(nextIndex, visibleItems.length - 1));
        }
        setActive(combo, visibleItems[nextIndex]);
    };

    const buildCombo = (select) => {
        const parent = select.parentElement;
        if (!parent) {
            return;
        }
        const entries = Array.from(select.options).map((option) => ({
            value: option.value,
            label: (option.textContent || '').trim(),
        }));
        const wrapper = document.createElement('div');
        const input = document.createElement('input');
        const list = document.createElement('ul');
        wrapper.className = 'app-combo';
        input.className = 'app-combo-input';
        input.type = 'text';
        input.autocomplete = 'off';
        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-expanded', 'false');
        list.className = 'app-combo-list';
        list.id = `app-combo-list-${comboSequence++}`;
        list.setAttribute('role', 'listbox');
        list.hidden = true;
        input.setAttribute('aria-controls', list.id);
        const combo = {
            select,
            wrapper,
            input,
            list,
            items: [],
            activeItem: null,
        };
        entries.forEach((entry, index) => {
            const item = document.createElement('li');
            item.className = 'app-combo-item';
            item.id = `${list.id}-option-${index}`;
            item.setAttribute('role', 'option');
            item.setAttribute('aria-selected', String(entry.value === select.value));
            item.textContent = entry.label;
            // Keep focus on the input while the option click is handled.
            item.addEventListener('mousedown', (event) => event.preventDefault());
            // Apply the clicked native option.
            item.addEventListener('click', (event) => {
                // Stop the surrounding label from re-clicking the input.
                event.preventDefault();
                chooseItem(combo, entry);
            });
            list.appendChild(item);
            combo.items.push({ entry, element: item });
        });
        wrapper.append(input, list);
        parent.insertBefore(wrapper, select);
        select.classList.add('app-combo-native');
        select.setAttribute('tabindex', '-1');
        input.value = selectedLabel(combo);
        combos.add(combo);

        // Open the list when the combobox receives focus or a click.
        input.addEventListener('focus', () => openCombo(combo));
        input.addEventListener('click', () => openCombo(combo));
        input.addEventListener('blur', () => closeCombo(combo));
        // Filter visible options as the user types.
        input.addEventListener('input', () => {
            if (combo.list.hidden) {
                openCombo(combo);
            }
            filterItems(combo, input.value);
        });
        // Keep keyboard selection within the combobox.
        input.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') {
                event.preventDefault();
                if (combo.activeItem && !combo.list.hidden) {
                    chooseItem(combo, combo.activeItem.entry);
                }
                return;
            }
            if (event.key === 'Escape' && !combo.list.hidden) {
                event.preventDefault();
                event.stopPropagation();
                closeCombo(combo);
                return;
            }
            if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') {
                return;
            }
            event.preventDefault();
            openCombo(combo);
            moveActive(combo, event.key === 'ArrowDown' ? 1 : -1);
        });
    };

    const initialize = () => {
        document.querySelectorAll('select[data-combo]').forEach(buildCombo);
                const syncAll = () => combos.forEach((combo) => {
            if (combo.list.hidden) {
                combo.input.value = selectedLabel(combo);
            }
        });
        document.querySelectorAll('dialog').forEach((dialog) => {
            new MutationObserver(syncAll)
                .observe(dialog, { attributes: true, attributeFilter: ['open'] });
        });
        const recipeRows = document.querySelector('[data-recipe-rows]');
        if (recipeRows) {
            const observer = new MutationObserver((mutations) => {
                mutations.forEach((mutation) => {
                    mutation.addedNodes.forEach((node) => {
                        if (!(node instanceof Element)
                            || !node.matches('.app-recipe-row')) {
                            return;
                        }
                        node.querySelectorAll('.app-combo').forEach((combo) => {
                            combo.remove();
                        });
                        node.querySelectorAll('select[data-combo]').forEach((select) => {
                            select.classList.remove('app-combo-native');
                            select.removeAttribute('tabindex');
                            if (select.options[0]) {
                                select.value = select.options[0].value;
                            }
                            buildCombo(select);
                        });
                    });
                });
            });
            observer.observe(recipeRows, { childList: true });
        }
    };

    // Close open lists when a click lands outside their wrapper.
    document.addEventListener('click', (event) => {
        const target = event.target;
        if (!(target instanceof Node)) {
            return;
        }
        combos.forEach((combo) => {
            if (!combo.wrapper.contains(target)) {
                closeCombo(combo);
            }
        });
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialize, { once: true });
    } else {
        initialize();
    }
})();

