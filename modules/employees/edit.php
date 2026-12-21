<?php
require_once __DIR__ . '/common.php';
emp_require_manage($pdo);
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id < 1) { http_response_code(400); exit('Invalid employee ID.'); }
$stmt = $pdo->prepare("SELECT * FROM employees WHERE id=?");
$stmt->execute([$id]); $employee = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$employee) { http_response_code(404); exit('Employee not found.'); }

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    emp_verify_csrf();
    $first = trim($_POST['first_name'] ?? '');
    $last = trim($_POST['last_name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $position = trim($_POST['position'] ?? '');
    $salary = trim($_POST['salary'] ?? '0');
    $status = $_POST['employment_status'] ?? 'active';

    if ($first === '' || $last === '') $errors[] = 'First name and last name are required.';
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid email address.';
    if (!is_numeric($salary) || (float)$salary < 0) $errors[] = 'Salary must be zero or a positive amount.';
    if (!in_array($status, ['active','inactive'], true)) $errors[] = 'Invalid employment status.';

    if (!$errors) {
        $update = $pdo->prepare("UPDATE employees SET first_name=?, last_name=?, phone=?, email=?, position=?, salary=?, employment_status=? WHERE id=?");
        $update->execute([$first, $last, $phone ?: null, $email ?: null, $position ?: null,
            number_format((float)$salary, 2, '.', ''), $status, $id]);
        emp_flash('success', 'Employee details updated.');
        emp_redirect('index.php');
    }
    $employee = array_merge($employee, [
        'first_name'=>$first,'last_name'=>$last,'phone'=>$phone,'email'=>$email,
        'position'=>$position,'salary'=>$salary,'employment_status'=>$status
    ]);
}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Edit Employee | SolarFlow</title>
<style>
body{margin:0;background:#f4f7fb;font:15px Arial;color:#172b4d}.wrap{max-width:760px;margin:35px auto;padding:0 18px}.card{background:#fff;padding:25px;border:1px solid #e5eaf0;border-radius:12px}.grid{display:grid;grid-template-columns:1fr 1fr;gap:16px}label{display:block;font-weight:600;margin-bottom:7px}input,select{width:100%;padding:11px;border:1px solid #d0d5dd;border-radius:7px;box-sizing:border-box}.field{margin-bottom:16px}.btn{padding:11px 17px;background:#176b45;color:white;border:0;border-radius:7px;text-decoration:none;cursor:pointer}.gray{background:#475467}.error{background:#fef3f2;color:#b42318;padding:12px;border-radius:7px;margin-bottom:14px}@media(max-width:600px){.grid{grid-template-columns:1fr}}
</style></head><body><main class="wrap"><p><a href="index.php">← Employees</a></p><section class="card"><h1>Edit Employee</h1><p>Employee code: <strong><?= emp_escape($employee['employee_code']) ?></strong></p>
<?php if($errors): ?><div class="error"><?php foreach($errors as $error): ?><div><?= emp_escape($error) ?></div><?php endforeach; ?></div><?php endif; ?>
<form method="post"><input type="hidden" name="csrf_token" value="<?= emp_escape(emp_csrf_token()) ?>"><div class="grid">
<div class="field"><label>First Name *</label><input name="first_name" required value="<?= emp_escape($employee['first_name']) ?>"></div>
<div class="field"><label>Last Name *</label><input name="last_name" required value="<?= emp_escape($employee['last_name']) ?>"></div>
<div class="field"><label>Phone</label><input name="phone" value="<?= emp_escape($employee['phone']) ?>"></div>
<div class="field"><label>Email</label><input type="email" name="email" value="<?= emp_escape($employee['email']) ?>"></div>
<div class="field"><label>Position</label><input name="position" value="<?= emp_escape($employee['position']) ?>"></div>
<div class="field"><label>Salary (USD)</label><input type="number" min="0" step="0.01" name="salary" value="<?= emp_escape($employee['salary']) ?>"></div>
<div class="field"><label>Status</label><select name="employment_status"><option value="active" <?= $employee['employment_status']==='active'?'selected':'' ?>>Active</option><option value="inactive" <?= $employee['employment_status']==='inactive'?'selected':'' ?>>Inactive</option></select></div>
</div><button class="btn">Update Employee</button> <a class="btn gray" href="index.php">Cancel</a></form></section></main></body></html>
