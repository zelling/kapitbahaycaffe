<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/pagination.php';
require_role('owner');

// Store a success message and return to the recipe list.
function recipe_redirect(string $message): never
{
    $_SESSION['flash'] = $message;
    redirect('/owner/recipes.php');
}

// Handle recipe creation, editing, and removal before producing page output.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        http_response_code(400);
        exit('Invalid request.');
    }

    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);

    // Reject tampered actions before they can fall through to an insert.
    if (!in_array($action, ['add', 'edit', 'delete'], true)) {
        http_response_code(400);
        exit('Invalid request.');
    }

    if ($action === 'delete') {
        // Recipe rows are not sales records; usage estimates use the current recipe components.
        $statement = $pdo->prepare('DELETE FROM recipes WHERE id = :id');
        $statement->execute(['id' => $id]);
        recipe_redirect('Recipe ingredient removed.');
    }

    $menuItemId = (int) ($_POST['menu_item_id'] ?? 0);
    $ingredientId = (int) ($_POST['ingredient_id'] ?? 0);
    $quantity = filter_var($_POST['qty_per_item'] ?? null, FILTER_VALIDATE_FLOAT);
    if ($menuItemId < 1 || $ingredientId < 1 || $quantity === false || $quantity <= 0) {
        $_SESSION['form_error'] = 'Choose a menu item and ingredient, then enter a quantity greater than zero.';
        redirect('/owner/recipes.php' . ($id ? '?edit=' . $id : ''));
    }

    // Accept only current menu items and ingredients, never archived records.
    $statement = $pdo->prepare('SELECT id FROM menu_items WHERE id = :id AND is_archived = 0');
    $statement->execute(['id' => $menuItemId]);
    $menuItemExists = (bool) $statement->fetch();

    $statement = $pdo->prepare('SELECT id FROM ingredients WHERE id = :id AND is_archived = 0');
    $statement->execute(['id' => $ingredientId]);
    $ingredientExists = (bool) $statement->fetch();
    if (!$menuItemExists || !$ingredientExists) {
        $_SESSION['form_error'] = 'Choose existing records.';
        redirect('/owner/recipes.php' . ($id ? '?edit=' . $id : ''));
    }

    // Prevent the same ingredient from appearing twice in one recipe.
    $statement = $pdo->prepare(
        'SELECT id FROM recipes WHERE menu_item_id = :menu_item_id AND ingredient_id = :ingredient_id AND id != :id'
    );
    $statement->execute([
        'menu_item_id' => $menuItemId,
        'ingredient_id' => $ingredientId,
        'id' => $id,
    ]);
    if ($statement->fetch()) {
        $_SESSION['form_error'] = 'This ingredient is already in that recipe.';
        redirect('/owner/recipes.php' . ($id ? '?edit=' . $id : ''));
    }

    if ($action === 'edit' && $id) {
        $statement = $pdo->prepare(
            'UPDATE recipes SET menu_item_id = :menu_item_id, ingredient_id = :ingredient_id, qty_per_item = :quantity WHERE id = :id'
        );
        $statement->execute([
            'menu_item_id' => $menuItemId,
            'ingredient_id' => $ingredientId,
            'quantity' => $quantity,
            'id' => $id,
        ]);
        recipe_redirect('Recipe updated.');
    }

    $statement = $pdo->prepare(
        'INSERT INTO recipes (menu_item_id, ingredient_id, qty_per_item) VALUES (:menu_item_id, :ingredient_id, :quantity)'
    );
    $statement->execute([
        'menu_item_id' => $menuItemId,
        'ingredient_id' => $ingredientId,
        'quantity' => $quantity,
    ]);
    recipe_redirect('Recipe ingredient added.');
}

// Load the optional edit record and the current recipe choices.
$edit = null;
if (isset($_GET['edit'])) {
    $statement = $pdo->prepare('SELECT * FROM recipes WHERE id = :id');
    $statement->execute(['id' => (int) $_GET['edit']]);
    $edit = $statement->fetch() ?: null;
}

$menus = $pdo->query('SELECT id, name FROM menu_items WHERE is_archived = 0 ORDER BY name')->fetchAll();
$ingredients = $pdo->query('SELECT id, name, unit FROM ingredients WHERE is_archived = 0 ORDER BY name')->fetchAll();
$countStatement = $pdo->prepare('SELECT COUNT(*) FROM menu_items WHERE is_archived = 0');
$countStatement->execute();
$totalMenuItems = (int) $countStatement->fetchColumn();
$page = app_page_number($totalMenuItems, PAGE_SIZE);
$pages = max(1, (int) ceil($totalMenuItems / PAGE_SIZE));
$offset = ($page - 1) * PAGE_SIZE;
$statement = $pdo->prepare(
    'SELECT m.id AS menu_item_id, m.name AS menu_name, r.id AS recipe_id,
            r.ingredient_id, r.qty_per_item, i.name AS ingredient_name, i.unit
     FROM (
         SELECT id, name
         FROM menu_items
         WHERE is_archived = 0
         ORDER BY name
         LIMIT :limit OFFSET :offset
     ) m
     LEFT JOIN recipes r ON r.menu_item_id = m.id
     LEFT JOIN ingredients i ON i.id = r.ingredient_id
     ORDER BY m.name, i.name'
);
$statement->bindValue(':limit', PAGE_SIZE, PDO::PARAM_INT);
$statement->bindValue(':offset', $offset, PDO::PARAM_INT);
$statement->execute();
$rows = $statement->fetchAll();
$recipeGroups = [];
foreach ($rows as $row) {
    $menuItemId = (int) $row['menu_item_id'];
    if (!isset($recipeGroups[$menuItemId])) {
        $recipeGroups[$menuItemId] = [
            'id' => $menuItemId,
            'name' => (string) $row['menu_name'],
            'components' => [],
        ];
    }

    if ($row['recipe_id'] !== null) {
        $recipeGroups[$menuItemId]['components'][] = $row;
    }
}
$openMenuItemId = (int) ($edit['menu_item_id'] ?? 0);

$page_title = 'Recipes';
$theme = 'owner';
require __DIR__ . '/../includes/header.php';
?>
<main class="app-owner-page app-owner-recipes">
    <nav class="app-breadcrumb" aria-label="Breadcrumb"><ol>
        <li><a href="<?= e(BASE_URL) ?>/index.php">Home</a></li>
        <li aria-current="page">Recipes</li>
    </ol></nav>
    <div class="app-page-heading">
        <div>
            <h1>Recipes<span>.</span></h1>
        </div>
        <button class="app-btn-primary" type="button" data-modal-open="recipe-form-modal">Add recipe row</button>
    </div>

    <?php if (!empty($_SESSION['flash'])): ?>
        <p class="app-message app-message-success">
            <?= e((string) $_SESSION['flash']); unset($_SESSION['flash']); ?>
        </p>
    <?php endif; ?>

    <section class="app-admin-grid">
        <dialog class="app-modal" id="recipe-form-modal" aria-labelledby="recipe-form-modal-title"<?php if ($edit || !empty($_SESSION['form_error'])): ?> data-open-on-load data-close-href="<?= e(BASE_URL) ?>/owner/recipes.php"<?php endif; ?>>
        <button class="app-modal-close" type="button" aria-label="Close" data-modal-close>&times;</button>
        <form method="post" class="app-form-card app-owner-form">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="<?= $edit ? 'edit' : 'add' ?>">
            <?php if ($edit): ?>
                <input type="hidden" name="id" value="<?= (int) $edit['id'] ?>">
            <?php endif; ?>

            <h2 id="recipe-form-modal-title"><?= $edit ? 'Edit recipe row' : 'Add recipe row' ?></h2>

            <?php if (!empty($_SESSION['form_error'])): ?>
                <p class="app-form-error app-owner-form-error" role="alert">
                    <?= e((string) $_SESSION['form_error']); unset($_SESSION['form_error']); ?>
                </p>
            <?php endif; ?>

            <label class="app-field"><span>Menu item <span class="app-required" aria-hidden="true">*</span></span>
                <select name="menu_item_id" required>
                    <option value="">Choose item</option>
                    <?php foreach ($menus as $menu): ?>
                        <option value="<?= (int) $menu['id'] ?>" <?= (int) ($edit['menu_item_id'] ?? 0) === (int) $menu['id'] ? 'selected' : '' ?>>
                            <?= e((string) $menu['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>

            <div class="app-field-row">
                <label class="app-field"><span>Ingredient <span class="app-required" aria-hidden="true">*</span></span>
                    <select name="ingredient_id" required>
                        <option value="">Choose ingredient</option>
                        <?php foreach ($ingredients as $ingredient): ?>
                            <option value="<?= (int) $ingredient['id'] ?>" <?= (int) ($edit['ingredient_id'] ?? 0) === (int) $ingredient['id'] ? 'selected' : '' ?>>
                                <?= e((string) $ingredient['name'] . ' (' . (string) $ingredient['unit'] . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <label class="app-field"><span>Quantity per item <span class="app-required" aria-hidden="true">*</span></span>
                    <input name="qty_per_item" type="number" min="0.001" step="0.001" required value="<?= e((string) ($edit['qty_per_item'] ?? '')) ?>">
                </label>
            </div>

            <div class="app-modal-actions">
                <button class="primary-button app-btn-primary">Save recipe row</button>
                <button class="app-btn-secondary" type="button" data-modal-close>Cancel</button>
            </div>
        </form>
        </dialog>

        <section class="app-list-card app-owner-list">
            <?php foreach ($recipeGroups as $group): ?>
                <details class="app-recipe-group"<?= (int) $group['id'] === $openMenuItemId ? ' open' : '' ?>>
                    <summary class="app-recipe-summary">
                        <span><?= e($group['name']) ?></span>
                        <span><?= e((string) count($group['components'])) ?> component(s)</span>
                    </summary>
                    <div class="app-recipe-panel">
                        <?php if ($group['components'] === []): ?>
                            <p class="app-empty-state app-owner-empty">No recipe yet.</p>
                        <?php else: ?>
                            <div class="app-recipe-components">
                                <?php foreach ($group['components'] as $row): ?>
                                    <div class="app-recipe-component">
                                        <div>
                                            <strong><?= e((string) $row['ingredient_name']) ?></strong>
                                            <small><?= e((string) $row['unit']) ?></small>
                                        </div>
                                        <span class="app-number"><?= e((string) $row['qty_per_item']) ?></span>
                                        <div class="app-recipe-actions">
                                            <a class="app-table-link app-icon-button" href="?edit=<?= (int) $row['recipe_id'] ?>" aria-label="Edit" title="Edit"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/><path d="m15 5 4 4"/></svg><span class="app-sr-only">Edit</span></a>
                                            <form method="post" class="app-inline-form">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                <input type="hidden" name="id" value="<?= (int) $row['recipe_id'] ?>">
                                                <input type="hidden" name="action" value="delete">
                                                <button class="app-table-link app-icon-button app-icon-danger" aria-label="Remove" title="Remove"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/><line x1="10" x2="10" y1="11" y2="17"/><line x1="14" x2="14" y1="11" y2="17"/></svg><span class="app-sr-only">Remove</span></button>
                                            </form>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        <button class="app-btn-primary" type="button" data-modal-open="recipe-form-modal">
                            Add component
                        </button>
                    </div>
                </details>
            <?php endforeach; ?>
            <?php if ($recipeGroups === []): ?>
                <p class="app-empty-state app-owner-empty">No menu items are available.</p>
            <?php endif; ?>
            <?php app_render_pagination($page, $pages, []); ?>
        </section>
    </section>
</main>
<script src="<?= e(BASE_URL) ?>/assets/js/app-modal.js" defer></script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
