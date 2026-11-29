(() => {
    'use strict';

    if (window.appMotionLoaded) {
        return;
    }

    window.appMotionLoaded = true;

    const motionQuery = window.matchMedia('(prefers-reduced-motion: reduce)');
    const motionAllowed = !motionQuery.matches;

    const configureChartMotion = () => {
        if (!window.Chart || !window.Chart.defaults) {
            return;
        }

        window.Chart.defaults.animation = motionAllowed ? { duration: 800 } : false;
    };

    const reveal = (element) => {
        window.requestAnimationFrame(() => {
            window.requestAnimationFrame(() => {
                element.classList.add('app-motion-revealed');
            });
        });
    };

    const revealLogin = () => {
        const loginCard = document.querySelector('.auth-form-wrap');

        if (!loginCard) {
            return;
        }

        loginCard.classList.add('app-motion-login');
        reveal(loginCard);
    };

    const revealDashboard = () => {
        const dashboard = document.querySelector('.app-dashboard-page');

        if (!dashboard) {
            return;
        }

        const targets = dashboard.querySelectorAll(
            '.app-dashboard-heading, .app-dashboard-summary, .app-dashboard-section',
        );

        targets.forEach((target) => {
            target.classList.add('app-motion-dashboard');
        });

        if (!('IntersectionObserver' in window)) {
            targets.forEach(reveal);
            return;
        }

        const observer = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (!entry.isIntersecting) {
                    return;
                }

                reveal(entry.target);
                observer.unobserve(entry.target);
            });
        }, { threshold: 0.08 });

        targets.forEach((target) => {
            observer.observe(target);
        });
    };

    const revealOwnerPages = () => {
        const ownerPage = document.querySelector('main.app-owner-page');

        if (!ownerPage) {
            return;
        }

        const targets = ownerPage.querySelectorAll([
            '.app-page-heading',
            '.app-menu-controls',
            '.app-form-card',
            '.app-list-card',
            '.app-menu-list',
        ].join(', '));

        targets.forEach((target, index) => {
            const delay = Math.min(index, 3) * 60;

            target.classList.add('app-motion-owner');
            window.setTimeout(() => {
                reveal(target);
            }, delay);
        });
    };

    const revealFlashMessages = () => {
        const selector = [
            '.app-message',
            '.app-alert',
            '.app-auth-error',
            '.app-trends-message',
            '.app-trends-warning',
        ].join(', ');
        const messages = document.querySelectorAll(selector);

        messages.forEach((message) => {
            if (message.closest('.app-sales-page, .app-id-page, .app-id-flow-page')) {
                return;
            }

            message.classList.add('app-motion-flash');
            reveal(message);
        });
    };

    const getCountUpData = (text) => {
        const match = text.match(/^([^0-9]*)([0-9][0-9,.]*)(.*)$/);

        if (!match) {
            return null;
        }

        const numeric = Number(match[2].replace(/,/g, ''));

        if (!Number.isFinite(numeric)) {
            return null;
        }

        return {
            decimalPlaces: (match[2].split('.')[1] || '').length,
            prefix: match[1],
            suffix: match[3],
            value: numeric,
        };
    };

    const countUpKpis = () => {
        const values = document.querySelectorAll(
            '.app-dashboard-card strong:not(.app-dashboard-product-name)',
        );

        values.forEach((element) => {
            const original = element.textContent;
            const countData = getCountUpData(original);

            if (!countData) {
                return;
            }

            const formatter = new Intl.NumberFormat('en-US', {
                maximumFractionDigits: countData.decimalPlaces,
                minimumFractionDigits: countData.decimalPlaces,
            });
            const startTime = performance.now();
            const duration = 600;

            const update = (time) => {
                const progress = Math.min((time - startTime) / duration, 1);
                const currentValue = countData.value * progress;
                const formatted = formatter.format(currentValue);

                element.textContent = `${countData.prefix}${formatted}${countData.suffix}`;

                if (progress < 1) {
                    window.requestAnimationFrame(update);
                    return;
                }

                element.textContent = original;
            };

            window.requestAnimationFrame(update);
        });
    };

    const initCheckoutSheet = () => {
        const summary = document.querySelector('aside.app-sales-summary');
        const saleItems = document.querySelector('#sale-items');
        const saleTotal = document.querySelector('#sale-total');

        if (!summary || !saleItems || !saleTotal) {
            return;
        }

        const toggle = document.createElement('button');
        const toggleLabel = document.createElement('span');
        const toggleTotal = document.createElement('span');

        toggle.type = 'button';
        toggle.className = 'app-cart-toggle';
        toggle.setAttribute('aria-controls', 'sale-form');
        toggle.setAttribute('aria-expanded', 'false');
        toggle.append(toggleLabel, toggleTotal);
        summary.insertBefore(toggle, summary.firstChild);

        const getItemCount = () => Array.from(
            saleItems.querySelectorAll('output'),
        ).reduce((count, output) => count + (Number(output.textContent) || 0), 0);

        const updateToggle = () => {
            const itemCount = getItemCount();

            if (itemCount === 0) {
                summary.classList.remove('app-cart-open');
            }

            const isOpen = summary.classList.contains('app-cart-open');

            toggle.disabled = itemCount === 0;
            toggle.setAttribute(
                'aria-expanded',
                String(itemCount > 0 && isOpen),
            );
            toggleLabel.textContent = `${isOpen ? 'Hide order' : 'Check out'} (${itemCount})`;
            toggleTotal.textContent = saleTotal.textContent;
        };

        toggle.addEventListener('click', () => {
            summary.classList.toggle('app-cart-open');
            updateToggle();
        });

        document.addEventListener('keydown', (event) => {
            if (event.key !== 'Escape') {
                return;
            }

            summary.classList.remove('app-cart-open');
            updateToggle();
        });

        const observer = new MutationObserver(updateToggle);
        const observerOptions = {
            characterData: true,
            childList: true,
            subtree: true,
        };

        observer.observe(saleItems, observerOptions);
        observer.observe(saleTotal, observerOptions);
        updateToggle();
    };

    const initialiseMotion = () => {
        document.documentElement.classList.add('app-motion-ready');

        initCheckoutSheet();

        if (!motionAllowed) {
            return;
        }

        revealLogin();
        revealDashboard();
        revealOwnerPages();
        revealFlashMessages();
        countUpKpis();
    };

    configureChartMotion();

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialiseMotion, { once: true });
    } else {
        initialiseMotion();
    }
})();
