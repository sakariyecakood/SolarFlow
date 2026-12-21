<?php
require_once __DIR__ . '/common.php';

$stmt = $pdo->query("
    SELECT u.id,u.full_name,u.username,u.email,u.role_id,u.account_status,
           u.preferred_language,u.employee_id,r.role_name,
           e.employee_code,e.position
    FROM users u
    INNER JOIN roles r ON r.id=u.role_id
    LEFT JOIN employees e ON e.id=u.employee_id
    ORDER BY u.id
");
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

ua_header('User Accounts');
?>
<div class="card">
    <div class="top">
        <div><strong><?= count($users) ?> account(s)</strong><p class="muted">Manage login access and assigned roles.</p></div>
        <a class="btn" href="create.php">+ Create User Account</a>
    </div>
    <div class="tablewrap">
    <table>
        <thead><tr><th>User</th><th>Employee</th><th>Role</th><th>Language</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($users as $user): ?>
            <tr>
                <td><strong><?= ua_h($user['full_name']) ?></strong><br><span class="muted">@<?= ua_h($user['username']) ?></span><br><?= ua_h($user['email'] ?? '') ?></td>
                <td><?= ua_h($user['employee_code'] ?? 'Not linked') ?><br><?= ua_h($user['position'] ?? '') ?></td>
                <td><?= ua_h($user['role_name']) ?></td>
                <td><?= $user['preferred_language']==='so'?'Somali':'English' ?></td>
                <td><span class="badge <?= $user['account_status']==='active'?'':'off' ?>"><?= ua_h(ucfirst($user['account_status'])) ?></span></td>
                <td>
                    <?php if ((int)$user['role_id'] !== 1 && (int)$user['id'] !== (int)($_SESSION['user_id'] ?? 0)): ?>
                    <a class="btn small" href="edit.php?id=<?= (int)$user['id'] ?>">Edit</a>
                    <?php else: ?><span class="muted">Protected account</span><?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$users): ?><tr><td colspan="6">No user accounts found.</td></tr><?php endif; ?>
        </tbody>
    </table>
    </div>
</div>
<?php ua_footer(); ?>
