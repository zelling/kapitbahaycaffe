<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/pagination.php';
require_role('owner');

function category_go(string $message, array $query = []): never
{
    $_SESSION['flash'] = $message;
    $location = '/owner/categories.php';
    if ($query !== []) {
        $location .= '?' . http_build_query($query);
    }
    redirect($location);
}

// Handle category creation, editing, archiving, and restoration before output.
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

    // Reject tampered actions before they can fall through to an insert.
    if (!in_array($action, ['add', 'edit', 'archive', 'restore'], true)) {
        http_response_code(400);
        exit('Invalid request.');
    }

    if (in_array($action, ['archive', 'restore'], true)) {
        $statement = $pdo->prepare('UPDATE categories SET is_archived = :archived WHERE id = :id');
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
        category_go(
            $action === 'archive' ? 'Category archived.' : 'Category restored.',
            $returnQuery
        );
    }

    $name = trim((string) ($_POST['name'] ?? ''));
    if ($name === '') {
        $_SESSION['form_error'] = 'Category name is required.';
        redirect('/owner/categories.php' . ($id ? '?edit=' . $id : ''));
    }

    $statement = $pdo->prepare('SELECT id FROM categories WHERE name = :name AND id != :id LIMIT 1');
    $statement->execute(['name' => $name, 'id' => $id]);
    if ($statement->fetch()) {
        $_SESSION['form_error'] = 'A category with that name already exists.';
        redirect('/owner/categories.php' . ($id ? '?edit=' . $id : ''));
    }

    if ($action === 'edit' && $id) {
        $statement = $pdo->prepare('UPDATE categories SET name = :name WHERE id = :id');
        $statement->execute(['name' => $name, 'id' => $id]);
        category_go('Category updated.');
    }

    $statement = $pdo->prepare('INSERT INTO categories (name) VALUES (:name)');
    $statement->execute(['name' => $name]);
    category_go('Category added.');
}

// Load the optional edit record and the requested category list.
$editing = null;
if (isset($_GET['edit'])) {
    $statement = $pdo->prepare('SELECT * FROM categories WHERE id = :id');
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
$countStatement = $pdo->prepare('SELECT COUNT(*) FROM categories WHERE ' . $where);
if ($q !== '') {
    $countStatement->bindValue(':search_name', '%' . $likeTerm . '%');
}
$countStatement->execute();
$totalItems = (int) $countStatement->fetchColumn();
$page = app_page_number($totalItems, PAGE_SIZE);
$pages = max(1, (int) ceil($totalItems / PAGE_SIZE));
$offset = ($page - 1) * PAGE_SIZE;
$statement = $pdo->prepare(
    'SELECT * FROM categories WHERE ' . $where . ' ORDER BY name LIMIT :limit OFFSET :offset'
);
$statement->bindValue(':limit', PAGE_SIZE, PDO::PARAM_INT);
$statement->bindValue(':offset', $offset, PDO::PARAM_INT);
if ($q !== '') {
    $statement->bindValue(':search_name', '%' . $likeTerm . '%');
}
$statement->execute();
$rows = $statement->fetchAll();
$archivedCount = (int) $pdo->query(
    'SELECT COUNT(*) FROM categories WHERE is_archived = 1'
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
$toggleUrl = BASE_URL . '/owner/categories.php';
if ($toggleQuery !== []) {
    $toggleUrl .= '?' . http_build_query($toggleQuery);
}
$clearQuery = $baseQuery;
unset($clearQuery['q']);
$clearUrl = BASE_URL . '/owner/categories.php';
if ($clearQuery !== []) {
    $clearUrl .= '?' . http_build_query($clearQuery);
}
$paginationQuery = $baseQuery;
$page_title = 'Categories';
$theme = 'owner';
require __DIR__ . '/../includes/header.php';
?>
<main class="app-owner-page app-owner-categories">
    <nav class="app-breadcrumb" aria-label="Breadcrumb"><ol>
        <li><a href="<?= e(BASE_URL) ?>/index.php">Home</a></li>
        <li aria-current="page">Categories</li>
    </ol></nav>
    <div class="app-page-heading">
        <div><h1><?php
            if ($archived) {
                echo 'Archived (' . (int) $archivedCount . ')';
            } else {
                echo 'Categories';
            }
        ?><span>.</span></h1></div>
        <a class="app-toggle-link app-archive-button" href="<?= e($toggleUrl) ?>"><?= $archived ? 'Back to active' : 'Archived (' . $archivedCount . ')' ?></a>
        <button class="app-btn-primary" type="button" data-modal-open="category-form-modal">Add category</button>
    </div>
    <?php if (!empty($_SESSION['flash'])): ?><p class="app-message app-message-success"><?= e((string) $_SESSION['flash']); unset($_SESSION['flash']); ?></p><?php endif; ?>
    <section class="app-admin-grid">
        <dialog class="app-modal" id="category-form-modal" aria-labelledby="category-form-modal-title"<?php if ($editing || !empty($_SESSION['form_error'])): ?> data-open-on-load data-close-href="<?= e(BASE_URL . '/owner/categories.php' . ($archived ? '?archived=1' : '')) ?>"<?php endif; ?>>
        <button class="app-modal-close" type="button" aria-label="Close" data-modal-close>&times;</button>
        <form method="post" class="app-form-card app-owner-form">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="<?= $editing ? 'edit' : 'add' ?>">
            <?php if ($editing): ?><input type="hidden" name="id" value="<?= (int) $editing['id'] ?>"><?php endif; ?>
            <h2 id="category-form-modal-title"><?= $editing ? 'Edit category' : 'Add category' ?></h2>
            <?php if (!empty($_SESSION['form_error'])): ?><p class="app-form-error app-owner-form-error" role="alert"><?= e((string) $_SESSION['form_error']); unset($_SESSION['form_error']); ?></p><?php endif; ?>
            <label class="app-field"><span>Name <span class="app-required" aria-hidden="true">*</span></span><input name="name" required maxlength="100" value="<?= e($editing['name'] ?? '') ?>"></label>
            <div class="app-modal-actions">
                <button class="primary-button app-btn-primary" type="submit"><?= $editing ? 'Save changes' : 'Add category' ?></button>
                <button class="app-btn-secondary" type="button" data-modal-close>Cancel</button>
            </div>
        </form>
        </dialog>
        <form method="get" class="app-menu-search">
            <div class="app-menu-search-field">
                <label class="app-menu-search-label" for="category-search">Search categories</label>
                <input class="app-menu-search-input" id="category-search" name="q" type="search"
                    maxlength="100" value="<?= e($q) ?>">
            </div>
            <?php if ($archived): ?><input type="hidden" name="archived" value="1"><?php endif; ?>
            <div class="app-menu-search-actions">
                <button class="app-btn-primary" type="submit">Search</button>
                <?php if ($q !== ''): ?><a class="app-menu-search-clear" href="<?= e($clearUrl) ?>">Clear</a><?php endif; ?>
            </div>
        </form>
        <section class="app-list-card app-owner-list">
        <h2>
        <?= $archived ? 'Archived categories' : 'All categories' ?>
        </h2>
        <div class="app-table-wrap app-table-scroll">
        <table class="app-table app-owner-table">
        <thead>
        <tr>
        <th>Name</th>
        <th>Status</th>
        <th>Actions</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $row): ?>
        <tr>
        <td>
        <?= e($row['name']) ?>
        </td>
        <td>
        <span class="app-status-badge">
        <?= $row['is_archived'] ? 'Archived' : 'Active' ?>
        </span>
        </td>
        <td>
        <a class="app-table-link app-icon-button" href="?edit=<?= (int) $row['id'] ?>"
            aria-label="Edit" title="Edit">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor"
            stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"
            focusable="false">
        <path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/>
        <path d="m15 5 4 4"/>
        </svg>
        <span class="app-sr-only">Edit</span>
        </a>
        <form method="post" class="app-inline-form"<?= !$row['is_archived']
            ? ' data-archive-confirm data-archive-name="'
            . e($row['name']) . '"' : '' ?>>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
        <input type="hidden" name="action"
            value="<?= $row['is_archived'] ? 'restore' : 'archive' ?>">
        <input type="hidden" name="return_archived" value="<?= $archived ? '1' : '0' ?>">
        <input type="hidden" name="return_page" value="<?= (int) $page ?>">
        <input type="hidden" name="return_q" value="<?= e($q) ?>">
        <button
            class="app-table-link app-icon-button<?= $row['is_archived']
                ? '' : ' app-icon-danger' ?>"
            type="submit" aria-label="<?= $row['is_archived'] ? 'Restore' : 'Archive' ?>"
            title="<?= $row['is_archived'] ? 'Restore' : 'Archive' ?>">
        <?php if ($row['is_archived']): ?>
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor"
            stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"
            focusable="false">
        <path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/>
        <path d="M3 3v5h5"/>
        </svg>
        <?php else: ?>
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor"
            stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"
            focusable="false">
        <rect width="20" height="5" x="2" y="3" rx="1"/>
        <path d="M4 8v11a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8"/>
        <path d="M10 12h4"/>
        </svg>
        <?php endif; ?>
        <span class="app-sr-only">
        <?= $row['is_archived'] ? 'Restore' : 'Archive' ?>
        </span>
        </button>
        </form>
        </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
        </table>
        </div>
        <?php if ($rows === []): ?>
        <p class="app-empty-state app-owner-empty">
        <?= $archived ? 'No archived categories.' : 'No categories are available.' ?>
        </p>
        <?php endif; ?>
        <?php app_render_pagination($page, $pages, $paginationQuery); ?>
        </section>
    </section>
</main>
<script src="<?= e(BASE_URL) ?>/assets/js/app-modal.js" defer></script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
