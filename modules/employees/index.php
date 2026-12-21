<?php
require_once __DIR__ . '/common.php';

$stmt = $pdo->query("
    SELECT id, employee_code, first_name, last_name, phone, email,
           position, employment_status, created_at
    FROM employees
    ORDER BY id DESC
");
$employees = $stmt->fetchAll(PDO::FETCH_ASSOC);
$flash = emp_take_flash();
$canManage = emp_can_manage($pdo);
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Employees | SolarFlow</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f4f7fb;color:#172b4d;font:15px Arial,sans-serif}
.wrap{max-width:1180px;margin:35px auto;padding:0 18px}.top{display:flex;justify-content:space-between;align-items:center;gap:15px;flex-wrap:wrap}
h1{margin:0 0 7px}.muted{color:#667085}.btn{display:inline-block;padding:10px 15px;border-radius:7px;background:#176b45;color:#fff;text-decoration:none;border:0;cursor:pointer}
.btn.gray{background:#475467}.btn.red{background:#b42318}.panel{background:#fff;border:1px solid #e5eaf0;border-radius:12px;padding:20px;margin-top:20px;overflow:auto}
table{width:100%;border-collapse:collapse;min-width:780px}th,td{text-align:left;padding:12px;border-bottom:1px solid #edf0f4}th{background:#f8fafc;color:#475467}
.badge{padding:5px 9px;border-radius:20px;background:#dcfae6;color:#067647;font-size:12px}.inactive{background:#fee4e2;color:#b42318}
.alert{padding:12px 15px;border-radius:8px;margin-top:16px;background:#ecfdf3;color:#067647}.alert.error{background:#fef3f2;color:#b42318}
.actions{display:flex;gap:7px;flex-wrap:wrap}.small{font-size:13px}
</style>
</head>
<body><main class="wrap">
<div class="top"><div><h1>Employee Management</h1><div class="muted">Manage your company's employee directory.</div></div>
<div class="actions"><a class="btn gray" href="../../index.php">Dashboard</a>
<?php if ($canManage): ?><a class="btn" href="create.php">+ Add Employee</a><?php endif; ?></div></div>
<?php if ($flash): ?><div class="alert <?= $flash['type']==='error'?'error':'' ?>"><?= emp_escape($flash['message']) ?></div><?php endif; ?>
<section class="panel">
<table><thead><tr><th>Employee</th><th>Code</th><th>Phone</th><th>Email</th><th>Position</th><th>Status</th><?php if($canManage): ?><th>Actions</th><?php endif; ?></tr></thead><tbody>
<?php if (!$employees): ?><tr><td colspan="<?= $canManage?7:6 ?>" class="muted">No employees registered yet.</td></tr><?php endif; ?>
<?php foreach($employees as $e): ?><tr>
<td><strong><?= emp_escape($e['first_name'].' '.$e['last_name']) ?></strong></td>
<td><?= emp_escape($e['employee_code']) ?></td><td><?= emp_escape($e['phone']) ?></td><td><?= emp_escape($e['email']) ?></td>
<td><?= emp_escape($e['position']) ?></td>
<td><span class="badge <?= $e['employment_status']==='active'?'':'inactive' ?>"><?= emp_escape(ucfirst($e['employment_status'])) ?></span></td>
<?php if($canManage): ?><td><div class="actions"><a class="btn gray small" href="edit.php?id=<?= (int)$e['id'] ?>">Edit</a>
<form method="post" action="delete.php" onsubmit="return confirm('Delete this employee record? This cannot be undone.');">
<input type="hidden" name="csrf_token" value="<?= emp_escape(emp_csrf_token()) ?>"><input type="hidden" name="id" value="<?= (int)$e['id'] ?>">
<button class="btn red small" type="submit">Delete</button></form></div></td><?php endif; ?>
</tr><?php endforeach; ?></tbody></table>
</section></main></body></html>
