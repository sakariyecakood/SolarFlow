
<?php

require_once __DIR__ . '/common.php';

/*
|--------------------------------------------------------------------------
| Load Roles
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
SELECT
r.id,
r.role_name,
r.description,
r.created_at,
COUNT(DISTINCT rp.permission_id) AS permission_count,
COUNT(DISTINCT u.id) AS user_count
FROM roles r
LEFT JOIN role_permissions rp
ON rp.role_id = r.id
LEFT JOIN users u
ON u.role_id = r.id
GROUP BY
r.id,
r.role_name,
r.description,
r.created_at
ORDER BY
CASE WHEN r.id = 1 THEN 0 ELSE 1 END,
r.role_name ASC
");

$roles = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Statistics
|--------------------------------------------------------------------------
*/

$totalRoles = count($roles);
$totalPermissions = (int)$pdo->query("
SELECT COUNT(*) FROM permissions
")->fetchColumn();

$totalUsers = (int)$pdo->query("
SELECT COUNT(*) FROM users
")->fetchColumn();

role_header(role_text('Role Management', 'Maamulka Doorarka'));

?>

<div class="card">

<div class="topbar">
<div>
<h2>
<?= role_text('System Roles', 'Doorarka Nidaamka') ?>
</h2>

<p class="subtitle">
<?= role_text(
'Manage system roles and their permissions.',
'Maamul doorarka nidaamka iyo awoodaha loo qoondeeyo.'
) ?>
</p>
</div>

<a class="btn" href="create.php">
+ <?= role_text('Create New Role', 'Samee Role Cusub') ?>
</a>
</div>

<?php role_show_flash(); ?>

<div class="permission-grid">

<div class="permission-item">
<strong><?= role_text('Total Roles', 'Doorarka Guud') ?></strong>
<h2><?= $totalRoles ?></h2>
</div>

<div class="permission-item">
<strong><?= role_text('Available Permissions', 'Awoodaha Jira') ?></strong>
<h2><?= $totalPermissions ?></h2>
</div>

<div class="permission-item">
<strong><?= role_text('System Users', 'Users-ka Nidaamka') ?></strong>
<h2><?= $totalUsers ?></h2>
</div>

</div>

</div>

<div class="card">

<h2><?= role_text('Roles List', 'Liiska Doorarka') ?></h2>

<div class="table-wrap">

<table>

<thead>
<tr>
<th>#</th>
<th><?= role_text('Role Name', 'Magaca Role-ka') ?></th>
<th><?= role_text('Description', 'Faahfaahin') ?></th>
<th><?= role_text('Permissions', 'Awoodaha') ?></th>
<th><?= role_text('Users', 'Users') ?></th>
<th><?= role_text('Created', 'La Sameeyay') ?></th>
<th><?= role_text('Actions', 'Hawlaha') ?></th>
</tr>
</thead>

<tbody>

<?php if (empty($roles)): ?>

<tr>
<td colspan="7">
<?= role_text('No roles found.', 'Wax doorar ah lama helin.') ?>
</td>
</tr>

<?php else: ?>

<?php foreach ($roles as $index => $role): ?>

<tr>

<td><?= $index + 1 ?></td>

<td>
<strong><?= role_h($role['role_name']) ?></strong>

<?php if ((int)$role['id'] === 1): ?>
<br>
<span class="badge">Super Admin</span>
<?php endif; ?>
</td>

<td>
<?= role_h(
$role['description'] ?: '—'
) ?>
</td>

<td>
<span class="badge">
<?= (int)$role['permission_count'] ?>
</span>
</td>

<td>
<?= (int)$role['user_count'] ?>
</td>

<td>
<?= role_h(
$role['created_at']
? date('d M Y', strtotime($role['created_at']))
: '—'
) ?>
</td>

<td>
<div class="actions">

<?php if ((int)$role['id'] === 1): ?>

<span class="badge">
<?= role_text('Protected', 'La Ilaaliyay') ?>
</span>

<?php else: ?>

<a
class="btn"
href="edit.php?id=<?= (int)$role['id'] ?>"
>
<?= role_text('Edit', 'Wax ka beddel') ?>
</a>

<?php endif; ?>

</div>
</td>

</tr>

<?php endforeach; ?>

<?php endif; ?>

</tbody>

</table>

</div>

</div>

<?php role_footer(); ?>
