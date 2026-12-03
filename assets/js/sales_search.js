(() => {
    'use strict';

    const input = document.getElementById('sales-search');
    const grid = document.getElementById('sale-menu-grid');
    const emptyMessage = document.querySelector('.app-sales-search-empty');

    if (!input || !grid || !emptyMessage) {
        return;
    }

    const apply = () => {
        const term = input.value.trim().toLowerCase();
        const cards = grid.querySelectorAll('.product-card');

        cards.forEach((card) => {
            const heading = card.querySelector('h3');
            const paragraph = card.querySelector('p');
            const name = (heading ? heading.textContent : '').toLowerCase();
            const description = (paragraph ? paragraph.textContent : '').toLowerCase();
            const matches = term === '' || name.includes(term)
                || description.includes(term);

            if (matches) {
                card.removeAttribute('data-search-hidden');
            } else {
                card.setAttribute('data-search-hidden', 'true');
            }
        });

        const visibleCount = Array.from(cards).filter((card) => (
            !card.hasAttribute('hidden')
            && !card.hasAttribute('data-search-hidden')
        )).length;
        emptyMessage.hidden = visibleCount !== 0 || cards.length === 0;
    };

    input.addEventListener('input', apply);
    document.querySelectorAll('[data-category-filter]').forEach((button) => {
        button.addEventListener('click', apply);
    });

    apply();
})();