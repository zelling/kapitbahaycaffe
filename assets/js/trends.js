(() => {
    'use strict';

    const root = document.getElementById('app-trends');
    if (!root) {
        return;
    }

    const apiUrl = root.dataset.apiUrl || '';
    const csrfToken = root.dataset.csrf || '';
    const geminiEnabled = root.dataset.gemini === '1';
    const mode = root.dataset.mode || 'week';
    const anchor = root.dataset.anchor || '';
    const status = document.getElementById('app-trends-status');
    const progress = document.getElementById('app-trends-progress');
    const noData = document.getElementById('app-trends-nodata');
    const chartInstances = new Map();
    const sortGroup = document.getElementById('app-trends-sort');
    let trendSort = 'default';
    let trendItems = [];

    const text = (value) => typeof value === 'string' ? value : '';
    const number = (value) => Number.isFinite(Number(value)) ? Number(value) : 0;

    const setText = (element, value) => {
        if (element) {
            element.textContent = value;
        }
    };

    const showUnavailable = () => {
        setText(status, 'Trends are unavailable right now.');
    };

    const chart = (canvasId, type, data, options = {}) => {
        const canvas = document.getElementById(canvasId);
        if (!canvas || !window.Chart) {
            return;
        }
        const existing = chartInstances.get(canvasId);
        if (existing) {
            existing.destroy();
        }
        chartInstances.set(canvasId, new window.Chart(canvas, {
            type,
            data,
            options: {
                responsive: true,
                maintainAspectRatio: false,
                ...options,
            },
        }));
    };

    const formatChange = (value) => {
        if (value === null || value === undefined || !Number.isFinite(Number(value))) {
            return '-';
        }
        return `${Number(value).toFixed(1)}%`;
    };

    const formatTrend = (value) => {
        const labels = {
            rising: 'Rising',
            falling: 'Falling',
            steady: 'Steady',
            not_enough_data: 'Not enough data',
        };
        return labels[text(value)] || 'Not enough data';
    };

    const sortedItems = (items, mode) => {
        const copy = items.slice();
        if (mode === 'default') {
            return copy;
        }

        return copy.sort((left, right) => {
            const leftValue = left.percent_change === null
                ? NaN
                : Number(left.percent_change);
            const rightValue = right.percent_change === null
                ? NaN
                : Number(right.percent_change);
            const leftValid = Number.isFinite(leftValue);
            const rightValid = Number.isFinite(rightValue);

            if (leftValid !== rightValid) {
                return leftValid ? -1 : 1;
            }
            if (!leftValid) {
                return String(left.name).localeCompare(String(right.name));
            }

            const change = mode === 'rising'
                ? rightValue - leftValue
                : leftValue - rightValue;
            return change || String(left.name).localeCompare(String(right.name));
        });
    };

    const renderTable = (items) => {
        const table = document.getElementById('app-trends-table');
        const body = table ? table.querySelector('tbody') : null;
        if (!body) {
            return;
        }
        body.replaceChildren();
        items.forEach((item) => {
            const row = document.createElement('tr');
            const cells = [
                text(item.name),
                String(number(item.units)),
                String(number(item.previous_units)),
                formatChange(item.percent_change),
                formatTrend(item.status),
            ];
            cells.forEach((value) => {
                const cell = document.createElement('td');
                cell.textContent = value;
                row.appendChild(cell);
            });
            body.appendChild(row);
        });
    };

    if (sortGroup) {
        sortGroup.addEventListener('click', (event) => {
            const button = event.target instanceof Element
                ? event.target.closest('[data-trend-sort]')
                : null;
            if (!button || !sortGroup.contains(button)) {
                return;
            }

            const mode = button.getAttribute('data-trend-sort');
            if (!['default', 'rising', 'falling'].includes(mode)) {
                return;
            }
            trendSort = mode;
            sortGroup.querySelectorAll('[data-trend-sort]').forEach((control) => {
                const active = control.getAttribute('data-trend-sort') === trendSort;
                control.classList.toggle('app-dashboard-filter-current', active);
                control.setAttribute('aria-pressed', String(active));
            });
            renderTable(sortedItems(trendItems, trendSort));
        });
    }

    const renderExpected = (range) => {
        const section = document.getElementById('app-trends-expected');
        const paragraph = section ? section.querySelector('p') : null;
        if (!section || !paragraph) {
            return;
        }
        const label = text(range.label);
        if (range.available) {
            const message = `Expected range: ${number(range.low)} to ${number(range.high)} units (average ${number(range.average)}).`;
            paragraph.textContent = label === '' ? message : `${message} ${label}`;
        } else {
            paragraph.textContent = label === '' ? 'Not enough past data.' : `Not enough past data. ${label}`;
        }
        section.hidden = false;
    };

    const renderCharts = (trends) => {
        const daily = Array.isArray(trends.daily) ? trends.daily : [];
        const items = Array.isArray(trends.items) ? trends.items : [];
        const ingredients = Array.isArray(trends.ingredients) ? trends.ingredients : [];
        const weekdayAverages = Array.isArray(trends.weekday_averages) ? trends.weekday_averages : [];

        const dailyDatasets = [
            {
                label: 'Units',
                data: daily.map((day) => number(day.units)),
                borderColor: '#bf684c',
                backgroundColor: '#bf684c',
                tension: 0.25,
            },
            {
                label: '7-day moving average',
                data: daily.map((day) => number(day.moving_average)),
                borderColor: '#283b32',
                borderWidth: 2,
                borderDash: [5, 4],
                tension: 0.25,
            },
        ];
        if (trends.enough_data) {
            dailyDatasets.push({
                label: 'Previous period',
                data: daily.map((day) => day.previous_units),
                borderColor: '#a9b99f',
                borderWidth: 2,
                tension: 0.25,
                pointRadius: 0,
            });
        }

        chart('app-chart-daily', 'line', {
            labels: daily.map((day) => text(day.date)),
            datasets: dailyDatasets,
        });

        const topChanges = (changes) => [
            ...changes.filter((item) => item.change > 0)
                .sort((left, right) => right.change - left.change
                    || left.name.localeCompare(right.name))
                .slice(0, 5),
            ...changes.filter((item) => item.change < 0)
                .sort((left, right) => left.change - right.change
                    || left.name.localeCompare(right.name))
                .slice(0, 5),
        ];
        const itemChanges = trends.enough_data
            ? items.map((item) => ({
                name: text(item.name),
                now: number(item.units),
                before: number(item.previous_units),
                change: number(item.units) - number(item.previous_units),
            }))
            : [];
        const changedItems = topChanges(itemChanges);

        chart('app-chart-items', 'bar', {
            labels: changedItems.map((item) => {
                const sign = item.change > 0 ? '+' : '';
                return `${item.name} (${sign}${item.change})`;
            }),
            datasets: [{
                label: 'Change in units',
                data: changedItems.map((item) => item.change),
                backgroundColor: changedItems.map((item) => (
                    item.change > 0 ? '#283b32' : '#bf684c'
                )),
                borderWidth: 0,
                borderRadius: 4,
            }],
        }, {
            indexAxis: 'y',
            scales: {
                x: { title: { display: true, text: 'Change in units' } },
            },
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        afterLabel: (context) => {
                            const item = changedItems[context.dataIndex];
                            return `Now ${item.now}, before ${item.before}`;
                        },
                    },
                },
            },
        });

        const ingredientChanges = trends.enough_data
            ? ingredients
                .filter((ingredient) => ingredient.percent_change !== null)
                .map((ingredient) => ({
                    name: text(ingredient.name),
                    unit: text(ingredient.unit),
                    now: number(ingredient.total_usage),
                    before: number(ingredient.previous_total_usage),
                    change: number(ingredient.percent_change),
                }))
            : [];
        const changedIngredients = topChanges(ingredientChanges);

        chart('app-chart-ingredients', 'bar', {
            labels: changedIngredients.map((ingredient) => {
                const rounded = Math.round(ingredient.change).toLocaleString('en-US');
                const sign = ingredient.change > 0 ? '+' : '';
                return `${ingredient.name} (${sign}${rounded}%)`;
            }),
            datasets: [{
                label: 'Change (%)',
                data: changedIngredients.map((ingredient) => ingredient.change),
                backgroundColor: changedIngredients.map((ingredient) => (
                    ingredient.change > 0 ? '#283b32' : '#bf684c'
                )),
                borderWidth: 0,
                borderRadius: 4,
            }],
        }, {
            indexAxis: 'y',
            scales: {
                x: {
                    title: {
                        display: true,
                        text: 'Change vs previous period (%)',
                    },
                },
            },
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        afterLabel: (context) => {
                            const ingredient = changedIngredients[context.dataIndex];
                            return `Now ${ingredient.now} ${ingredient.unit}, before `
                                + `${ingredient.before} ${ingredient.unit}`;
                        },
                    },
                },
            },
        });

        chart('app-chart-weekday', 'bar', {
            labels: weekdayAverages.map((day) => text(day.day)),
            datasets: [{
                label: 'Average units',
                data: weekdayAverages.map((day) => number(day.average_units)),
                backgroundColor: '#bf684c',
                borderColor: '#283b32',
                borderWidth: 0,
                borderRadius: 4,
            }],
        });
    };

    const renderTrends = (trends) => {
        const period = trends && typeof trends.period === 'object' ? trends.period : {};
        const items = Array.isArray(trends.items) ? trends.items : [];
        const expectedRange = trends && typeof trends.expected_range === 'object' ? trends.expected_range : {};
        setText(status, text(period.label));
        setText(progress, 'This period is not finished, so totals are lower than a full period.');
        progress.hidden = !period.in_progress;
        setText(noData, 'Not enough data to compare with the previous period yet.');
        noData.hidden = Boolean(trends.enough_data);
        trendItems = items;
        renderTable(sortedItems(trendItems, trendSort));
        renderExpected(expectedRange);
        renderCharts(trends);
    };

    const renderInsights = (result) => {
        const output = document.getElementById('app-insights-output');
        if (!output) {
            return;
        }
        output.replaceChildren();
        if (!result.ok || !result.summary || !Array.isArray(result.summary.observations)) {
            output.textContent = text(result.message) || 'Insights are unavailable right now.';
            return;
        }
        result.summary.observations.forEach((observation) => {
            const heading = document.createElement('h4');
            const detail = document.createElement('p');
            heading.textContent = text(observation.title);
            detail.textContent = text(observation.detail);
            output.appendChild(heading);
            output.appendChild(detail);
        });
        const caution = document.createElement('p');
        caution.textContent = text(result.summary.caution);
        output.appendChild(caution);
        const metadata = document.createElement('p');
        metadata.textContent = `Model: ${text(result.model)} | Generated: ${text(result.created_at)}`;
        output.appendChild(metadata);
    };

    const attachInsights = () => {
        const button = document.getElementById('app-insights-button');
        if (!button || !geminiEnabled) {
            return;
        }
        button.addEventListener('click', async () => {
            const output = document.getElementById('app-insights-output');
            button.disabled = true;
            setText(output, 'Generating...');
            try {
                const form = new URLSearchParams({
                    action: 'insights',
                    csrf_token: csrfToken,
                    mode,
                    anchor,
                });
                const response = await fetch(apiUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
                    body: form.toString(),
                });
                if (!response.ok) {
                    throw new Error('Insight request failed.');
                }
                renderInsights(await response.json());
            } catch (error) {
                setText(output, 'Insights are unavailable right now.');
            } finally {
                button.disabled = false;
            }
        });
    };

    const loadTrends = async () => {
        try {
            const url = new URL(apiUrl, window.location.origin);
            url.searchParams.set('mode', mode);
            url.searchParams.set('anchor', anchor);
            const response = await fetch(url.toString(), { credentials: 'same-origin' });
            if (!response.ok) {
                throw new Error('Trend request failed.');
            }
            const payload = await response.json();
            if (!payload || !payload.trends) {
                throw new Error('Invalid trend response.');
            }
            renderTrends(payload.trends);
        } catch (error) {
            showUnavailable();
        }
    };

    attachInsights();
    loadTrends();
})();
