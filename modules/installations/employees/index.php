<?php
require_once __DIR__ . '/../common.php';
require_once __DIR__ . '/../../../config/permissions.php';
sf_require_permission($pdo, 'employees.view');
$rows = $pdo->query("SELECT id,employee_code,first_name,last_name,phone,email,position,employment_status
    FROM employees ORDER BY id DESC")->fetchAll();
$flash = ins_get_flash();
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Employees | SolarFlow</title><style>
body{font-family:Arial;background:#f4f6fa;color:#263247;margin:0;padding:24px}.wrap{max-width:1100px;margin:auto}
.card{background:#fff;border:1px solid #e4e9f0;border-radius:10px;padding:20px;margin-bottom:16px}
a,button{background:#176b45;color:#fff;padding:10px 14px;border-radius:7px;text-decoration:none;border:0;cursor:pointer}
table{width:100%;border-collapse:collapse;min-width:700px}th,td{text-align:left;padding:11px;border-bottom:1px solid #eee;font-size:13px}
.scroll{overflow:auto}.muted{color:#718096}.notice{padding:12px;background:#e8f5ee;border-radius:7px;margin-bottom:12px}
</style></head><body><main class="wrap"><p><a href="../index.php">← Installations</a> <a href="create.php">+ Register Employee</a></p>
<section class="card"><h1>Employees</h1><p class="muted">Register active staff before assigning installation technicians.</p>
<?php if($flash): ?><div class="notice"><?=ins_e($flash['message'])?></div><?php endif; ?>
<?php if(!$rows): ?><p>No employees registered yet.</p><?php else: ?><div class="scroll"><table><thead><tr><th>Employee</th><th>Code</th><th>Position</th><th>Phone</th><th>Email</th><th>Status</th></tr></thead><tbody>
<?php foreach($rows as $r): ?><tr><td><?=ins_e($r['first_name'].' '.$r['last_name'])?></td><td><?=ins_e($r['employee_code'])?></td><td><?=ins_e($r['position']??'-')?></td><td><?=ins_e($r['phone']??'-')?></td><td><?=ins_e($r['email']??'-')?></td><td><?=ins_e(ucfirst($r['employment_status']))?></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?></section></main></body></html>
