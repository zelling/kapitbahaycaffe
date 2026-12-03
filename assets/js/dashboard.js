(() => {
    'use strict';

    const productCanvas = document.getElementById('product-chart');
    const ingredientCanvas = document.getElementById('ingredient-chart');
    const charts = new Map();
    const TOP_N = 10;

    const selectTopItems = (items, key) => items
        .filter((item) => Number(item[key]) > 0)
        .sort((left, right) => {
            const valueOrder = Number(right[key]) - Number(left[key]);
            return valueOrder || String(left.name).localeCompare(String(right.name));
        })
        .slice(0, TOP_N);

    if (!productCanvas || !ingredientCanvas || !window.Chart) {
        return;
    }

    const styles = getComputedStyle(document.documentElement);
    const ink = styles.getPropertyValue('--ink').trim() || '#283b32';
    const sage = styles.getPropertyValue('--sage').trim() || '#dce5d4';
    const terra = styles.getPropertyValue('--terra').trim()
        || styles.getPropertyValue('--terracotta').trim()
        || '#bf684c';
    const query = new URLSearchParams(window.location.search);

    if (!query.has('range')) {
        query.set('range', '30days');
    }

    const showMessage = (id, message) => {
        const element = document.getElementById(id);
        if (!element) {
            return;
        }

        element.textContent = message;
        element.hidden = false;
    };

    const makeBarChart = (canvas, labels, values, color, datasetLabel, tooltipLabel) => {
        const existingChart = charts.get(canvas.id);
        if (existingChart) {
            existingChart.destroy();
            charts.delete(canvas.id);
        }

        if (labels.length === 0 || values.every((value) => value === 0)) {
            return false;
        }

        const chart = new Chart(canvas, {
            type: 'bar',
            data: {
                labels,
                datasets: [{
                    label: datasetLabel,
                    data: values,
                    backgroundColor: color,
                    borderColor: color,
                    borderWidth: 0,
                    borderRadius: 4,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                indexAxis: 'y',
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: tooltipLabel,
                        },
                    },
                },
                scales: {
                    x: {
                        beginAtZero: true,
                        ticks: { color: ink, precision: 0 },
                        grid: { color: sage },
                    },
                    y: {
                        ticks: { color: ink },
                        grid: { display: false },
                    },
                },
            },
        });
        charts.set(canvas.id, chart);

        return true;
    };

    const loadCharts = async () => {
        try {
            const response = await fetch(`api.php?${query.toString()}`, {
                headers: { Accept: 'application/json' },
            });
            const data = await response.json();

            if (!response.ok || data.error) {
                throw new Error(data.error || 'The analytics request failed.');
            }

            const topProducts = selectTopItems(data.products.items, 'units');
            const productDrawn = makeBarChart(
                productCanvas,
                topProducts.map((item) => item.name),
                topProducts.map((item) => item.units),
                terra,
                'Units sold',
                (context) => `${context.label}: ${context.parsed.x} sold`,
            );
            if (!productDrawn) {
                showMessage('product-chart-message', 'No sales were recorded for this range.');
            }

            const topIngredients = selectTopItems(
                data.ingredients.usage,
                'total_usage',
            );
            const ingredientDrawn = makeBarChart(
                ingredientCanvas,
                topIngredients.map((item) => `${item.name} (${item.unit})`),
                topIngredients.map((item) => item.total_usage),
                terra,
                'Ingredient usage',
                (context) => {
                    const item = topIngredients[context.dataIndex];
                    return `${item.name}: ${context.parsed.x} ${item.unit}`;
                },
            );
            if (!ingredientDrawn) {
                showMessage('ingredient-chart-message', 'No ingredient usage was recorded for this range.');
            }
        } catch (error) {
            showMessage('product-chart-message', 'Charts could not be loaded right now.');
            showMessage('ingredient-chart-message', 'Charts could not be loaded right now.');
        }
    };

    loadCharts();
})();
