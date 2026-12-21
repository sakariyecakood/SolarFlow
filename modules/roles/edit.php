
<?php

require_once __DIR__ . '/common.php';

/*
|--------------------------------------------------------------------------
| Validate Role ID
|--------------------------------------------------------------------------
*/

$rawId = $_GET['id'] ?? '';

$roleId = (
is_scalar($rawId) &&
filter_var($rawId, FILTER_VALIDATE_INT) !== false
) ? (int) $rawId : 0;

if ($roleId < 1) {
role_flash(
'error',
role_text('Invalid role ID.', 'Role ID sax ma aha.')
);

role_redirect('index.php');
}

/*
|--------------------------------------------------------------------------
| Protect Super Admin
|--------------------------------------------------------------------------
*/

if ($roleId === 1) {
role_flash(
'error',
role_text(
'The Super Admin role is protected and cannot be edited.',
'Super Admin waa role la ilaaliyay, waxna lagama beddeli karo.'
)
);

role_redirect('index.php');
}

/*
|--------------------------------------------------------------------------
| Load Role
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
SELECT id, role_name, description
FROM roles
WHERE id = :id
LIMIT 1
");

$stmt->execute([
'id' => $roleId
]);

$role = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$role) {
role_flash(
'error',
role_text('Role not found.', 'Role-ka lama helin.')
);

role_redirect('index.php');
}

/*
|--------------------------------------------------------------------------
| Load Permissions
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
SELECT id, permission_key, permission_name, module_name, description
FROM permissions
ORDER BY module_name ASC, permission_name ASC
");

$permissions = $stmt->fetchAll(PDO::FETCH_ASSOC);

$validPermissionIds = array_map(
'intval',
array_column($permissions, 'id')
);

$groupedPermissions = [];

foreach ($permissions as $permission) {
$module = $permission['module_name'] ?: 'General';
$groupedPermissions[$module][] = $permission;
}

/*
|--------------------------------------------------------------------------
| Load Assigned Permissions
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
SELECT permission_id
FROM role_permissions
WHERE role_id = :role_id
");

$stmt->execute([
'role_id' => $roleId
]);

$selectedPermissions = array_map(
'intval',
$stmt->fetchAll(PDO::FETCH_COLUMN)
);

$roleName = $role['role_name'];
$description = $role['description'] ?? '';
$errors = [];

/*
|--------------------------------------------------------------------------
| Handle Update
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

$roleName = trim($_POST['role_name'] ?? '');
$description = trim($_POST['description'] ?? '');

$rawPermissions = $_POST['permissions'] ?? [];

if (!is_array($rawPermissions)) {
$rawPermissions = [];
}

$selectedPermissions = array_values(array_unique(
array_filter(
array_map('intval', $rawPermissions),
function ($id) {
return $id > 0;
}
)
));

/*
|--------------------------------------------------------------------------
| CSRF Validation
|--------------------------------------------------------------------------
*/

if (!role_verify_csrf($_POST['csrf_token'] ?? '')) {
$errors[] = role_text(
'Your session expired. Please refresh and try again.',
'Session-kaagu wuu dhacay. Fadlan bogga cusboonaysii.'
);
}

/*
|--------------------------------------------------------------------------
| Validate Input
|--------------------------------------------------------------------------
*/

if ($roleName === '') {
$errors[] = role_text(
'Role name is required.',
'Magaca role-ka waa waajib.'
);
} elseif (mb_strlen($roleName, 'UTF-8') > 50) {
$errors[] = role_text(
'Role name cannot exceed 50 characters.',
'Magaca role-ku kama badnaan karo 50 xaraf.'
);
}

if (mb_strlen($description, 'UTF-8') > 255) {
$errors[] = role_text(
'Description cannot exceed 255 characters.',
'Faahfaahintu kama badnaan karto 255 xaraf.'
);
}

foreach ($selectedPermissions as $permissionId) {
if (!in_array($permissionId, $validPermissionIds, true)) {
$errors[] = role_text(
'One or more permissions are invalid.',
'Qaar ka mid ah permissions-ka sax ma aha.'
);
break;
}
}

/*
|--------------------------------------------------------------------------
| Save Changes
|--------------------------------------------------------------------------
*/

if (empty($errors)) {

try {

$pdo->beginTransaction();

/*
| Lock and verify role
*/

$lock = $pdo->prepare("
SELECT id
FROM roles
WHERE id = :id
FOR UPDATE
");

$lock->execute([
'id' => $roleId
]);

if (!$lock->fetchColumn()) {
throw new DomainException(
role_text(
'Role no longer exists.',
'Role-kan hadda ma jiro.'
)
);
}

/*
| Check duplicate name
*/

$check = $pdo->prepare("
SELECT id
FROM roles
WHERE LOWER(role_name) = LOWER(:role_name)
AND id != :id
LIMIT 1
");

$check->execute([
'role_name' => $roleName,
'id' => $roleId
]);

if ($check->fetchColumn()) {
throw new DomainException(
role_text(
'Another role already uses this name.',
'Role kale ayaa isticmaalaya magacan.'
)
);
}

/*
| Update role
*/

$update = $pdo->prepare("
UPDATE roles
SET
role_name = :role_name,
description = :description
WHERE id = :id
");

$update->execute([
'role_name' => $roleName,
'description' => $description !== '' ? $description : null,
'id' => $roleId
]);

/*
| Replace assigned permissions
*/

$delete = $pdo->prepare("
DELETE FROM role_permissions
WHERE role_id = :role_id
");

$delete->execute([
'role_id' => $roleId
]);

if (!empty($selectedPermissions)) {

$insert = $pdo->prepare("
INSERT INTO role_permissions (
role_id,
permission_id
) VALUES (
:role_id,
:permission_id
)
");

foreach ($selectedPermissions as $permissionId) {
$insert->execute([
'role_id' => $roleId,
'permission_id' => $permissionId
]);
}
}

$pdo->commit();

role_flash(
'success',
role_text(
'Role updated successfully.',
'Role-ka si guul leh ayaa loo cusboonaysiiyay.'
)
);

role_redirect('index.php');

} catch (DomainException $e) {

if ($pdo->inTransaction()) {
$pdo->rollBack();
}

$errors[] = $e->getMessage();

} catch (PDOException $e) {

if ($pdo->inTransaction()) {
$pdo->rollBack();
}

error_log(
'SolarFlow role update database error: ' .
$e->getMessage()
);

$errors[] = role_text(
'A database error occurred. Please try again.',
'Cilad database ayaa dhacday. Fadlan mar kale isku day.'
);

} catch (Throwable $e) {

if ($pdo->inTransaction()) {
$pdo->rollBack();
}

error_log(
'SolarFlow role update error: ' .
$e->getMessage()
);

$errors[] = role_text(
'Something went wrong. Please try again.',
'Cilad ayaa dhacday. Fadlan mar kale isku day.'
);
}
}
}

role_header(role_text('Edit Role', 'Wax ka beddel Role-ka'));

?>

<div class="card">

<h2>
<?= role_text('Role Information', 'Macluumaadka Role-ka') ?>
</h2>

<?php if (!empty($errors)): ?>

<div class="alert error">

<strong>
<?= role_text(
'Please fix the following:',
'Fadlan sax arrimahan:'
) ?>
</strong>

<ul>
<?php foreach ($errors as $error): ?>
<li><?= role_h($error) ?></li>
<?php endforeach; ?>
</ul>

</div>

<?php endif; ?>

<form method="POST" action="edit.php?id=<?= $roleId ?>">

<input
type="hidden"
name="csrf_token"
value="<?= role_h(role_csrf_token()) ?>"
>

<label>
<?= role_text('Role Name', 'Magaca Role-ka') ?> *
</label>

<input
type="text"
name="role_name"
maxlength="50"
required
value="<?= role_h($roleName) ?>"
>

<label>
<?= role_text('Description', 'Faahfaahin') ?>
</label>

<textarea
name="description"
rows="3"
maxlength="255"
><?= role_h($description) ?></textarea>

<hr style="margin:25px 0;border:0;border-top:1px solid #e2e8f0;">

<h2>
<?= role_text('Manage Permissions', 'Maamul Awoodaha') ?>
</h2>

<p class="subtitle">
<?= role_text(
'Checked permissions are assigned to this role.',
'Awoodaha calaamadaysan ayaa role-kan loo qoondeeyay.'
) ?>
</p>

<?php foreach ($groupedPermissions as $module => $modulePermissions): ?>

<div style="margin-top:25px;">

<h3>
<?= role_h(ucwords(str_replace('_', ' ', $module))) ?>
</h3>

<div class="permission-grid">

<?php foreach ($modulePermissions as $permission): ?>

<div class="permission-item">

<label>

<input
type="checkbox"
name="permissions[]"
value="<?= (int) $permission['id'] ?>"
<?= in_array(
(int) $permission['id'],
$selectedPermissions,
true
) ? 'checked' : '' ?>
>

<span>

<strong>
<?= role_h($permission['permission_name']) ?>
</strong>

<br>

<small style="color:#64748b;">
<?= role_h($permission['permission_key']) ?>
</small>

</span>

</label>

</div>

<?php endforeach; ?>

</div>

</div>

<?php endforeach; ?>

<div class="actions" style="margin-top:30px;">

<button type="submit" class="btn">
<?= role_text('Save Changes', 'Kaydi Isbeddellada') ?>
</button>

<a href="index.php" class="btn btn-secondary">
<?= role_text('Cancel', 'Ka noqo') ?>
</a>

</div>

</form>

</div>

<?php role_footer(); ?>
