<?php
require_once __DIR__ . '/common.php';

$employees = $pdo->query("
    SELECT e.id,e.employee_code,e.first_name,e.last_name,e.position
    FROM employees e
    LEFT JOIN users u ON u.employee_id=e.id
    WHERE e.employment_status='active' AND u.id IS NULL
    ORDER BY e.first_name,e.last_name
")->fetchAll(PDO::FETCH_ASSOC);
$roles = $pdo->query("SELECT id,role_name FROM roles WHERE id<>1 ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ua_verify_csrf();
    $employeeId = filter_input(INPUT_POST, 'employee_id', FILTER_VALIDATE_INT);
    $roleId = filter_input(INPUT_POST, 'role_id', FILTER_VALIDATE_INT);
    $username = trim((string)($_POST['username'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $confirm = (string)($_POST['confirm_password'] ?? '');
    $language = ($_POST['preferred_language'] ?? 'en') === 'so' ? 'so' : 'en';

    if (!$employeeId) $errors[] = 'Choose an employee to link to this account.';
    if (!$roleId || $roleId === 1) $errors[] = 'Choose a valid non-Super Admin role.';
    if (!preg_match('/^[a-zA-Z0-9._-]{4,50}$/', $username)) $errors[] = 'Username must be 4–50 characters and use letters, numbers, dots, underscores or hyphens.';
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid email address.';
    if (strlen($password) < 10) $errors[] = 'Password must contain at least 10 characters.';
    if ($password !== $confirm) $errors[] = 'Passwords do not match.';

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            $emp = $pdo->prepare("SELECT id,first_name,last_name,email FROM employees WHERE id=? AND employment_status='active' FOR UPDATE");
            $emp->execute([$employeeId]);
            $employee = $emp->fetch(PDO::FETCH_ASSOC);
            if (!$employee) throw new RuntimeException('The selected employee is not active or no longer exists.');

            $check = $pdo->prepare("SELECT id FROM users WHERE employee_id=? OR username=? OR (email IS NOT NULL AND email<>'') AND email=? LIMIT 1");
            $check->execute([$employeeId,$username,$email]);
            if ($check->fetch()) throw new RuntimeException('This employee, username or email is already linked to an account.');

            $roleCheck = $pdo->prepare("SELECT id FROM roles WHERE id=? AND id<>1");
            $roleCheck->execute([$roleId]);
            if (!$roleCheck->fetch()) throw new RuntimeException('Selected role is invalid.');

            $fullName = trim($employee['first_name'].' '.$employee['last_name']);
            $accountEmail = $email !== '' ? $email : null;
            $insert = $pdo->prepare("
                INSERT INTO users
                    (employee_id,role_id,full_name,username,email,password,preferred_language,account_status)
                VALUES (?,?,?,?,?,?,?,'active')
            ");
            $insert->execute([
                $employeeId,$roleId,$fullName,$username,$accountEmail,
                password_hash($password,PASSWORD_DEFAULT),$language
            ]);
            $pdo->commit();
            ua_flash('User account created successfully. Share the login details with the employee securely.');
            ua_redirect('index.php');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = $e instanceof PDOException && $e->getCode()==='23000'
                ? 'Username, email or employee is already in use.'
                : $e->getMessage();
        }
    }
}

ua_header('Create User Account');
foreach ($errors as $error) echo '<div class="notice error">'.ua_h($error).'</div>';
?>
<div class="card">
<form method="post" autocomplete="off">
<input type="hidden" name="csrf_token" value="<?= ua_h(ua_csrf_token()) ?>">
<div class="grid">
<div><label>Employee *</label><select name="employee_id" required><option value="">Select employee</option><?php foreach($employees as $e): ?><option value="<?= (int)$e['id'] ?>" <?= (string)($_POST['employee_id']??'')===(string)$e['id']?'selected':'' ?>><?= ua_h($e['first_name'].' '.$e['last_name'].' — '.$e['employee_code'].' — '.$e['position']) ?></option><?php endforeach; ?></select></div>
<div><label>Role *</label><select name="role_id" required><option value="">Select role</option><?php foreach($roles as $r): ?><option value="<?= (int)$r['id'] ?>" <?= (string)($_POST['role_id']??'')===(string)$r['id']?'selected':'' ?>><?= ua_h($r['role_name']) ?></option><?php endforeach; ?></select></div>
<div><label>Username *</label><input name="username" required minlength="4" maxlength="50" value="<?= ua_h($_POST['username']??'') ?>" autocomplete="off"></div>
<div><label>Email</label><input type="email" name="email" value="<?= ua_h($_POST['email']??'') ?>"></div>
<div><label>Password *</label><input type="password" name="password" required minlength="10" autocomplete="new-password"></div>
<div><label>Confirm Password *</label><input type="password" name="confirm_password" required minlength="10" autocomplete="new-password"></div>
<div><label>Preferred Language</label><select name="preferred_language"><option value="en">English</option><option value="so">Somali</option></select></div>
</div>
<p class="muted">Only active employees without an existing login account are listed. Super Admin cannot be assigned here.</p>
<div class="actions"><button class="btn" type="submit">Create Account</button><a class="btn secondary" href="index.php">Cancel</a></div>
</form>
</div>
<?php ua_footer(); ?>
