<?php
require_once __DIR__ . '/../common.php';
require_once __DIR__ . '/../../../config/permissions.php';
sf_require_permission($pdo, 'employees.manage');
$errors=[];
$first=trim((string)($_POST['first_name']??''));$last=trim((string)($_POST['last_name']??''));
$phone=trim((string)($_POST['phone']??''));$email=trim((string)($_POST['email']??''));
$position=trim((string)($_POST['position']??''));
if($_SERVER['REQUEST_METHOD']==='POST'){
    ins_verify_csrf();
    if($first===''||$last==='')$errors[]='First name and last name are required.';
    if($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))$errors[]='Enter a valid email address.';
    if(!$errors){
        try{
            $code='EMP-'.date('Ymd').'-'.strtoupper(bin2hex(random_bytes(3)));
            $stmt=$pdo->prepare("INSERT INTO employees(employee_code,first_name,last_name,phone,email,position,employment_status)
                VALUES(?,?,?,?,?,?,'active')");
            $stmt->execute([$code,$first,$last,$phone?:null,$email?:null,$position?:null]);
            ins_flash('success','Employee registered successfully.');
            ins_redirect('index.php');
        }catch(Throwable $e){error_log('Employee create: '.$e->getMessage());$errors[]='Could not register employee. Check whether the email or employee code conflicts.';}
    }
}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Register Employee</title>
<style>body{font-family:Arial;background:#f4f6fa;color:#263247;padding:24px}.wrap{max-width:650px;margin:auto}.card{background:#fff;padding:22px;border-radius:10px}
label{display:block;font-weight:bold;margin:14px 0 6px}input{width:100%;padding:11px;border:1px solid #d8dee8;border-radius:7px;box-sizing:border-box}
button,a{display:inline-block;margin-top:18px;background:#176b45;color:white;padding:11px 15px;border:0;border-radius:7px;text-decoration:none;cursor:pointer}.err{background:#fff0ef;padding:10px;margin:8px 0;border-radius:6px}</style></head><body><main class="wrap"><p><a href="index.php">← Employees</a></p><section class="card"><h1>Register Employee</h1>
<?php foreach($errors as $e):?><div class="err"><?=ins_e($e)?></div><?php endforeach;?>
<form method="post"><input type="hidden" name="csrf_token" value="<?=ins_e(ins_csrf_token())?>">
<label>First Name *</label><input name="first_name" maxlength="100" required value="<?=ins_e($first)?>">
<label>Last Name *</label><input name="last_name" maxlength="100" required value="<?=ins_e($last)?>">
<label>Phone</label><input name="phone" maxlength="30" value="<?=ins_e($phone)?>">
<label>Email</label><input type="email" name="email" maxlength="150" value="<?=ins_e($email)?>">
<label>Position</label><input name="position" maxlength="100" placeholder="Solar Technician, Electrician, Supervisor..." value="<?=ins_e($position)?>">
<button type="submit">Save Employee</button></form></section></main></body></html>
