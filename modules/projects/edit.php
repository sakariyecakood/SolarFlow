
<?php

require_once __DIR__ . '/common.php';

projectRequire('projects.update');

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

$project = projectGetById($pdo, $id);

if (!$project) {
http_response_code(404);
exit('Project not found.');
}

/*
|--------------------------------------------------------------------------
| Load Customers
|--------------------------------------------------------------------------
| Database column is full_name, not customer_name.
*/

$customers = $pdo->query("
SELECT id, full_name AS customer_name
FROM customers
ORDER BY full_name ASC
")->fetchAll();

$data = $project;
$error = '';

/*
|--------------------------------------------------------------------------
| Handle Update
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

projectVerifyCsrf($_POST['csrf'] ?? null);

$data = $_POST;

$customer = (int)($_POST['customer_id'] ?? 0);
$name = trim((string)($_POST['project_name'] ?? ''));
$type = trim((string)($_POST['project_type'] ?? ''));
$location = trim((string)($_POST['location'] ?? ''));

$capacity = (float)($_POST['system_capacity'] ?? 0);
$status = (string)($_POST['project_status'] ?? 'planning');

if (
$customer < 1 ||
$name === '' ||
$type === '' ||
$location === '' ||
$capacity <= 0 ||
!in_array($status, projectStatuses(), true)
) {
$error = 'Fadlan si sax ah u buuxi xogta mashruuca.';
} else {

$customerCheck = $pdo->prepare("
SELECT id FROM customers WHERE id = ? LIMIT 1
");

$customerCheck->execute([$customer]);

if (!$customerCheck->fetch()) {
$error = 'Customer-ka la doortay lama helin.';
} else {

$q = $pdo->prepare("
UPDATE projects SET
customer_id = ?,
project_name = ?,
project_type = ?,
location = ?,
system_capacity = ?,
start_date = ?,
expected_end_date = ?,
project_status = ?,
description = ?
WHERE id = ?
");

$q->execute([
$customer,
$name,
$type,
$location,
$capacity,
!empty($_POST['start_date']) ? $_POST['start_date'] : null,
!empty($_POST['expected_end_date']) ? $_POST['expected_end_date'] : null,
$status,
trim((string)($_POST['description'] ?? '')),
$id
]);

projectFlash('success', 'Project-ka waa la cusboonaysiiyay.');

projectRedirect('view.php?id=' . $id);
}
}
}

/*
|--------------------------------------------------------------------------
| Page
|--------------------------------------------------------------------------
*/

projectLayoutStart('Edit Project');

if ($error) {
echo '<div class="alert">'
. projectEscape($error)
. '</div>';
}

echo '<section class="card">';

echo '<form method="post">';

echo '<input type="hidden" name="id" value="' . $id . '">';

echo '<input type="hidden" name="csrf" value="'
. projectEscape(projectCsrfToken())
. '">';

?>

<label>Customer</label>

<select name="customer_id" required>
<option value="">Choose customer</option>

<?php foreach ($customers as $c): ?>

<option
value="<?= (int)$c['id'] ?>"
<?= (string)($data['customer_id'] ?? '') === (string)$c['id'] ? 'selected' : '' ?>
>
<?= projectEscape($c['customer_name']) ?>
</option>

<?php endforeach; ?>

</select>

<div class="grid">

<div>
<label>Project name</label>
<input
name="project_name"
required
maxlength="180"
value="<?= projectEscape($data['project_name'] ?? '') ?>"
>
</div>

<div>
<label>Project type</label>
<input
name="project_type"
required
maxlength="100"
value="<?= projectEscape($data['project_type'] ?? '') ?>"
placeholder="Residential / Commercial"
>
</div>

<div>
<label>Location</label>
<input
name="location"
required
maxlength="180"
value="<?= projectEscape($data['location'] ?? '') ?>"
>
</div>

<div>
<label>System capacity (kW)</label>
<input
type="number"
name="system_capacity"
min="0.01"
step="0.01"
required
value="<?= projectEscape($data['system_capacity'] ?? '') ?>"
>
</div>

<div>
<label>Start date</label>
<input
type="date"
name="start_date"
value="<?= projectEscape($data['start_date'] ?? '') ?>"
>
</div>

<div>
<label>Expected end date</label>
<input
type="date"
name="expected_end_date"
value="<?= projectEscape($data['expected_end_date'] ?? '') ?>"
>
</div>

<div>
<label>Status</label>

<select name="project_status">

<?php foreach (projectStatuses() as $s): ?>

<option
value="<?= projectEscape($s) ?>"
<?= ($data['project_status'] ?? 'planning') === $s ? 'selected' : '' ?>
>
<?= projectEscape(ucwords(str_replace('_', ' ', $s))) ?>
</option>

<?php endforeach; ?>

</select>
</div>

</div>

<label>Description</label>

<textarea name="description" rows="4"><?= projectEscape($data['description'] ?? '') ?></textarea>

<div class="actions">

<button class="btn" type="submit">
Update Project
</button>

<a class="btn muted" href="view.php?id=<?= $id ?>">
Cancel
</a>

</div>

</form>

</section>

<?php

projectLayoutEnd();
