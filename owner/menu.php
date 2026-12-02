<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/pagination.php';
require_role('owner');

function menu_redirect(string $message, array $query = [], string $fragment = ''): never
{
    $_SESSION['flash'] = $message;
    $location = '/owner/menu.php';
    if ($query !== []) {
        $location .= '?' . http_build_query($query);
    }
    if ($fragment !== '') {
        $location .= '#' . $fragment;
    }
    redirect($location);
}

// Handle all menu mutations before any output.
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
    $returnCategory = (int) ($_POST['return_category'] ?? 0);

    // Reject tampered actions before they can fall through to an insert.
    if (!in_array($action, ['add', 'edit', 'archive', 'restore', 'availability'], true)) {
        http_response_code(400);
        exit('Invalid request.');
    }

    if (in_array($action, ['archive', 'restore', 'availability'], true)) {
        $field = $action === 'availability' ? 'is_available' : 'is_archived';
        $value = $action === 'availability' ? (int) !empty($_POST['is_available']) : ($action === 'archive' ? 1 : 0);
        $statement = $pdo->prepare("UPDATE menu_items SET $field = :value WHERE id = :id");
        $statement->execute(['value' => $value, 'id' => $id]);
        if ($action === 'availability'
            && ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch') {
            http_response_code(204);
            exit;
        }
        if ($action === 'archive' || $action === 'restore' || $action === 'availability') {
            $returnQuery = [];
            if ($returnArchived) {
                $returnQuery['archived'] = 1;
            }
            if ($returnCategory > 0) {
                $returnQuery['category'] = $returnCategory;
            }
            if ($returnQ !== '') {
                $returnQuery['q'] = $returnQ;
            }
            if ($returnPage >= 2) {
                $returnQuery['page'] = $returnPage;
            }
            $fragment = $action === 'availability' ? 'menu-item-' . $id : '';
            menu_redirect('Menu item updated.', $returnQuery, $fragment);
        }
    }

    $name = trim((string) ($_POST['name'] ?? ''));
    $categoryId = (int) ($_POST['category_id'] ?? 0);
    $price = filter_var($_POST['price'] ?? null, FILTER_VALIDATE_FLOAT);
    if ($name === '' || $categoryId < 1 || $price === false || $price <= 0) {
        $_SESSION['form_error'] = 'Enter a name, category, and price greater than zero.';
        redirect('/owner/menu.php' . ($id ? '?edit=' . $id : ''));
    }

    $statement = $pdo->prepare('SELECT id FROM categories WHERE id = :id');
    $statement->execute(['id' => $categoryId]);
    if (!$statement->fetch()) {
        $_SESSION['form_error'] = 'Choose an existing category.';
        redirect('/owner/menu.php' . ($id ? '?edit=' . $id : ''));
    }

    $statement = $pdo->prepare('SELECT id FROM menu_items WHERE name = :name AND id != :id');
    $statement->execute(['name' => $name, 'id' => $id]);
    if ($statement->fetch()) {
        $_SESSION['form_error'] = 'A menu item with that name already exists.';
        redirect('/owner/menu.php' . ($id ? '?edit=' . $id : ''));
    }

    $data = [
        'name' => $name,
        'category_id' => $categoryId,
        'price' => $price,
        'description' => trim((string) ($_POST['description'] ?? '')) ?: null,
        'is_available' => (int) !empty($_POST['is_available']),
        'id' => $id,
    ];

    if ($action === 'edit' && $id > 0) {
        $statement = $pdo->prepare('UPDATE menu_items SET category_id = :category_id, name = :name, description = :description, price = :price, is_available = :is_available WHERE id = :id');
        $statement->execute($data);
        menu_redirect('Menu item saved.');
    }

    $statement = $pdo->prepare('INSERT INTO menu_items (category_id, name, description, price, is_available) VALUES (:category_id, :name, :description, :price, :is_available)');
    $statement->execute([
        'category_id' => $data['category_id'],
        'name' => $data['name'],
        'description' => $data['description'],
        'price' => $data['price'],
        'is_available' => $data['is_available'],
    ]);
    menu_redirect('Menu item added.');
}

// Load the optional edit record and the filtered menu list.
$editingItem = null;
if (isset($_GET['edit'])) {
    $statement = $pdo->prepare('SELECT * FROM menu_items WHERE id = :id');
    $statement->execute(['id' => (int) $_GET['edit']]);
    $editingItem = $statement->fetch() ?: null;
}

$showArchived = isset($_GET['archived']);
$selectedCategory = (int) ($_GET['category'] ?? 0);
$q = trim((string) ($_GET['q'] ?? ''));
$q = substr($q, 0, 100);
$likeTerm = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q);
$categories = $pdo->query('SELECT id, name FROM categories WHERE is_archived = 0 ORDER BY name')->fetchAll();
$where = $showArchived ? 'm.is_archived = 1' : 'm.is_archived = 0';
if ($selectedCategory > 0) {
    $where .= ' AND m.category_id = :category_id';
}
if ($q !== '') {
    $where .= " AND (m.name LIKE :search_name ESCAPE '\\\\'"
        . " OR m.description LIKE :search_description ESCAPE '\\\\')";
}
$countStatement = $pdo->prepare(
    'SELECT COUNT(*) FROM menu_items m JOIN categories c ON c.id = m.category_id WHERE ' . $where
);
if ($selectedCategory > 0) {
    $countStatement->bindValue(':category_id', $selectedCategory, PDO::PARAM_INT);
}
if ($q !== '') {
    $countStatement->bindValue(':search_name', '%' . $likeTerm . '%');
    $countStatement->bindValue(':search_description', '%' . $likeTerm . '%');
}
$countStatement->execute();
$totalItems = (int) $countStatement->fetchColumn();
$page = app_page_number($totalItems, PAGE_SIZE);
$pages = max(1, (int) ceil($totalItems / PAGE_SIZE));
$offset = ($page - 1) * PAGE_SIZE;
$sql = 'SELECT m.*, c.name AS category_name FROM menu_items m JOIN categories c ON c.id = m.category_id WHERE '
    . $where . ' ORDER BY c.name, m.name LIMIT :limit OFFSET :offset';
$statement = $pdo->prepare($sql);
if ($selectedCategory > 0) {
    $statement->bindValue(':category_id', $selectedCategory, PDO::PARAM_INT);
}
if ($q !== '') {
    $statement->bindValue(':search_name', '%' . $likeTerm . '%');
    $statement->bindValue(':search_description', '%' . $likeTerm . '%');
}
$statement->bindValue(':limit', PAGE_SIZE, PDO::PARAM_INT);
$statement->bindValue(':offset', $offset, PDO::PARAM_INT);
$statement->execute();
$menuItems = $statement->fetchAll();
$archivedCount = (int) $pdo->query(
    'SELECT COUNT(*) FROM menu_items WHERE is_archived = 1'
)->fetchColumn();
$baseQuery = [];
if ($showArchived) {
    $baseQuery['archived'] = 1;
}
if ($q !== '') {
    $baseQuery['q'] = $q;
}
$viewQuery = $baseQuery;
if ($selectedCategory > 0) {
    $viewQuery['category'] = $selectedCategory;
}
$everythingUrl = BASE_URL . '/owner/menu.php';
if ($baseQuery !== []) {
    $everythingUrl .= '?' . http_build_query($baseQuery);
}
$toggleQuery = $viewQuery;
if ($showArchived) {
    unset($toggleQuery['archived']);
} else {
    $toggleQuery['archived'] = 1;
}
$toggleUrl = BASE_URL . '/owner/menu.php';
if ($toggleQuery !== []) {
    $toggleUrl .= '?' . http_build_query($toggleQuery);
}
$clearQuery = $viewQuery;
unset($clearQuery['q']);
$clearUrl = BASE_URL . '/owner/menu.php';
if ($clearQuery !== []) {
    $clearUrl .= '?' . http_build_query($clearQuery);
}
$paginationQuery = $viewQuery;

$page_title = 'Menu';
$theme = 'owner';
require __DIR__ . '/../includes/header.php';
?>
<main class="app-owner-page app-owner-menu">
    <nav class="app-breadcrumb" aria-label="Breadcrumb"><ol>
        <li><a href="<?= e(BASE_URL) ?>/index.php">Home</a></li>
        <li aria-current="page">Menu</li>
    </ol></nav>
    <div class="menu-heading app-page-heading">
        <div><h2><?php
            if ($showArchived) {
                echo 'Archived (' . (int) $archivedCount . ')';
            } else {
                echo 'Menu management';
            }
        ?><span>.</span></h2></div>
        <a class="app-toggle-link app-archive-button" href="<?= e($toggleUrl) ?>"><?= $showArchived ? 'Back to active' : 'Archived (' . $archivedCount . ')' ?></a>
        <button class="app-btn-primary" type="button" data-modal-open="menu-form-modal">Add menu item</button>
    </div>
    <div class="app-menu-controls"><nav class="category-row" aria-label="Filter menu categories"><a class="category-pill<?= $selectedCategory === 0 ? ' active' : '' ?>" href="<?= e($everythingUrl) ?>">Everything</a><?php foreach ($categories as $category): ?><a class="category-pill<?= $selectedCategory === (int) $category['id'] ? ' active' : '' ?>" href="<?= e(BASE_URL . '/owner/menu.php?' . http_build_query(array_merge($baseQuery, ['category' => (int) $category['id']]))) ?>"><?= e($category['name']) ?></a><?php endforeach; ?></nav></div>
    <?php if (!empty($_SESSION['flash'])): ?><p class="app-message app-message-success"><?= e((string) $_SESSION['flash']); unset($_SESSION['flash']); ?></p><?php endif; ?>

    <dialog class="app-modal" id="menu-form-modal" aria-labelledby="menu-form-modal-title"<?php if ($editingItem || !empty($_SESSION['form_error'])): ?> data-open-on-load data-close-href="<?= e(BASE_URL . '/owner/menu.php' . ($showArchived || $selectedCategory > 0 ? '?' . http_build_query(array_filter(['archived' => $showArchived ? 1 : null, 'category' => $selectedCategory ?: null])) : '')) ?>"<?php endif; ?>>
    <button class="app-modal-close" type="button" aria-label="Close" data-modal-close>&times;</button>
    <form method="post" class="app-form-card app-menu-form app-owner-form">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="<?= $editingItem ? 'edit' : 'add' ?>"><?php if ($editingItem): ?><input type="hidden" name="id" value="<?= (int) $editingItem['id'] ?>"><?php endif; ?>
        <h2 id="menu-form-modal-title"><?= $editingItem ? 'Edit menu item' : 'Add menu item' ?></h2>
        <?php if (!empty($_SESSION['form_error'])): ?><p class="app-form-error app-owner-form-error" role="alert"><?= e((string) $_SESSION['form_error']); unset($_SESSION['form_error']); ?></p><?php endif; ?>
        <label class="app-field"><span>Name <span class="app-required" aria-hidden="true">*</span></span><input name="name" required value="<?= e($editingItem['name'] ?? '') ?>"></label>
        <label class="app-field"><span>Category <span class="app-required" aria-hidden="true">*</span></span><select name="category_id" required><option value="">Choose category</option><?php foreach ($categories as $category): ?><option value="<?= (int) $category['id'] ?>" <?= (int) ($editingItem['category_id'] ?? 0) === (int) $category['id'] ? 'selected' : '' ?>><?= e($category['name']) ?></option><?php endforeach; ?></select></label>
        <label class="app-field">Description<textarea name="description"><?= e($editingItem['description'] ?? '') ?></textarea></label>
        <label class="app-field"><span>Price <span class="app-required" aria-hidden="true">*</span></span><input name="price" type="number" min="0.01" step="0.01" required value="<?= e((string) ($editingItem['price'] ?? '')) ?>"></label>
        <label class="milk-choice app-switch-field"><input class="app-switch-input" name="is_available" type="checkbox" value="1" <?= (!$editingItem || $editingItem['is_available']) ? 'checked' : '' ?>> Available for sale</label>
        <div class="app-modal-actions">
            <button class="primary-button app-btn-primary" type="submit">Save menu item</button>
            <button class="app-btn-secondary" type="button" data-modal-close>Cancel</button>
        </div>
    </form>
    </dialog>

    <form method="get" class="app-menu-search">
        <div class="app-menu-search-field">
            <label class="app-menu-search-label" for="menu-search">Search menu items</label>
            <input class="app-menu-search-input" id="menu-search" name="q" type="search"
                maxlength="100" value="<?= e($q) ?>">
        </div>
        <?php if ($showArchived): ?><input type="hidden" name="archived" value="1"><?php endif; ?>
        <?php if ($selectedCategory > 0): ?><input type="hidden" name="category" value="<?= (int) $selectedCategory ?>"><?php endif; ?>
        <div class="app-menu-search-actions">
            <button class="app-btn-primary" type="submit">Search</button>
            <?php if ($q !== ''): ?><a class="app-menu-search-clear" href="<?= e($clearUrl) ?>">Clear</a><?php endif; ?>
        </div>
    </form>
    <section class="app-menu-list app-owner-list">
        <div class="product-grid">
        <?php foreach ($menuItems as $item): ?>
        <article id="menu-item-<?= (int) $item['id'] ?>" class="product-card">
        <div class="product-body">
        <span class="product-tag">
        <?= e($item['category_name']) ?>
        </span>
        <div class="product-title-row">
        <h3>
        <?= e($item['name']) ?>
        </h3>
        <span class="product-price">
        <?= e(peso($item['price'])) ?>
        </span>
        </div>
        <p>
        <?= e($item['description'] ?? 'No description.') ?>
        </p>
        <div class="product-bottom">
        <small>
        <?= $item['is_archived'] ? 'Archived' : ($item['is_available'] ? 'Available' :
            'Unavailable') ?>
        </small>
        <div class="app-menu-actions">
        <a class="app-menu-action app-icon-button" href="?edit=<?= (int) $item['id'] ?>"
            aria-label="Edit" title="Edit">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor"
            stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"
            focusable="false">
        <path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/>
        <path d="m15 5 4 4"/>
        </svg>
        <span class="app-sr-only">Edit</span>
        </a>
        <form method="post">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
        <input type="hidden" name="action" value="availability">
        <input type="hidden" name="is_available" value="<?= $item['is_available'] ? '0' : '1' ?>">
        <input type="hidden" name="return_archived" value="<?= $showArchived ? '1' : '0' ?>">
        <input type="hidden" name="return_page" value="<?= (int) $page ?>">
        <input type="hidden" name="return_q" value="<?= e($q) ?>">
        <input type="hidden" name="return_category" value="<?= (int) $selectedCategory ?>">
        <button class="app-menu-action app-switch" type="submit" role="switch"
            aria-checked="<?= $item['is_available'] ? 'true' : 'false' ?>"
            aria-label="Available for sale">
        <span class="app-switch-knob" aria-hidden="true">
        </span>
        <span class="app-sr-only">
        <?= $item['is_available'] ? 'N/A' : 'Available' ?>
        </span>
        </button>
        </form>
        <form method="post"<?= !$item['is_archived']
            ? ' data-archive-confirm data-archive-name="'
            . e($item['name']) . '"' : '' ?>>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
        <input type="hidden" name="action"
            value="<?= $item['is_archived'] ? 'restore' : 'archive' ?>">
        <input type="hidden" name="return_archived" value="<?= $showArchived ? '1' : '0' ?>">
        <input type="hidden" name="return_page" value="<?= (int) $page ?>">
        <input type="hidden" name="return_q" value="<?= e($q) ?>">
        <input type="hidden" name="return_category" value="<?= (int) $selectedCategory ?>">
        <button
            class="app-menu-action app-icon-button<?= $item['is_archived']
                ? '' : ' app-icon-danger' ?>"
            type="submit" aria-label="<?= $item['is_archived'] ? 'Restore' : 'Archive' ?>"
            title="<?= $item['is_archived'] ? 'Restore' : 'Archive' ?>">
        <?php if ($item['is_archived']): ?>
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
        <?= $item['is_archived'] ? 'Restore' : 'Archive' ?>
        </span>
        </button>
        </form>
        </div>
        </div>
        </div>
        </article>
        <?php endforeach; ?>
        </div>
        <?php if ($menuItems === []): ?>
        <p class="app-empty-state app-owner-empty">
        <?= $showArchived ? 'No archived menu items.' : 'No menu items are available for this
            view.' ?>
        </p>
        <?php endif; ?>
        <?php app_render_pagination($page, $pages, $paginationQuery); ?>
        </section>
</main>
<script src="<?= e(BASE_URL) ?>/assets/js/app-menu-toggle.js" defer></script>
<script src="<?= e(BASE_URL) ?>/assets/js/app-modal.js" defer></script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
