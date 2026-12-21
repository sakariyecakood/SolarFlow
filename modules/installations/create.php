
<?php

require_once __DIR__ . '/common.php';
require_once __DIR__ . '/../../config/permissions.php';

sf_require_permission($pdo, 'installations.manage');

$errors = [];

$projectsStmt = $pdo->query(
"SELECT
p.id,
p.project_code,
p.project_name,
p.project_status,
p.location,
c.full_name AS customer_name
FROM projects p
INNER JOIN customers c ON c.id = p.customer_id
LEFT JOIN installation_jobs i ON i.project_id = p.id
WHERE i.id IS NULL
AND p.project_status NOT IN ('completed', 'cancelled')
ORDER BY p.id DESC"
);

$projects = $projectsStmt->fetchAll();

$projectId = (int)($_GET['project_id'] ?? $_POST['project_id'] ?? 0);
$title = trim((string)($_POST['installation_title'] ?? ''));
$location = trim((string)($_POST['installation_location'] ?? ''));
$start = trim((string)($_POST['scheduled_start'] ?? ''));
$end = trim((string)($_POST['scheduled_end'] ?? ''));
$notes = trim((string)($_POST['notes'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

ins_verify_csrf();

$projectId = filter_var(
$_POST['project_id'] ?? null,
FILTER_VALIDATE_INT
);

if (!$projectId || $projectId < 1) {
$errors[] = 'Please select a valid project.';
}

if ($title === '') {
$errors[] = 'Installation title is required.';
}

if (strlen($title) > 180) {
$errors[] = 'Installation title cannot exceed 180 characters.';
}

if (strlen($location) > 255) {
$errors[] = 'Installation location cannot exceed 255 characters.';
}

if (strlen($notes) > 10000) {
$errors[] = 'Initial notes are too long.';
}

$validateDate = static function (string $date): bool {
if ($date === '') {
return true;
}

$parsed = DateTime::createFromFormat('!Y-m-d', $date);

return $parsed !== false
&& $parsed->format('Y-m-d') === $date;
};

if (!$validateDate($start)) {
$errors[] = 'Please enter a valid scheduled start date.';
}

if (!$validateDate($end)) {
$errors[] = 'Please enter a valid scheduled end date.';
}

if ($start !== '' && $end !== '' && $end < $start) {
$errors[] = 'Scheduled end date cannot be earlier than start date.';
}

if (!$errors) {
try {

$pdo->beginTransaction();

$projectStmt = $pdo->prepare(
"SELECT
p.id,
p.project_code,
p.project_name,
p.project_status,
p.location,
c.full_name AS customer_name
FROM projects p
INNER JOIN customers c ON c.id = p.customer_id
WHERE p.id = ?
LIMIT 1
FOR UPDATE"
);

$projectStmt->execute([(int)$projectId]);
$project = $projectStmt->fetch();

if (!$project) {
throw new RuntimeException(
'Selected project was not found.'
);
}

if (
in_array(
$project['project_status'],
['completed', 'cancelled'],
true
)
) {
throw new RuntimeException(
'A completed or cancelled project cannot receive a new installation.'
);
}

$existingStmt = $pdo->prepare(
"SELECT id
FROM installation_jobs
WHERE project_id = ?
LIMIT 1"
);

$existingStmt->execute([(int)$projectId]);

if ($existingStmt->fetch()) {
throw new RuntimeException(
'An installation record already exists for this project.'
);
}

$code = ins_reference();

$insert = $pdo->prepare(
"INSERT INTO installation_jobs (
installation_code,
project_id,
installation_title,
installation_location,
scheduled_start,
scheduled_end,
installation_status,
progress_percent,
commissioning_notes,
created_by
) VALUES (?, ?, ?, ?, ?, ?, 'planning', 0, ?, ?)"
);

$insert->execute([
$code,
(int)$projectId,
$title,
$location !== '' ? $location : $project['location'],
$start !== '' ? $start : null,
$end !== '' ? $end : null,
$notes !== '' ? $notes : null,
$_SESSION['user_id'] ?? null
]);

$installationId = (int)$pdo->lastInsertId();

$tasks = [
'Site inspection',
'Confirm installation design',
'Prepare solar panels and mounting structure',
'Install mounting structure',
'Install solar panels',
'Install inverter and batteries',
'Complete electrical wiring and protection',
'System testing and commissioning'
];

$taskInsert = $pdo->prepare(
"INSERT INTO installation_checklist (
installation_id,
task_title,
task_status,
sort_order
) VALUES (?, ?, 'pending', ?)"
);

foreach ($tasks as $position => $task) {
$taskInsert->execute([
$installationId,
$task,
$position + 1
]);
}

$pdo->commit();

ins_flash(
'success',
'Installation order created successfully.'
);

ins_redirect('view.php?id=' . $installationId);

} catch (Throwable $e) {

if ($pdo->inTransaction()) {
$pdo->rollBack();
}

error_log(
'Installation creation error: ' . $e->getMessage()
);

$errors[] = $e instanceof RuntimeException
? $e->getMessage()
: 'Could not create installation. Please check the data and try again.';
}
}
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>New Installation | SolarFlow</title>

<style>
*{box-sizing:border-box}
body{margin:0;padding:25px;background:#f4f6fa;font-family:Arial,sans-serif;color:#263247}
.container{max-width:850px;margin:auto}
.panel{background:white;padding:25px;border-radius:10px;box-shadow:0 2px 8px #0000000a}
label{display:block;font-weight:bold;margin:17px 0 7px}
input,select,textarea{width:100%;padding:12px;border:1px solid #d8dee8;border-radius:7px;font:inherit}
textarea{min-height:90px}
.row{display:grid;grid-template-columns:1fr 1fr;gap:15px}
button{border:0;background:#176b45;color:white;padding:12px 20px;border-radius:7px;font-weight:bold;cursor:pointer;margin-top:20px}
.back{color:#176b45;text-decoration:none}
.alert{padding:12px;background:#fff0ef;color:#9b2c2c;border-radius:7px;margin:12px 0}
.muted{color:#718096}
@media(max-width:600px){.row{grid-template-columns:1fr}}
</style>
</head>

<body>
<div class="container">

<p>
<a class="back" href="index.php">← Back to Installations</a>
</p>

<div class="panel">

<h1>Create Installation Order</h1>

<p class="muted">
Create an installation record for an existing solar project.
</p>

<?php foreach ($errors as $error): ?>
<div class="alert"><?= ins_e($error) ?></div>
<?php endforeach; ?>

<?php if (!$projects && $_SERVER['REQUEST_METHOD'] !== 'POST'): ?>

<div class="alert">
There are no eligible projects available. A project may already have an installation record, or may be completed/cancelled.
</div>

<?php else: ?>

<form method="POST">

<input
type="hidden"
name="csrf_token"
value="<?= ins_e(ins_csrf_token()) ?>"
>

<label for="project_id">Select Project *</label>

<select name="project_id" id="project_id" required>
<option value="">Choose a project</option>

<?php foreach ($projects as $project): ?>
<option
value="<?= (int)$project['id'] ?>"
data-title="<?= ins_e($project['project_name']) ?>"
data-location="<?= ins_e($project['location'] ?? '') ?>"
<?= $projectId === (int)$project['id'] ? 'selected' : '' ?>
>
<?= ins_e(
$project['project_code'] . ' - ' .
$project['project_name'] . ' / ' .
$project['customer_name']
) ?>
</option>
<?php endforeach; ?>

</select>

<label for="installation_title">Installation Title *</label>

<input
type="text"
name="installation_title"
id="installation_title"
maxlength="180"
required
value="<?= ins_e($title) ?>"
placeholder="Automatically filled from project name"
>

<label for="installation_location">Installation Location</label>

<input
type="text"
name="installation_location"
id="installation_location"
maxlength="255"
value="<?= ins_e($location) ?>"
placeholder="Automatically filled from project location"
>

<div class="row">

<div>
<label for="scheduled_start">Scheduled Start</label>
<input
type="date"
name="scheduled_start"
id="scheduled_start"
value="<?= ins_e($start) ?>"
>
</div>

<div>
<label for="scheduled_end">Scheduled End</label>
<input
type="date"
name="scheduled_end"
id="scheduled_end"
value="<?= ins_e($end) ?>"
>
</div>

</div>

<label for="notes">Initial Notes</label>

<textarea
name="notes"
id="notes"
maxlength="10000"
placeholder="Write installation instructions or notes..."
><?= ins_e($notes) ?></textarea>

<button type="submit">Create Installation</button>

</form>

<?php endif; ?>

</div>
</div>

<script>
const projectSelect = document.getElementById('project_id');
const titleInput = document.getElementById('installation_title');
const locationInput = document.getElementById('installation_location');

if (projectSelect && titleInput && locationInput) {

function fillProjectDetails() {
const option = projectSelect.options[projectSelect.selectedIndex];

if (!option || !option.value) {
return;
}

if (!titleInput.value.trim()) {
titleInput.value = option.dataset.title || '';
}

if (!locationInput.value.trim()) {
locationInput.value = option.dataset.location || '';
}
}

projectSelect.addEventListener('change', function () {
const option = projectSelect.options[projectSelect.selectedIndex];

if (!option || !option.value) {
return;
}

titleInput.value = option.dataset.title || '';
locationInput.value = option.dataset.location || '';
});

fillProjectDetails();
}
</script>

</body>
</html>
