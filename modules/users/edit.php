<?php
require_once __DIR__ . '/common.php';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) { http_response_code(400); exit('Invalid user account.'); }

$stmt = $pdo->prepare("SELECT id,employee_id,role_id,full_name,username,email,preferred_language,account_status FROM users WHERE id=? LIMIT 1");
$stmt->execute([$id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$user || (int)$user['role_id']===1 || (int)$user['id']===(int)($_SESSION['user_id']??0)) {
    http_response_code(403); exit('This account cannot be edited from this screen.');
}

$roles = $pdo->query("SELECT id,role_name FROM roles WHERE id<>1 ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
$errors = [];

if ($_SERVER['REQUEST_METHOD']==='POST') {
    ua_verify_csrf();
    $roleId = filter_input(INPUT_POST,'role_id',FILTER_VALIDATE_INT);
    $email = trim((string)($_POST['email']??''));
    $language = ($_POST['preferred_language']??'en')==='so'?'so':'en';
    $status = ($_POST['account_status']??'inactive')==='active'?'active':'inactive';
    $password = (string)($_POST['password']??'');
    if (!$roleId || $roleId===1) $errors[]='Select a valid role.';
    if ($email!=='' && !filter_var($email,FILTER_VALIDATE_EMAIL)) $errors[]='Enter a valid email address.';
    if ($password!=='' && strlen($password)<10) $errors[]='A new password must contain at least 10 characters.';
    if (!$errors) {
        try {
            $roleCheck=$pdo->prepare("SELECT id FROM roles WHERE id=? AND id<>1");
            $roleCheck->execute([$roleId]);
            if (!$roleCheck->fetch()) throw new RuntimeException('Selected role is invalid.');
            $dup=$pdo->prepare("SELECT id FROM users WHERE email=? AND email IS NOT NULL AND email<>'' AND id<>? LIMIT 1");
            $dup->execute([$email,$id]);
            if ($email!=='' && $dup->fetch()) throw new RuntimeException('That email is already used by another account.');

            if ($password!=='') {
                $update=$pdo->prepare("UPDATE users SET role_id=?,email=?,preferred_language=?,account_status=?,password=? WHERE id=? AND role_id<>1");
                $update->execute([$roleId,$email!==''?$email:null,$language,$status,password_hash($password,PASSWORD_DEFAULT),$id]);
            } else {
                $update=$pdo->prepare("UPDATE users SET role_id=?,email=?,preferred_language=?,account_status=? WHERE id=? AND role_id<>1");
                $update->execute([$roleId,$email!==''?$email:null,$language,$status,$id]);
            }
            ua_flash('User account updated successfully.');
            ua_redirect('index.php');
        } catch(Throwable $e) { $errors[]=$e->getMessage(); }
    }
    $user['role_id']=$roleId ?: $user['role_id'];
    $user['email']=$email;
    $user['preferred_language']=$language;
    $user['account_status']=$status;
}

ua_header('Edit User Account');
foreach($errors as $error) echo '<div class="notice error">'.ua_h($error).'</div>';
?>
<div class="card">
<form method="post" autocomplete="off">
<input type="hidden" name="csrf_token" value="<?= ua_h(ua_csrf_token()) ?>">
<p><strong><?= ua_h($user['full_name']) ?></strong> · @<?= ua_h($user['username']) ?></p>
<div class="grid">
<div><label>Role *</label><select name="role_id" required><?php foreach($roles as $r): ?><option value="<?= (int)$r['id'] ?>" <?= (int)$user['role_id']===(int)$r['id']?'selected':'' ?>><?= ua_h($r['role_name']) ?></option><?php endforeach; ?></select></div>
<div><label>Email</label><input type="email" name="email" value="<?= ua_h($user['email']??'') ?>"></div>
<div><label>Preferred Language</label><select name="preferred_language"><option value="en" <?= $user['preferred_language']==='en'?'selected':'' ?>>English</option><option value="so" <?= $user['preferred_language']==='so'?'selected':'' ?>>Somali</option></select></div>
<div><label>Account Status</label><select name="account_status"><option value="active" <?= $user['account_status']==='active'?'selected':'' ?>>Active</option><option value="inactive" <?= $user['account_status']==='inactive'?'selected':'' ?>>Inactive</option></select></div>
<div><label>New Password (leave blank to keep current)</label><input type="password" name="password" minlength="10" autocomplete="new-password"></div>
</div>
<div class="actions"><button class="btn" type="submit">Save Changes</button><a class="btn secondary" href="index.php">Cancel</a></div>
</form>
</div>
<?php ua_footer(); ?>
