
<?php

require_once __DIR__ . '/common.php';

/*
|--------------------------------------------------------------------------
| Permission Protection
|--------------------------------------------------------------------------
*/

projectRequire('projects.delete');

/*
|--------------------------------------------------------------------------
| POST Only
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
http_response_code(405);
header('Allow: POST');
exit('Method not allowed.');
}

/*
|--------------------------------------------------------------------------
| CSRF Protection
|--------------------------------------------------------------------------
*/

projectVerifyCsrf($_POST['csrf'] ?? null);

/*
|--------------------------------------------------------------------------
| Validate Project ID
|--------------------------------------------------------------------------
*/

$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
projectFlash('error', 'Project ID sax ma aha.');
projectRedirect('index.php');
}

try {

$pdo->beginTransaction();

/*
|--------------------------------------------------------------------------
| Lock Project Record
|--------------------------------------------------------------------------
*/

$projectQuery = $pdo->prepare("
SELECT id
FROM projects
WHERE id = ?
FOR UPDATE
");

$projectQuery->execute([$id]);

if (!$projectQuery->fetchColumn()) {

$pdo->rollBack();

projectFlash('error', 'Project-ka lama helin.');
projectRedirect('index.php');
}

/*
|--------------------------------------------------------------------------
| Protect Material Issue History
|--------------------------------------------------------------------------
*/

$issueQuery = $pdo->prepare("
SELECT COUNT(*)
FROM project_materials
WHERE project_id = ?
");

$issueQuery->execute([$id]);

$issueCount = (int) $issueQuery->fetchColumn();

/*
|--------------------------------------------------------------------------
| Protect Material Return History
|--------------------------------------------------------------------------
*/

$returnQuery = $pdo->prepare("
SELECT COUNT(*)
FROM project_material_returns
WHERE project_id = ?
");

$returnQuery->execute([$id]);

$returnCount = (int) $returnQuery->fetchColumn();

/*
|--------------------------------------------------------------------------
| Block Deletion When History Exists
|--------------------------------------------------------------------------
*/

if ($issueCount > 0 || $returnCount > 0) {

$pdo->rollBack();

projectFlash(
    'error',
    'Mashruucan lama tirtiri karo: wuxuu leeyahay taariikh materials/returns.'
);

projectRedirect('index.php');
}

/*
|--------------------------------------------------------------------------
| Delete Project
|--------------------------------------------------------------------------
*/

$deleteQuery = $pdo->prepare("
DELETE FROM projects
WHERE id = ?
");

$deleteQuery->execute([$id]);

if ($deleteQuery->rowCount() !== 1) {

$pdo->rollBack();

projectFlash('error', 'Project-ka lama tirtirin.');
projectRedirect('index.php');
}

$pdo->commit();

projectFlash('success', 'Project-ka si guul leh ayaa loo tirtiray.');

} catch (Throwable $e) {

if ($pdo->inTransaction()) {
$pdo->rollBack();
}

error_log('Project deletion error: ' . $e->getMessage());

projectFlash(
'error',
'Project lama tirtirin. Waxaa jira xog kale oo ku xiran ama database constraint.'
);
}

projectRedirect('index.php');
