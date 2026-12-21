<?php
require_once __DIR__.'/common.php';
projectRequire('projects.view');
$id=(int)($_GET['id']??0); $p=projectGetById($pdo,$id);
if(!$p){http_response_code(404);exit('Project not found.');}
$flash=projectGetFlash();
projectLayoutStart('Project Details');
if($flash) echo '<div class="alert">'.projectEscape($flash['message']??'').'</div>';
echo '<section class="card"><div class="top"><div><h2>'.projectEscape($p['project_name']).'</h2><p class="muted-text">'.projectEscape($p['project_code']).'</p></div><div class="actions">';
if(projectCan('projects.update')) echo '<a class="btn" href="edit.php?id='.$id.'">Edit Project</a>';
echo '<a class="btn muted" href="materials/index.php?project_id='.$id.'">Materials</a><a class="btn muted" href="history.php?id='.$id.'">Activity History</a><a class="btn muted" href="index.php">Back</a></div></div>';
$fields=['Customer'=>$p['customer_name']??'—','Customer phone'=>$p['customer_phone']??'—','Customer email'=>$p['customer_email']??'—','Type'=>$p['project_type']??'—','Location'=>$p['location']??'—','Capacity'=>($p['system_capacity']??'—').' kW','Status'=>$p['project_status']??'—','Start date'=>$p['start_date']??'—','Expected end'=>$p['expected_end_date']??'—','Description'=>$p['description']??'—'];
echo '<div class="grid">';
foreach($fields as $k=>$v) echo '<div><strong>'.projectEscape($k).'</strong><p>'.nl2br(projectEscape($v)).'</p></div>';
echo '</div></section>';
projectLayoutEnd();
