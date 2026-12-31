<?php
// Pending leave and OT requests that the logged-in manager may decide (read by notify.js every 3 seconds)
require 'config.php';
if(empty($_SESSION['u'])||!in_array($_SESSION['u']['role'],ADMIN_ROLES,true)){http_response_code(401);echo '{"error":"login"}';exit;}
session_write_close();   // do not block other pages while this one runs
header('Content-Type: application/json');
header('Cache-Control: no-store');
$me=(int)$_SESSION['u']['id'];
$R=req_roles($_SESSION['u']['role']);
$out=['user'=>$me,'leave'=>[],'ot'=>[]];
if($R){
  $in="'".implode("','",$R)."'";   // roles come from the constants in config.php
  foreach(rows(q("SELECT l.id,l.type,l.from_date,l.to_date,x.name FROM leave_requests l JOIN users x ON x.id=l.user_id WHERE l.status='Pending' AND x.role IN ($in) AND l.user_id<>? ORDER BY l.id",'i',$me)) as $r)
    $out['leave'][]=['id'=>(int)$r['id'],'text'=>$r['name'].' requested '.$r['type'].' leave ('.date('d/m',strtotime($r['from_date'])).' to '.date('d/m',strtotime($r['to_date'])).')'];
  try{
    foreach(rows(q("SELECT o.id,o.work_date,o.start_time,o.end_time,x.name FROM ot_requests o JOIN users x ON x.id=o.user_id WHERE o.status='Pending' AND x.role IN ($in) AND o.user_id<>? ORDER BY o.id",'i',$me)) as $r)
      $out['ot'][]=['id'=>(int)$r['id'],'text'=>$r['name'].' has an OT request ('.date('d/m',strtotime($r['work_date'])).', '.substr($r['start_time'],0,5).' - '.substr($r['end_time'],0,5).')'];
  }catch(mysqli_sql_exception $x){}
}
echo json_encode($out);