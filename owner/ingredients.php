<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/pagination.php';
require_once __DIR__ . '/../includes/analytics.php';
require_role('owner');

// Store a success message and return to the ingredient list.
function ingredient_go(string $message, array $query = []): never
{
    $_SESSION['flash'] = $message;
    $location = '/owner/ingredients.php';
    if ($query !== []) {
        $location .= '?' . http_build_query($query);
    }
    redirect($location);
}

// Build a URL query from the validated ingredient list state.
function ingredient_list_query(string $q, bool $archived, int $page): string
{
    $query = [];
    $q = substr(trim($q), 0, 100);
    if ($archived) {
        $query['archived'] = 1;
    }
    if ($q !== '') {
        $query['q'] = $q;
    }
    if ($page > 1) {
        $query['page'] = max(2, $page);
    }

    return http_build_query($query);
}

// Handle ingredient creation, editing, archiving, and restoration before output.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        http_response_code(400);
        exit('Invalid request.');
    }

    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    $returnArchived = ($_POST['return_archived'] ?? '') === '1';
    $returnPage = (int) ($_POST['return_page'] ?? 0);
    $returnQ = trim((string) ($_POST['return_q'] ?? ''));
    $returnQ = substr($returnQ, 0, 100);

    // Archive or restore: cast the flag to int so MySQL never receives ''.
    if (in_array($action, ['archive', 'restore'], true)) {
        $statement = $pdo->prepare('UPDATE ingredients SET is_archived = :archived WHERE id = :id');
        $statement->execute(['archived' => (int) ($action === 'archive'), 'id' => $id]);
        $returnQuery = [];
        if ($returnArchived) {
            $returnQuery['archived'] = 1;
        }
        if ($returnPage >= 2) {
            $returnQuery['page'] = $returnPage;
        }
        if ($returnQ !== '') {
            $returnQuery['q'] = $returnQ;
        }
        ingredient_go(
            $action === 'archive' ? 'Ingredient archived.' : 'Ingredient restored.',
            $returnQuery
        );
    }

    // Only add and edit are valid from here on.
    if (!in_array($action, ['add', 'edit'], true)) {
        http_response_code(400);
        exit('Invalid request.');
    }

    $returnListQuery = '';
    if ($action === 'edit') {
        $returnListQuery = ingredient_list_query(
            (string) ($_POST['return_q'] ?? ''),
            ($_POST['return_archived'] ?? '') === '1',
            max(1, (int) ($_POST['return_page'] ?? 1))
        );
    }

    // Validate the form fields.
    $name = trim((string) ($_POST['name'] ?? ''));
    $unit = trim((string) ($_POST['unit'] ?? ''));
    $stock = filter_var($_POST['stock_qty'] ?? null, FILTER_VALIDATE_FLOAT);
    $minimum = filter_var($_POST['min_stock_level'] ?? null, FILTER_VALIDATE_FLOAT);
    if ($name === '' || $unit === '' || $stock === false || $minimum === false || $stock < 0 || $minimum < 0) {
        $_SESSION['form_error'] = 'Enter a name and unit, with stock and minimum levels of zero or more.';
        $queryString = $returnListQuery;
        if ($id > 0) {
            $queryString .= ($queryString !== '' ? '&' : '') . 'edit=' . $id;
        }
        redirect('/owner/ingredients.php' . ($queryString !== '' ? '?' . $queryString : ''));
    }

    // Reject a name that another ingredient already uses.
    $statement = $pdo->prepare('SELECT id FROM ingredients WHERE name = :name AND id != :id');
    $statement->execute(['name' => $name, 'id' => $id]);
    if ($statement->fetch()) {
        $_SESSION['form_error'] = 'An ingredient with that name already exists.';
        $queryString = $returnListQuery;
        if ($id > 0) {
            $queryString .= ($queryString !== '' ? '&' : '') . 'edit=' . $id;
        }
        redirect('/owner/ingredients.php' . ($queryString !== '' ? '?' . $queryString : ''));
    }

    // Values shared by add and edit.
    $values = ['name' => $name, 'unit' => $unit, 'stock' => $stock, 'minimum' => $minimum];

    // Edit: update the row; reset the stock timestamp only if the quantity changed.
    if ($action === 'edit' && $id) {
        $statement = $pdo->prepare('SELECT stock_qty FROM ingredients WHERE id = :id');
        $statement->execute(['id' => $id]);
        $current = $statement->fetch();
        $stock_changed = !$current || (float) $current['stock_qty'] !== (float) $stock;
        $timestamp_sql = $stock_changed ? ', stock_updated_at = NOW(), low_stock_notified_at = NULL' : '';

        $statement = $pdo->prepare(
            'UPDATE ingredients SET name = :name, unit = :unit, stock_qty = :stock, min_stock_level = :minimum'
            . $timestamp_sql . ' WHERE id = :id'
        );
        $statement->execute($values + ['id' => $id]);
        $_SESSION['flash'] = 'Ingredient updated.';
        redirect('/owner/ingredients.php' . ($returnListQuery !== '' ? '?' . $returnListQuery : ''));
    }

    // Add: the INSERT has no :id placeholder, so do not pass an id.
    $statement = $pdo->prepare('INSERT INTO ingredients (name, unit, stock_qty, min_stock_level) VALUES (:name, :unit, :stock, :minimum)');
    $statement->execute($values);
    ingredient_go('Ingredient added.');
}

// Load the optional edit record and requested ingredient list.
$editing = null;
if (isset($_GET['edit'])) {
    $statement = $pdo->prepare('SELECT * FROM ingredients WHERE id = :id');
    $statement->execute(['id' => (int) $_GET['edit']]);
    $editing = $statement->fetch() ?: null;
}
$archived = isset($_GET['archived']);
$q = trim((string) ($_GET['q'] ?? ''));
$q = substr($q, 0, 100);
$likeTerm = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q);
$where = $archived ? 'is_archived = 1' : 'is_archived = 0';
if ($q !== '') {
    $where .= " AND name LIKE :search_name ESCAPE '\\\\'";
}
$countStatement = $pdo->prepare('SELECT COUNT(*) FROM ingredients WHERE ' . $where);
if ($q !== '') {
    $countStatement->bindValue(':search_name', '%' . $likeTerm . '%');
}
$countStatement->execute();
$totalItems = (int) $countStatement->fetchColumn();
$page = app_page_number($totalItems, PAGE_SIZE);
$pages = max(1, (int) ceil($totalItems / PAGE_SIZE));
$offset = ($page - 1) * PAGE_SIZE;
$statement = $pdo->prepare(
    'SELECT * FROM ingredients WHERE ' . $where . ' ORDER BY name LIMIT :limit OFFSET :offset'
);
$statement->bindValue(':limit', PAGE_SIZE, PDO::PARAM_INT);
$statement->bindValue(':offset', $offset, PDO::PARAM_INT);
if ($q !== '') {
    $statement->bindValue(':search_name', '%' . $likeTerm . '%');
}
$statement->execute();
$rows = $statement->fetchAll();
$remainingById = [];
foreach (analytics_remaining_stock($pdo, []) as $remainingRow) {
    $remainingById[(int) $remainingRow['id']] = $remainingRow;
}
$archivedCount = (int) $pdo->query(
    'SELECT COUNT(*) FROM ingredients WHERE is_archived = 1'
)->fetchColumn();
$baseQuery = [];
if ($archived) {
    $baseQuery['archived'] = 1;
}
if ($q !== '') {
    $baseQuery['q'] = $q;
}
$toggleQuery = $baseQuery;
if ($archived) {
    unset($toggleQuery['archived']);
} else {
    $toggleQuery['archived'] = 1;
}
$toggleUrl = BASE_URL . '/owner/ingredients.php';
if ($toggleQuery !== []) {
    $toggleUrl .= '?' . http_build_query($toggleQuery);
}
$clearQuery = $baseQuery;
unset($clearQuery['q']);
$clearUrl = BASE_URL . '/owner/ingredients.php';
if ($clearQuery !== []) {
    $clearUrl .= '?' . http_build_query($clearQuery);
}
$paginationQuery = $baseQuery;
$listQueryString = ingredient_list_query($q, $archived, $page);
$editQueryPrefix = $listQueryString !== '' ? $listQueryString . '&' : '';
$closeUrl = BASE_URL . '/owner/ingredients.php' . ($listQueryString !== '' ? '?' . $listQueryString : '');
$page_title = 'Ingredients';
$theme = 'owner';
require __DIR__ . '/../includes/header.php';
?>
<main class="app-owner-page app-owner-ingredients">
    <nav class="app-breadcrumb" aria-label="Breadcrumb"><ol>
        <li><a href="<?= e(BASE_URL) ?>/index.php">Home</a></li>
        <li aria-current="page">Ingredients</li>
    </ol></nav>
    <div class="app-page-heading">
        <div>
            <h1><?php
                if ($archived) {
                    echo 'Archived (' . (int) $archivedCount . ')';
                } else {
                    echo 'Ingredients';
                }
            ?><span>.</span></h1>
        </div>
        <a class="app-toggle-link app-archive-button" href="<?= e($toggleUrl) ?>">
            <?= $archived ? 'Back to active' : 'Archived (' . $archivedCount . ')' ?>
        </a>
        <button class="app-btn-primary" type="button" data-modal-open="ingredient-form-modal">Add ingredient</button>
    </div>

    <?php if (!empty($_SESSION['flash'])): ?>
        <p class="app-message app-message-success"><?= e((string) $_SESSION['flash']); unset($_SESSION['flash']); ?></p>
    <?php endif; ?>

    <section class="app-admin-grid">
        <!-- Add / edit form -->
        <dialog class="app-modal" id="ingredient-form-modal" aria-labelledby="ingredient-form-modal-title"<?php if ($editing || !empty($_SESSION['form_error'])): ?> data-open-on-load data-close-href="<?= e($closeUrl) ?>"<?php endif; ?>>
        <button class="app-modal-close" type="button" aria-label="Close" data-modal-close>&times;</button>
        <form method="post" class="app-form-card app-owner-form">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="<?= $editing ? 'edit' : 'add' ?>">
            <?php if ($editing): ?>
                <input type="hidden" name="id" value="<?= (int) $editing['id'] ?>">
                <input type="hidden" name="return_q" value="<?= e($q) ?>">
                <input type="hidden" name="return_archived" value="<?= $archived ? '1' : '0' ?>">
                <input type="hidden" name="return_page" value="<?= (int) $page ?>">
            <?php endif; ?>

            <h2 id="ingredient-form-modal-title"><?= $editing ? 'Edit ingredient' : 'Add ingredient' ?></h2>

            <?php if (!empty($_SESSION['form_error'])): ?>
                <p class="app-form-error app-owner-form-error" role="alert"><?= e((string) $_SESSION['form_error']); unset($_SESSION['form_error']); ?></p>
            <?php endif; ?>

            <label class="app-field"><span>Name <span class="app-required" aria-hidden="true">*</span></span>
                <input name="name" required maxlength="150" value="<?= e($editing['name'] ?? '') ?>">
            </label>
            <label class="app-field"><span>Unit <span class="app-required" aria-hidden="true">*</span></span>
                <input name="unit" required maxlength="30" value="<?= e($editing['unit'] ?? '') ?>">
            </label>
            <label class="app-field"><span>Stock quantity <span class="app-required" aria-hidden="true">*</span></span>
                <input name="stock_qty" type="number" min="0" step="0.001" required value="<?= e($editing ? number_format(max(0, round((float) ($remainingById[(int) $editing['id']]['remaining'] ?? $editing['stock_qty']), 3)), 3, '.', '') : '') ?>">
            </label>
            <label class="app-field"><span>Minimum stock level <span class="app-required" aria-hidden="true">*</span></span>
                <input name="min_stock_level" type="number" min="0" step="0.001" required value="<?= e((string) ($editing['min_stock_level'] ?? '')) ?>">
            </label>

            <div class="app-modal-actions">
                <button class="primary-button app-btn-primary" type="submit"><?= $editing ? 'Save changes' : 'Add ingredient' ?></button>
                <button class="app-btn-secondary" type="button" data-modal-close>Cancel</button>
            </div>
        </form>
        </dialog>

        <form method="get" class="app-menu-search">
            <div class="app-menu-search-field">
                <label class="app-menu-search-label" for="ingredient-search">Search ingredients</label>
                <input class="app-menu-search-input" id="ingredient-search" name="q" type="search"
                    maxlength="100" value="<?= e($q) ?>">
            </div>
            <?php if ($archived): ?><input type="hidden" name="archived" value="1"><?php endif; ?>
            <div class="app-menu-search-actions">
                <button class="app-btn-primary" type="submit">Search</button>
                <?php if ($q !== ''): ?><a class="app-menu-search-clear" href="<?= e($clearUrl) ?>">Clear</a><?php endif; ?>
            </div>
        </form>

        <style>
            .app-owner-ingredients .app-ingredient-stock-number {
                text-align: right;
                font-variant-numeric: tabular-nums;
            }
        </style>

        <!-- Stock list -->
        <section class="app-list-card app-owner-list">
            <h2><?= $archived ? 'Archived ingredients' : 'Stock list' ?></h2>
            <div class="app-table-wrap app-table-scroll">
                <table class="app-table app-owner-table">
                    <thead>
                        <tr>
                            <th>Ingredient</th>
                            <th class="app-ingredient-stock-number">Stock</th>
                            <th class="app-ingredient-stock-number">Minimum</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $row): ?>
                            <?php
                            $ingredientId = (int) $row['id'];
                            $remainingRow = $remainingById[$ingredientId] ?? null;
                            $low = (float) $row['stock_qty'] <= (float) $row['min_stock_level'];
                            $stockValue = $remainingRow['remaining'] ?? $row['stock_qty'];
                            $stockStatus = $remainingRow['status'] ?? ($low ? 'low' : 'ok');
                            ?>
                            <tr>
                                <td><?= e($row['name']) ?><small><?= e($row['unit']) ?></small></td>
                                <td class="app-number app-ingredient-stock-number"><?= e(number_format(max(0, (float) $stockValue), 3, '.', '')) ?></td>
                                <td class="app-number app-ingredient-stock-number"><?= e(number_format((float) $row['min_stock_level'], 3, '.', '')) ?></td>
                                <td>
                                    <span class="app-status-badge app-stock-badge<?= $remainingRow !== null ? ' app-stock-' . e((string) $stockStatus) . ($stockStatus === 'low' ? ' app-low-badge' : '') : ($low ? ' app-low-badge app-stock-low' : ($row['is_archived'] ? '' : ' app-stock-ok')) ?>">
                                        <?= $row['is_archived'] ? 'Archived' : ($remainingRow !== null ? e(ucfirst((string) $stockStatus)) : ($low ? 'Low stock' : 'Healthy')) ?>
                                    </span>
                                </td>
                                <td>
                                    <a class="app-table-link app-icon-button" href="?<?= e($editQueryPrefix) ?>edit=<?= (int) $row['id'] ?>" aria-label="Edit" title="Edit"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/><path d="m15 5 4 4"/></svg><span class="app-sr-only">Edit</span></a>
                                    <form method="post" class="app-inline-form"<?= !$row['is_archived'] ? ' data-archive-confirm data-archive-name="' . e($row['name']) . '"' : '' ?>>
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                        <input type="hidden" name="action" value="<?= $row['is_archived'] ? 'restore' : 'archive' ?>">
    <input type="hidden" name="return_archived" value="<?= $archived ? '1' : '0' ?>">
    <input type="hidden" name="return_page" value="<?= (int) $page ?>">
    <input type="hidden" name="return_q" value="<?= e($q) ?>">
                                        <button class="app-table-link app-icon-button<?= $row['is_archived'] ? '' : ' app-icon-danger' ?>" type="submit" aria-label="<?= $row['is_archived'] ? 'Restore' : 'Archive' ?>" title="<?= $row['is_archived'] ? 'Restore' : 'Archive' ?>"><?php if ($row['is_archived']): ?><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/></svg><?php else: ?><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect width="20" height="5" x="2" y="3" rx="1"/><path d="M4 8v11a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8"/><path d="M10 12h4"/></svg><?php endif; ?><span class="app-sr-only"><?= $row['is_archived'] ? 'Restore' : 'Archive' ?></span></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($rows === []): ?>
                <p class="app-empty-state app-owner-empty"><?= $archived ? 'No archived ingredients.' : 'No ingredients are available.' ?></p>
            <?php endif; ?>
            <?php app_render_pagination($page, $pages, $paginationQuery); ?>
        </section>
    </section>
</main>
<script src="<?= e(BASE_URL) ?>/assets/js/app-modal.js" defer></script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
