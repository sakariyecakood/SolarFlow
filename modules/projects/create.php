
<?php

require_once __DIR__ . '/common.php';

projectRequire('projects.create');

/*
|--------------------------------------------------------------------------
| Load Customers
|--------------------------------------------------------------------------
*/

$customers = $pdo->query("
SELECT id, full_name AS customer_name
FROM customers
ORDER BY full_name ASC
")->fetchAll(PDO::FETCH_ASSOC);

$data = [
'project_status' => 'planning'
];

$error = '';

/*
|--------------------------------------------------------------------------
| Handle Form Submission
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

projectVerifyCsrf($_POST['csrf'] ?? null);

$data = $_POST;

$customer = (int) ($_POST['customer_id'] ?? 0);
$name = trim((string) ($_POST['project_name'] ?? ''));
$type = trim((string) ($_POST['project_type'] ?? ''));
$location = trim((string) ($_POST['location'] ?? ''));
$capacity = (float) ($_POST['system_capacity'] ?? 0);
$status = (string) ($_POST['project_status'] ?? 'planning');

$startDate = trim((string) ($_POST['start_date'] ?? ''));
$endDate = trim((string) ($_POST['expected_end_date'] ?? ''));
$description = trim((string) ($_POST['description'] ?? ''));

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

/*
|--------------------------------------------------------------------------
| Verify Customer
|--------------------------------------------------------------------------
*/

$check = $pdo->prepare("
SELECT id
FROM customers
WHERE id = ?
LIMIT 1
");

$check->execute([$customer]);

if (!$check->fetchColumn()) {

$error = 'Customer-ka la doortay lama helin.';

} else {

/*
|--------------------------------------------------------------------------
| Generate Project Code
|--------------------------------------------------------------------------
*/

$code = 'PRJ-' . date('Ymd') . '-' .
strtoupper(bin2hex(random_bytes(3)));

/*
|--------------------------------------------------------------------------
| Insert Project
|--------------------------------------------------------------------------
*/

$q = $pdo->prepare("
INSERT INTO projects (
project_code,
customer_id,
project_name,
project_type,
location,
system_capacity,
start_date,
expected_end_date,
project_status,
description
) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
");

$q->execute([
$code,
$customer,
$name,
$type,
$location,
$capacity,
$startDate !== '' ? $startDate : null,
$endDate !== '' ? $endDate : null,
$status,
$description
]);

projectFlash('success', 'Project-ka waa la sameeyay.');

projectRedirect('index.php');
}
}
}

/*
|--------------------------------------------------------------------------
| Page Layout
|--------------------------------------------------------------------------
*/

projectLayoutStart('Create Project');

if ($error !== '') {
echo '<div class="alert">' .
projectEscape($error) .
'</div>';
}

echo '<section class="card">
<form method="post">

<input type="hidden" name="csrf"
value="' . projectEscape(projectCsrfToken()) . '">';

?>

<label>Customer
<select name="customer_id" required>
<option value="">Choose customer</option>

<?php foreach ($customers as $c): ?>
<option
value="<?= (int) $c['id'] ?>"
<?= (string) ($data['customer_id'] ?? '') === (string) $c['id'] ? 'selected' : '' ?>
>
<?= projectEscape($c['customer_name']) ?>
</option>
<?php endforeach; ?>

</select>
</label>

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
placeholder="Residential / Commercial"
value="<?= projectEscape($data['project_type'] ?? '') ?>"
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

<button type="submit" class="btn">
Save Project
</button>

<a class="btn muted" href="index.php">
Cancel
</a>

</div>

</form>
</section>

<?php

projectLayoutEnd();
