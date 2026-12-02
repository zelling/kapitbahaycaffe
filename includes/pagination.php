<?php
declare(strict_types=1);

if (!defined('PAGE_SIZE')) {
    define('PAGE_SIZE', 12);
}

function app_page_number(int $total, int $perPage): int
{
    if ($perPage < 1) {
        return 1;
    }

    $pages = max(1, (int) ceil($total / $perPage));
    $page = (int) ($_GET['page'] ?? 1);

    return max(1, min($page, $pages));
}

function app_render_pagination(int $page, int $pages, array $keep): void
{
    if ($pages <= 1) {
        return;
    }

    $urlFor = static function (int $target) use ($keep): string {
        $params = $keep;
        $params['page'] = $target;

        return '?' . e(http_build_query($params));
    };

    $numbers = array_unique([1, $pages, $page - 1, $page, $page + 1]);
    $numbers = array_filter(
        $numbers,
        static fn (int $number): bool => $number >= 1 && $number <= $pages
    );
    sort($numbers);

    echo '<nav class="app-pagination" aria-label="Pagination">';
    if ($page === 1) {
        echo '<span class="app-pagination-disabled">' . e('Previous') . '</span>';
    } else {
        echo '<a class="app-pagination-link" href="' . $urlFor($page - 1) . '">';
        echo e('Previous') . '</a>';
    }

    $previous = 0;
    foreach ($numbers as $number) {
        if ($number > $previous + 1) {
            echo '<span class="app-pagination-disabled">' . e('...') . '</span>';
        }

        if ($number === $page) {
            echo '<span class="app-pagination-current" aria-current="page">';
            echo e((string) $number) . '</span>';
        } else {
            echo '<a class="app-pagination-link" href="' . $urlFor($number) . '">';
            echo e((string) $number) . '</a>';
        }

        $previous = $number;
    }

    if ($page === $pages) {
        echo '<span class="app-pagination-disabled">' . e('Next') . '</span>';
    } else {
        echo '<a class="app-pagination-link" href="' . $urlFor($page + 1) . '">';
        echo e('Next') . '</a>';
    }
    echo '</nav>';
}
