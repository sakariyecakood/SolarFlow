
<?php

require_once __DIR__ . '/common.php';

$errors = [];
$roleName = '';
$description = '';
$selectedPermissions = [];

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

/*
|--------------------------------------------------------------------------
| Group Permissions
|--------------------------------------------------------------------------
*/

$groupedPermissions = [];

foreach ($permissions as $permission) {
$module = $permission['module_name'] ?: 'General';
$groupedPermissions[$module][] = $permission;
}

/*
|--------------------------------------------------------------------------
| Process Form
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
| CSRF
|--------------------------------------------------------------------------
*/

if (!role_verify_csrf($_POST['csrf_token'] ?? '')) {
$errors[] = role_text(
'Your session expired. Please refresh and try again.',
'Session-kaagu wuu dhacay. Fadlan bogga cusboonaysii oo isku day mar kale.'
);
}

/*
|--------------------------------------------------------------------------
| Validate Role Name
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

/*
|--------------------------------------------------------------------------
| Validate Permissions
|--------------------------------------------------------------------------
*/

foreach ($selectedPermissions as $permissionId) {
if (!in_array($permissionId, $validPermissionIds, true)) {
$errors[] = role_text(
'One or more selected permissions are invalid.',
'Qaar ka mid ah permissions-ka aad dooratay sax ma aha.'
);
break;
}
}

/*
|--------------------------------------------------------------------------
| Save Role
|--------------------------------------------------------------------------
*/

if (empty($errors)) {

try {

$pdo->beginTransaction();

/*
| Check duplicate role name
*/

$check = $pdo->prepare("
SELECT id
FROM roles
WHERE LOWER(role_name) = LOWER(:role_name)
LIMIT 1
FOR UPDATE
");

$check->execute([
'role_name' => $roleName
]);

if ($check->fetchColumn()) {
throw new DomainException(
role_text(
'This role name already exists.',
'Magacan role-ka horay ayuu u jiray.'
)
);
}

/*
| Insert Role
*/

$insert = $pdo->prepare("
INSERT INTO roles (
role_name,
description
) VALUES (
:role_name,
:description
)
");

$insert->execute([
'role_name' => $roleName,
'description' => $description !== '' ? $description : null
]);

$newRoleId = (int) $pdo->lastInsertId();

/*
| Assign Permissions
*/

if (!empty($selectedPermissions)) {

$assign = $pdo->prepare("
INSERT INTO role_permissions (
role_id,
permission_id
) VALUES (
:role_id,
:permission_id
)
");

foreach ($selectedPermissions as $permissionId) {
$assign->execute([
'role_id' => $newRoleId,
'permission_id' => $permissionId
]);
}
}

$pdo->commit();

role_flash(
'success',
role_text(
'Role created successfully.',
'Role-ka si guul leh ayaa loo sameeyay.'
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
'SolarFlow role creation database error: ' .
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
'SolarFlow role creation error: ' .
$e->getMessage()
);

$errors[] = role_text(
'Something went wrong. Please try again.',
'Cilad ayaa dhacday. Fadlan mar kale isku day.'
);
}
}
}

role_header(role_text('Create New Role', 'Samee Role Cusub'));

?>

<div class="card">

<h2><?= role_text('Role Information', 'Macluumaadka Role-ka') ?></h2>

<?php if (!empty($errors)): ?>

<div class="alert error">

<strong>
<?= role_text('Please fix the following:', 'Fadlan sax arrimahan:') ?>
</strong>

<ul>
<?php foreach ($errors as $error): ?>
<li><?= role_h($error) ?></li>
<?php endforeach; ?>
</ul>

</div>

<?php endif; ?>

<form method="POST" action="">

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
placeholder="Example: Project Manager"
>

<label>
<?= role_text('Description', 'Faahfaahin') ?>
</label>

<textarea
name="description"
rows="3"
maxlength="255"
placeholder="<?= role_text(
'Describe what this role does...',
'Sharax shaqada role-kan...'
) ?>"
><?= role_h($description) ?></textarea>

<hr style="margin:25px 0;border:0;border-top:1px solid #e2e8f0;">

<h2>
<?= role_text('Assign Permissions', 'Dooro Awoodaha') ?>
</h2>

<p class="subtitle">
<?= role_text(
'Select only the permissions this role needs.',
'Dooro awoodaha uu role-kani dhab ahaan u baahan yahay.'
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
<?= role_text('Save Role', 'Kaydi Role-ka') ?>
</button>

<a href="index.php" class="btn btn-secondary">
<?= role_text('Cancel', 'Ka noqo') ?>
</a>

</div>

</form>

</div>

<?php role_footer(); ?>
