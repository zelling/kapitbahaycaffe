<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_login();

$page_title = 'Home';
$theme = 'staff';
require __DIR__ . '/includes/header.php';
$viewer = current_user();
?>
<main class="app-page-shell app-home-page">
    <div class="app-home-eyebrow-row">
        <p class="eyebrow">KapetBahay Café</p>
        <div class="app-status-row"><span class="app-status-badge"><?= e(ucfirst($viewer['role'])) ?> access</span></div>
    </div>
    <h1>Hello, <br> <?= e($viewer['name']) ?>.</h1>
    <!-- Keep the shared home message focused on staff-permitted sales work. -->
    <p class="app-page-intro">Your secure café workspace is ready. Record sales and keep the café day moving.</p>
    <div class="app-home-buttons">
    <a class="primary-button app-home-sale-button app-btn-primary" href="<?= e(BASE_URL) ?>/staff/sales.php">Record sale</a>
    <?php if ($viewer['role'] === 'owner'): ?>
        <!-- Analytics navigation is only available to the owner. -->
        <a class="primary-button app-home-dashboard-button app-btn-primary" href="<?= e(BASE_URL) ?>/analytics/dashboard.php">Dashboard</a>
    <?php endif; ?>
    </div>
    <div class="app-home-art" aria-hidden="true">
        <svg viewBox="0 0 200 200" fill="none" stroke="currentColor" stroke-width="2"
            stroke-linecap="round" stroke-linejoin="round">
            <path d="M48 86h88v42a30 30 0 0 1-30 30H78a30 30 0 0 1-30-30z" />
            <path d="M136 96h12a20 20 0 0 1 0 40h-12" />
            <path d="M38 170h122" />
            <path class="app-cup-steam app-cup-steam-one" d="M78 72c-12-14 12-24 0-38" />
            <path class="app-cup-steam app-cup-steam-two" d="M108 72c-12-14 12-24 0-38" />
        </svg>
    </div>
    <nav class="app-home-actions" aria-label="Quick actions">
        <a class="app-home-card" href="<?= e(BASE_URL) ?>/staff/sales.php">
            <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor"
                stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                <path d="M4 5h16v14H4z" />
                <path d="M8 9h8M8 13h5" />
            </svg>
            <span class="app-home-card-title">Record sale</span>
            <span class="app-home-card-text">Start a fresh sale.</span>
        </a>
        <?php if ($viewer['role'] === 'owner'): ?>
            <a class="app-home-card" href="<?= e(BASE_URL) ?>/owner/menu.php">
                <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor"
                    stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M5 4h14v16H5z" />
                    <path d="M8 8h8M8 12h8M8 16h5" />
                </svg>
                <span class="app-home-card-title">Menu</span>
                <span class="app-home-card-text">Manage cafe offerings.</span>
            </a>
            <a class="app-home-card" href="<?= e(BASE_URL) ?>/owner/ingredients.php">
                <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor"
                    stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 20c5-3 7-7 7-12-5 0-9 2-12 7-1 2 1 4 5 5z" />
                    <path d="M5 19c3-4 6-7 10-9" />
                </svg>
                <span class="app-home-card-title">Ingredients</span>
                <span class="app-home-card-text">Check available stock.</span>
            </a>
            <a class="app-home-card" href="<?= e(BASE_URL) ?>/owner/recipes.php">
                <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor"
                stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M7 4h10v16H7z" />
                    <path d="M9 8h6M9 12h6M9 16h4" />
                </svg>
                <span class="app-home-card-title">Recipes</span>
                <span class="app-home-card-text">Maintain recipe details.</span>
            </a>
            <a class="app-home-card" href="<?= e(BASE_URL) ?>/analytics/dashboard.php">
                <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor"
                    stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M4 19V5M4 19h16" />
                    <path d="M8 16v-4M12 16V8M16 16v-7" />
                </svg>
                <span class="app-home-card-title">Dashboard</span>
                <span class="app-home-card-text">Review cafe activity.</span>
            </a>
            <a class="app-home-card" href="<?= e(BASE_URL) ?>/trends/index.php">
                <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor"
                    stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M4 17l5-5 4 3 7-8" />
                    <path d="M15 7h5v5" />
                </svg>
                <span class="app-home-card-title">Trends</span>
                <span class="app-home-card-text">Explore sales patterns.</span>
            </a>
        <?php endif; ?>
    </nav>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
