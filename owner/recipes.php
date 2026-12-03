<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/pagination.php';
require_role('owner');

function recipe_view_query(int $openMenuItemId = 0): array
{
    $query = [];
    $returnPage = (int) ($_POST['return_page'] ?? 0);
    $returnQ = trim((string) ($_POST['return_q'] ?? ''));
    $returnQ = substr($returnQ, 0, 100);
    if ($returnPage >= 2) {
        $query['page'] = $returnPage;
    }
    if ($returnQ !== '') {
        $query['q'] = $returnQ;
    }
    if ($openMenuItemId > 0) {
        $query['open'] = $openMenuItemId;
    }
    return $query;
}

// Store a success message and return to the recipe list.
function recipe_redirect(string $message, bool $keepView = false, string $fragment = '', int $openMenuItemId = 0): never
{
    $_SESSION['flash'] = $message;
    $query = $keepView ? recipe_view_query($openMenuItemId) : [];
    $location = '/owner/recipes.php';
    if ($query !== []) {
        $location .= '?' . http_build_query($query);
    }
    if ($fragment !== '') {
        $location .= '#' . $fragment;
    }
    redirect($location);
}

function recipe_edit_redirect(int $id): never
{
    $query = recipe_view_query();
    if ($id > 0) {
        $query['edit'] = $id;
    }
    $location = '/owner/recipes.php';
    if ($query !== []) {
        $location .= '?' . http_build_query($query);
    }
    redirect($location);
}

function recipe_edit_query(
    int $page,
    string $q,
    int $menuItemId,
    int $recipeId
): string {
    $query = [];
    if ($page >= 2) {
        $query['page'] = $page;
    }
    if ($q !== '') {
        $query['q'] = $q;
    }
    $query['open'] = $menuItemId;
    $query['edit'] = $recipeId;
    return http_build_query($query);
}

// Return an add attempt to its menu item while preserving the paginated list position.
function recipe_add_redirect(string $message, int $page, int $menuItemId): never
{
    $_SESSION['flash'] = $message;
    $returnQ = trim((string) ($_POST['return_q'] ?? ''));
    $returnQ = substr($returnQ, 0, 100);
    $query = [
        'page' => $page,
        'open' => $menuItemId,
    ];
    if ($returnQ !== '') {
        $query['q'] = $returnQ;
    }
    redirect('/owner/recipes.php?' . http_build_query($query)
        . '#recipe-item-' . $menuItemId);
}

// Preserve submitted rows when validation returns the owner to the add dialog.
function recipe_add_error(
    string $message,
    int $page,
    int $menuItemId,
    array $ingredientIds,
    array $quantities
): never {
    $_SESSION['recipe_form_error'] = $message;
    $_SESSION['recipe_form_values'] = [
        'menu_item_id' => $menuItemId,
        'ingredient_ids' => $ingredientIds,
        'quantities' => $quantities,
    ];
    $returnQ = trim((string) ($_POST['return_q'] ?? ''));
    $returnQ = substr($returnQ, 0, 100);
    $query = [
        'page' => $page,
        'open' => $menuItemId,
        'add' => 1,
    ];
    if ($returnQ !== '') {
        $query['q'] = $returnQ;
    }
    redirect('/owner/recipes.php?' . http_build_query($query));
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
        $statement = $pdo->prepare('SELECT menu_item_id FROM recipes WHERE id = :id');
        $statement->execute(['id' => $id]);
        $deletedMenuItemId = (int) ($statement->fetchColumn() ?: 0);
        $statement = $pdo->prepare('DELETE FROM recipes WHERE id = :id');
        $statement->execute(['id' => $id]);
        $fragment = $deletedMenuItemId > 0
            ? 'recipe-item-' . $deletedMenuItemId : '';
        recipe_redirect('Recipe ingredient removed.', true, $fragment, $deletedMenuItemId);
    }

    if ($action === 'add') {
        $menuItemId = (int) ($_POST['menu_item_id'] ?? 0);
        $page = max(1, (int) ($_POST['page'] ?? 1));
        $ingredientIds = $_POST['ingredient_id'] ?? [];
        $quantities = $_POST['quantity'] ?? [];
        if (!is_array($ingredientIds) || !is_array($quantities)) {
            recipe_add_error(
                ' Enter an ingredient and quantity.',
                $page,
                $menuItemId,
                [],
                []
            );
        }

        $ingredientIds = array_values($ingredientIds);
        $quantities = array_values($quantities);
        $rowCount = max(count($ingredientIds), count($quantities));
        if ($rowCount > 15) {
            recipe_add_error(
                ' You can add up to 15 ingredients at once.',
                $page,
                $menuItemId,
                $ingredientIds,
                $quantities
            );
        }

        $statement = $pdo->prepare(
            'SELECT id FROM menu_items WHERE id = :id AND is_archived = 0'
        );
        $statement->execute(['id' => $menuItemId]);
        if (!$statement->fetch()) {
            recipe_add_error(
                'Choose an active menu item.',
                $page,
                $menuItemId,
                $ingredientIds,
                $quantities
            );
        }

        $rowsToInsert = [];
        $seenIngredientIds = [];
        $duplicateIngredientNames = [];
        $missingIngredient = false;
        $emptyQuantityNames = [];
        $invalidQuantityNames = [];
        $invalidIngredient = false;
        $ingredientStatement = $pdo->prepare(
            'SELECT id, name, unit FROM ingredients WHERE id = :id AND is_archived = 0'
        );
        for ($index = 0; $index < $rowCount; $index++) {
            $rowNumber = $index + 1;
            $rawIngredientId = trim((string) ($ingredientIds[$index] ?? ''));
            $rawQuantity = trim((string) ($quantities[$index] ?? ''));
            if ($rawIngredientId === '' && $rawQuantity === '') {
                continue;
            }

            if ($rawIngredientId === '') {
                $missingIngredient = true;
                continue;
            }

            $ingredientId = filter_var($rawIngredientId, FILTER_VALIDATE_INT);
            if ($ingredientId === false || $ingredientId < 1) {
                $invalidIngredient = true;
                continue;
            }

            $ingredientStatement->execute(['id' => $ingredientId]);
            $ingredient = $ingredientStatement->fetch();
            if (!$ingredient) {
                $invalidIngredient = true;
                continue;
            }

            $displayName = (string) $ingredient['name']
                . ' (' . (string) $ingredient['unit'] . ')';
            if ($rawQuantity === '') {
                $emptyQuantityNames[$displayName] = $displayName;
                continue;
            }

            $quantity = filter_var($rawQuantity, FILTER_VALIDATE_FLOAT);
            if ($quantity === false || $quantity <= 0 || $quantity > 9999999.999) {
                $invalidQuantityNames[$displayName] = $displayName;
                continue;
            }

            if (isset($seenIngredientIds[$ingredientId])) {
                $duplicateIngredientNames[$ingredientId] = $seenIngredientIds[$ingredientId];
                continue;
            }

            $seenIngredientIds[$ingredientId] = $displayName;
            $rowsToInsert[] = [
                'ingredient_id' => $ingredientId,
                'quantity' => $quantity,
                'row_number' => $rowNumber,
            ];
        }

        if ($missingIngredient) {
            recipe_add_error(
                'Choose an ingredient for every row that has a quantity.',
                $page,
                $menuItemId,
                $ingredientIds,
                $quantities
            );
        }

        if ($invalidIngredient) {
            recipe_add_error(
                'Choose a valid ingredient.',
                $page,
                $menuItemId,
                $ingredientIds,
                $quantities
            );
        }

        if ($emptyQuantityNames !== []) {
            recipe_add_error(
                'Enter a quantity for ' . implode(', ', array_values($emptyQuantityNames)) . '.',
                $page,
                $menuItemId,
                $ingredientIds,
                $quantities
            );
        }

        if ($invalidQuantityNames !== []) {
            recipe_add_error(
                'Quantity for ' . implode(', ', array_values($invalidQuantityNames))
                    . ' must be more than 0.',
                $page,
                $menuItemId,
                $ingredientIds,
                $quantities
            );
        }

        if ($duplicateIngredientNames !== []) {
            $duplicateNames = implode(', ', array_values($duplicateIngredientNames));
            $ending = count($duplicateIngredientNames) === 1
                ? ' appears more than once.'
                : ' appear more than once.';
            recipe_add_error(
                $duplicateNames . $ending,
                $page,
                $menuItemId,
                $ingredientIds,
                $quantities
            );
        }

        if ($rowsToInsert === []) {
            recipe_add_error(
                'Add at least one ingredient and quantity.',
                $page,
                $menuItemId,
                $ingredientIds,
                $quantities
            );
        }

        $statement = $pdo->prepare(
            'SELECT ingredient_id FROM recipes WHERE menu_item_id = :menu_item_id'
        );
        $statement->execute(['menu_item_id' => $menuItemId]);
        $existingIngredientIds = array_flip(
            array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN))
        );
        $existingRecipeNames = [];
        foreach ($rowsToInsert as $row) {
            if (isset($existingIngredientIds[$row['ingredient_id']])) {
                $name = $seenIngredientIds[$row['ingredient_id']];
                $existingRecipeNames[$name] = $name;
            }
        }

        if ($existingRecipeNames !== []) {
            $names = implode(', ', array_values($existingRecipeNames));
            $ending = count($existingRecipeNames) === 1
                ? ' is already in this recipe.'
                : ' are already in this recipe.';
            recipe_add_error(
                $names . $ending,
                $page,
                $menuItemId,
                $ingredientIds,
                $quantities
            );
        }

        try {
            $pdo->beginTransaction();
            $statement = $pdo->prepare(
                'INSERT INTO recipes (menu_item_id, ingredient_id, qty_per_item) '
                . 'VALUES (:menu_item_id, :ingredient_id, :quantity)'
            );
            foreach ($rowsToInsert as $row) {
                $statement->execute([
                    'menu_item_id' => $menuItemId,
                    'ingredient_id' => $row['ingredient_id'],
                    'quantity' => $row['quantity'],
                ]);
            }
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            recipe_add_error(
                'Unable to save these recipe rows. Please try again.',
                $page,
                $menuItemId,
                $ingredientIds,
                $quantities
            );
        }

        recipe_add_redirect('Recipe ingredients added.', $page, $menuItemId);
    }

    $menuItemId = (int) ($_POST['menu_item_id'] ?? 0);
    $ingredientId = (int) ($_POST['ingredient_id'] ?? 0);
    $quantity = filter_var($_POST['qty_per_item'] ?? null, FILTER_VALIDATE_FLOAT);
    if ($menuItemId < 1 || $ingredientId < 1 || $quantity === false || $quantity <= 0) {
        $_SESSION['form_error'] = 'Choose a menu item and ingredient, then enter a quantity greater than zero.';
        recipe_edit_redirect($id);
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
        recipe_edit_redirect($id);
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
        recipe_edit_redirect($id);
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
        recipe_redirect('Recipe updated.', true, 'recipe-item-' . $menuItemId, $menuItemId);
    }

    $statement = $pdo->prepare(
        'INSERT INTO recipes (menu_item_id, ingredient_id, qty_per_item) VALUES (:menu_item_id, :ingredient_id, :quantity)'
    );
    $statement->execute([
        'menu_item_id' => $menuItemId,
        'ingredient_id' => $ingredientId,
        'quantity' => $quantity,
    ]);
    recipe_redirect('Recipe ingredient added.', false, 'recipe-item-' . $menuItemId);
}

// Move a plain group anchor into the session before removing it from the URL.
$requestedOpen = (int) ($_GET['open'] ?? 0);
if ($requestedOpen > 0 && !isset($_GET['edit']) && !isset($_GET['add'])) {
    $_SESSION['recipes_open'] = $requestedOpen;
    $redirectQuery = [];
    $returnPage = (int) ($_GET['page'] ?? 0);
    $returnQ = trim((string) ($_GET['q'] ?? ''));
    $returnQ = substr($returnQ, 0, 100);
    if ($returnPage >= 2) {
        $redirectQuery['page'] = $returnPage;
    }
    if ($returnQ !== '') {
        $redirectQuery['q'] = $returnQ;
    }
    $redirectLocation = '/owner/recipes.php';
    if ($redirectQuery !== []) {
        $redirectLocation .= '?' . http_build_query($redirectQuery);
    }
    redirect($redirectLocation . '#recipe-item-' . $requestedOpen);
    exit;
}

// Load the optional edit record and the current recipe choices.
$edit = null;
if (isset($_GET['edit'])) {
    $statement = $pdo->prepare('SELECT * FROM recipes WHERE id = :id');
    $statement->execute(['id' => (int) $_GET['edit']]);
    $edit = $statement->fetch() ?: null;
}

$recipeFormValues = $_SESSION['recipe_form_values'] ?? [];
unset($_SESSION['recipe_form_values']);
$recipeFormError = $_SESSION['recipe_form_error'] ?? null;
unset($_SESSION['recipe_form_error']);
$savedIngredientIds = $recipeFormValues['ingredient_ids'] ?? [''];
$savedQuantities = $recipeFormValues['quantities'] ?? [''];
if (!is_array($savedIngredientIds) || !is_array($savedQuantities)) {
    $savedIngredientIds = [''];
    $savedQuantities = [''];
}
$formMenuItemId = (int) ($edit['menu_item_id'] ?? $recipeFormValues['menu_item_id'] ?? 0);
$formIngredientIds = $edit ? [(string) $edit['ingredient_id']] : $savedIngredientIds;
$formQuantities = $edit ? [(string) $edit['qty_per_item']] : $savedQuantities;
$formRowCount = max(1, max(count($formIngredientIds), count($formQuantities)));

$menus = $pdo->query('SELECT id, name FROM menu_items WHERE is_archived = 0 ORDER BY name')->fetchAll();
$ingredients = $pdo->query('SELECT id, name, unit FROM ingredients WHERE is_archived = 0 ORDER BY name')->fetchAll();
$q = trim((string) ($_GET['q'] ?? ''));
$q = substr($q, 0, 100);
$likeTerm = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q);
$where = 'is_archived = 0';
if ($q !== '') {
    $where .= " AND name LIKE :search_name ESCAPE '\\\\'";
}
$countStatement = $pdo->prepare('SELECT COUNT(*) FROM menu_items WHERE ' . $where);
if ($q !== '') {
    $countStatement->bindValue(':search_name', '%' . $likeTerm . '%');
}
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
         WHERE ' . $where . '
         ORDER BY name
         LIMIT :limit OFFSET :offset
     ) m
     LEFT JOIN recipes r ON r.menu_item_id = m.id
     LEFT JOIN ingredients i ON i.id = r.ingredient_id
     ORDER BY m.name, i.name'
);
$statement->bindValue(':limit', PAGE_SIZE, PDO::PARAM_INT);
$statement->bindValue(':offset', $offset, PDO::PARAM_INT);
if ($q !== '') {
    $statement->bindValue(':search_name', '%' . $likeTerm . '%');
}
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
$sessionOpenMenuItemId = (int) ($_SESSION['recipes_open'] ?? 0);
unset($_SESSION['recipes_open']);
$openMenuItemId = $sessionOpenMenuItemId > 0
    ? $sessionOpenMenuItemId : (int) ($edit['menu_item_id'] ?? $_GET['open'] ?? 0);
$hasRecipeViewAnchor = $sessionOpenMenuItemId > 0
    || (int) ($_GET['open'] ?? 0) > 0
    || (int) ($_GET['edit'] ?? 0) > 0;
$closeQuery = [];
if ($page >= 2) {
    $closeQuery['page'] = $page;
}
if ($edit) {
    if ($q !== '') {
        $closeQuery['q'] = $q;
    }
    $closeQuery['open'] = (int) $edit['menu_item_id'];
}
$closeQuery = $closeQuery !== [] ? '?' . http_build_query($closeQuery) : '';
$closeFragment = $edit ? '#recipe-item-' . (int) $edit['menu_item_id'] : '';
$paginationQuery = $q !== '' ? ['q' => $q] : [];

$page_title = 'Recipes';
$theme = 'owner';
require __DIR__ . '/../includes/header.php';
?>
<main class="app-owner-page app-owner-recipes<?= $hasRecipeViewAnchor ? ' app-no-motion' : '' ?>">
    <nav class="app-breadcrumb" aria-label="Breadcrumb"><ol>
        <li><a href="<?= e(BASE_URL) ?>/index.php">Home</a></li>
        <li aria-current="page">Recipes</li>
    </ol></nav>
    <div class="app-page-heading">
        <div>
            <h1>Recipes<span>.</span></h1>
        </div>
                <button class="app-btn-primary" type="button"
            data-modal-open="recipe-form-modal">Add recipe</button>
    </div>

    <?php if (!empty($_SESSION['flash'])): ?>
        <p class="app-message app-message-success">
            <?= e((string) $_SESSION['flash']); unset($_SESSION['flash']); ?>
        </p>
    <?php endif; ?>

    <section class="app-admin-grid">
        <dialog
            class="app-modal"
            id="recipe-form-modal"
            aria-labelledby="recipe-form-modal-title"
            <?php if ($edit || !empty($_SESSION['form_error']) || isset($_GET['add'])): ?>
                data-open-on-load
                data-close-href="<?= e(BASE_URL) ?>/owner/recipes.php<?= e($closeQuery) ?><?= $closeFragment ?>"
            <?php endif; ?>
        >
        <button class="app-modal-close" type="button" aria-label="Close" data-modal-close>&times;</button>
        <form method="post" class="app-form-card app-owner-form">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="<?= $edit ? 'edit' : 'add' ?>">
            <?php if ($edit): ?>
                <input type="hidden" name="id" value="<?= (int) $edit['id'] ?>">
            <?php else: ?>
                <input type="hidden" name="page" value="<?= $page ?>">
            <?php endif; ?>
            <?php if ($edit): ?>
                <input type="hidden" name="return_page" value="<?= (int) $page ?>">
            <?php endif; ?>
            <input type="hidden" name="return_q" value="<?= e($q ?? '') ?>">

            <h2 id="recipe-form-modal-title"><?= $edit ? 'Edit recipe row' : 'Add recipe' ?></h2>

            <?php if (!$edit && is_string($recipeFormError) && $recipeFormError !== ''): ?>
                <p class="app-recipe-modal-error" role="alert">
                    <?= htmlspecialchars($recipeFormError, ENT_QUOTES, 'UTF-8') ?>
                </p>
            <?php endif; ?>

            <?php if (!empty($_SESSION['form_error'])): ?>
                <p class="app-form-error app-owner-form-error" role="alert">
                    <?= e((string) $_SESSION['form_error']); unset($_SESSION['form_error']); ?>
                </p>
            <?php endif; ?>

            <label class="app-field"><span>Menu item <span class="app-required" aria-hidden="true">*</span></span>
                <select name="menu_item_id" required aria-label="Menu item"
                    <?= $edit ? 'disabled' : 'data-combo="menu"' ?>>
                    <option value="">Choose item</option>
                    <?php foreach ($menus as $menu): ?>
                        <option
                            value="<?= (int) $menu['id'] ?>"
                            <?= $formMenuItemId === (int) $menu['id'] ? 'selected' : '' ?>
                        >
                            <?= e((string) $menu['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                                <?php if ($edit): ?>
                    <input type="hidden" name="menu_item_id"
                        value="<?= (int) $formMenuItemId ?>">
                <?php endif; ?>
            </label>

            <div class="app-recipe-rows" data-recipe-rows>
                <?php for ($index = 0; $index < $formRowCount; $index++): ?>
                    <?php $ingredientValue = (int) ($formIngredientIds[$index] ?? 0); ?>
                    <?php $quantityValue = (string) ($formQuantities[$index] ?? ''); ?>
                    <div class="app-recipe-row">
                        <label class="app-field">
                            <span>Ingredient
                                <span class="app-required" aria-hidden="true">*</span>
                            </span>
                            <select
                                name="<?= $edit ? 'ingredient_id' : 'ingredient_id[]' ?>"
                                required
                                aria-label="Ingredient"
                                <?= $edit ? '' : 'data-combo="ingredient"' ?>
                            >
                                <option value="">Choose ingredient</option>
                                <?php foreach ($ingredients as $ingredient): ?>
                                    <option
                                        value="<?= (int) $ingredient['id'] ?>"
                                        <?= $ingredientValue === (int) $ingredient['id']
                                            ? 'selected' : '' ?>
                                    >
                                        <?= e((string) $ingredient['name']
                                            . ' (' . (string) $ingredient['unit'] . ')') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>

                        <label class="app-field">
                            <span>Quantity per item
                                <span class="app-required" aria-hidden="true">*</span>
                            </span>
                            <input
                                name="<?= $edit ? 'qty_per_item' : 'quantity[]' ?>"
                                type="number"
                                min="0.001"
                                step="0.001"
                                required
                                value="<?= e($quantityValue) ?>"
                            >
                        </label>

                        <?php if (!$edit): ?>
                            <button
                                class="app-btn-secondary app-recipe-row-remove"
                                type="button"
                                data-recipe-row-remove
                            >
                                Remove
                            </button>
                        <?php endif; ?>
                    </div>
                <?php endfor; ?>
            </div>

            <?php if (!$edit): ?>
                <button class="app-btn-secondary" type="button" data-recipe-row-add>
                    Add another ingredient
                </button>
            <?php endif; ?>

            <div class="app-modal-actions">
                <button class="primary-button app-btn-primary">Save recipe row</button>
                <button class="app-btn-secondary" type="button" data-modal-close>Cancel</button>
            </div>
        </form>
        </dialog>

        <form method="get" class="app-menu-search">
            <div class="app-menu-search-field">
                <label class="app-menu-search-label" for="recipe-search">Search by menu item</label>
                <input class="app-menu-search-input" id="recipe-search" name="q" type="search"
                    maxlength="100" value="<?= e($q) ?>">
            </div>
            <div class="app-menu-search-actions">
                <button class="app-btn-primary" type="submit">Search</button>
                <?php if ($q !== ''): ?><a class="app-menu-search-clear" href="<?= e(BASE_URL) ?>/owner/recipes.php">Clear</a><?php endif; ?>
            </div>
        </form>

        <section class="app-list-card app-owner-list">
            <?php foreach ($recipeGroups as $group): ?>
                <details id="recipe-item-<?= (int) $group['id'] ?>" class="app-recipe-group"<?= (int) $group['id'] === $openMenuItemId ? ' open' : '' ?>>
                    <summary class="app-recipe-summary">
                        <span><?= e($group['name']) ?></span>
                        <span><?= e((string) count($group['components'])) ?> ingredient(s)</span>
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
                                            <a class="app-table-link app-icon-button" href="?<?= e(recipe_edit_query($page, $q, (int) $group['id'], (int) $row['recipe_id'])) ?>#recipe-item-<?= (int) $group['id'] ?>" aria-label="Edit" title="Edit"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/><path d="m15 5 4 4"/></svg><span class="app-sr-only">Edit</span></a>
                                            <form method="post" class="app-inline-form">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                <input type="hidden" name="id" value="<?= (int) $row['recipe_id'] ?>">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="return_page" value="<?= (int) $page ?>">
                                                <input type="hidden" name="return_q" value="<?= e($q) ?>">
                                                <button class="app-table-link app-icon-button app-icon-danger" aria-label="Remove" title="Remove"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/><line x1="10" x2="10" y1="11" y2="17"/><line x1="14" x2="14" y1="11" y2="17"/></svg><span class="app-sr-only">Remove</span></button>
                                            </form>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        <button
                            class="app-btn-primary"
                            type="button"
                            data-modal-open="recipe-form-modal"
                            data-recipe-menu="<?= (int) $group['id'] ?>"
                        >
                            Add component
                        </button>
                    </div>
                </details>
            <?php endforeach; ?>
            <?php if ($recipeGroups === []): ?>
                <p class="app-empty-state app-owner-empty">No menu items are available.</p>
            <?php endif; ?>
            <?php app_render_pagination($page, $pages, $paginationQuery); ?>
        </section>
    </section>
</main>
<script src="<?= e(BASE_URL) ?>/assets/js/app-modal.js" defer></script>
<script src="<?= e(BASE_URL) ?>/assets/js/app-recipe-rows.js" defer></script>
<script src="<?= e(BASE_URL) ?>/assets/js/select_filter.js" defer></script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
