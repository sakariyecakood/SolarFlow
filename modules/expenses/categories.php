
<?php

require_once __DIR__ . '/common.php';

$canManageExpenses = expenseCanManage($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
expenseRequireManage($pdo);
expenseVerifyCsrf();

$action = $_POST['action'] ?? '';

if ($action === 'create') {
$name = trim($_POST['category_name'] ?? '');
$description = trim($_POST['description'] ?? '');

if ($name === '') {
expenseFlash('error', 'Category name is required.');
expenseRedirect('categories.php');
}

try {
$stmt = $pdo->prepare("
INSERT INTO expense_categories (
category_name,
description
) VALUES (?, ?)
");

$stmt->execute([
$name,
$description !== '' ? $description : null
]);

expenseFlash('success', 'Category created successfully.');

} catch (PDOException $e) {
expenseFlash('error', 'Category already exists or could not be created.');
}

expenseRedirect('categories.php');
}

if ($action === 'toggle') {
$id = (int)($_POST['id'] ?? 0);

$stmt = $pdo->prepare("
UPDATE expense_categories
SET category_status =
IF(category_status = 'active', 'inactive', 'active')
WHERE id = ?
");

$stmt->execute([$id]);

expenseFlash('success', 'Category status updated.');
expenseRedirect('categories.php');
}
}

$categories = $pdo->query("
SELECT
c.*,
(
SELECT COUNT(*)
FROM expenses e
WHERE e.category_id = c.id
) AS expense_count
FROM expense_categories c
ORDER BY c.category_name ASC
")->fetchAll(PDO::FETCH_ASSOC);

expenseHeader('Expense Categories');

?>

<div class="page-title">
<h1>Expense Categories</h1>
<p>Organize your business expenses into categories.</p>
</div>

<?php expenseShowFlash(); ?>

<?php if ($canManageExpenses): ?>
<div class="panel">
<h2>Add New Category</h2>

<form method="POST">
<?= expenseCsrfField() ?>

<input type="hidden" name="action" value="create">

<div class="form-grid">
<div class="field">
<label>Category Name *</label>
<input
type="text"
name="category_name"
maxlength="100"
required
placeholder="e.g. Internet Expenses"
>
</div>

<div class="field">
<label>Description</label>
<input
type="text"
name="description"
placeholder="Short description"
>
</div>
</div>

<button type="submit" class="btn btn-primary">
Add Category
</button>
</form>
</div>
<?php endif; ?>

<div class="panel">
<h2>All Categories</h2>

<div class="table-wrap">
<table>
<thead>
<tr>
<th>Category Name</th>
<th>Description</th>
<th>Expenses</th>
<th>Status</th>
<?php if ($canManageExpenses): ?><th>Action</th><?php endif; ?>
</tr>
</thead>

<tbody>
<?php foreach ($categories as $category): ?>
<tr>
<td>
<strong><?= expenseEscape($category['category_name']) ?></strong>
</td>

<td>
<?= expenseEscape($category['description'] ?: '—') ?>
</td>

<td>
<?= (int)$category['expense_count'] ?>
</td>

<td>
<span class="badge <?= expenseEscape($category['category_status']) ?>">
<?= expenseEscape($category['category_status']) ?>
</span>
</td>

<?php if ($canManageExpenses): ?>
<td>
<form method="POST">
<?= expenseCsrfField() ?>

<input type="hidden" name="action" value="toggle">
<input
type="hidden"
name="id"
value="<?= (int)$category['id'] ?>"
>

<button
type="submit"
class="btn btn-secondary"
>
<?= $category['category_status'] === 'active'
? 'Deactivate'
: 'Activate' ?>
</button>
</form>
</td>
<?php endif; ?>
</tr>
<?php endforeach; ?>

<?php if (!$categories): ?>
<tr>
<td colspan="<?= $canManageExpenses ? 5 : 4 ?>" class="empty">
No categories available.
</td>
</tr>
<?php endif; ?>
</tbody>
</table>
</div>
</div>

<?php expenseFooter(); ?>
