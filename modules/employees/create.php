<?php
require_once __DIR__ . '/common.php';
emp_require_manage($pdo);

$errors = [];
$first = $last = $phone = $email = $position = '';
$salary = '0.00';
$status = 'active';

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
        $code = emp_code();
        $stmt = $pdo->prepare("INSERT INTO employees
            (employee_code, first_name, last_name, phone, email, position, salary, employment_status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$code, $first, $last, $phone ?: null, $email ?: null,
            $position ?: null, number_format((float)$salary, 2, '.', ''), $status]);
        emp_flash('success', 'Employee registered successfully. Employee code: ' . $code);
        emp_redirect('index.php');
    }
}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Add Employee | SolarFlow</title>
<style>
body{margin:0;background:#f4f7fb;font:15px Arial;color:#172b4d}.wrap{max-width:760px;margin:35px auto;padding:0 18px}.card{background:#fff;padding:25px;border:1px solid #e5eaf0;border-radius:12px}
.grid{display:grid;grid-template-columns:1fr 1fr;gap:16px}label{display:block;font-weight:600;margin-bottom:7px}input,select{width:100%;padding:11px;border:1px solid #d0d5dd;border-radius:7px} .field{margin-bottom:16px}.btn{padding:11px 17px;background:#176b45;color:white;border:0;border-radius:7px;text-decoration:none;cursor:pointer}.gray{background:#475467}.error{background:#fef3f2;color:#b42318;padding:12px;border-radius:7px;margin-bottom:14px}
@media(max-width:600px){.grid{grid-template-columns:1fr}}
</style></head><body><main class="wrap"><p><a href="index.php">← Employees</a></p><section class="card"><h1>Add Employee</h1>
<?php if($errors): ?><div class="error"><?php foreach($errors as $error): ?><div><?= emp_escape($error) ?></div><?php endforeach; ?></div><?php endif; ?>
<form method="post"><input type="hidden" name="csrf_token" value="<?= emp_escape(emp_csrf_token()) ?>">
<div class="grid">
<div class="field"><label>First Name *</label><input name="first_name" required maxlength="100" value="<?= emp_escape($first) ?>"></div>
<div class="field"><label>Last Name *</label><input name="last_name" required maxlength="100" value="<?= emp_escape($last) ?>"></div>
<div class="field"><label>Phone</label><input name="phone" maxlength="30" value="<?= emp_escape($phone) ?>"></div>
<div class="field"><label>Email</label><input type="email" name="email" maxlength="150" value="<?= emp_escape($email) ?>"></div>
<div class="field"><label>Position</label><input name="position" maxlength="100" value="<?= emp_escape($position) ?>"></div>
<div class="field"><label>Salary (USD)</label><input type="number" name="salary" min="0" step="0.01" value="<?= emp_escape($salary) ?>"></div>
<div class="field"><label>Employment Status</label><select name="employment_status"><option value="active" <?= $status==='active'?'selected':'' ?>>Active</option><option value="inactive" <?= $status==='inactive'?'selected':'' ?>>Inactive</option></select></div>
</div><button class="btn" type="submit">Save Employee</button> <a class="btn gray" href="index.php">Cancel</a></form></section></main></body></html>
