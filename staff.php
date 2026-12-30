<?php
require 'config.php';need('staff');

require 'leave_ui.php';
$me=$_SESSION['u'];$p=$_GET['p']??'apply';$msg='';
$LT=rows(q('SELECT code,name FROM leave_types WHERE active=1 ORDER BY sort,code'));$codes=array_column($LT,'code');
if(isset($_GET['lt'])){session_write_close();header('Content-Type: application/json');header('Cache-Control: no-store');echo json_encode($LT);exit;}   // live list of leave types
if(isset($_GET['doc']))doc_send((int)$_GET['doc'],(int)$me['id']);   // staff can only open their own document
if($_SERVER['REQUEST_METHOD']==='POST'){
  if(($_POST['a']??'')==='uname'){chk();$un=trim($_POST['un']??'');   // staff may change their username only (the password is set by the admin)
    if(!preg_match('/^[A-Za-z0-9._-]{3,30}$/',$un))$msg='Username must be 3 to 30 letters, numbers, dot, dash or underscore';
    elseif(rows(q('SELECT id FROM users WHERE username=? AND id<>?','si',$un,$me['id'])))$msg='That username is already taken';
    else{q('UPDATE users SET username=? WHERE id=?','si',$un,$me['id']);$_SESSION['flash']='Username changed. Use the new one next time you log in.';header('Location: staff.php?p=settings');exit;}
  }elseif(in_array($_POST['a']??'',['ot_apply','ot_cancel'],true))$msg=ot_post($me,'staff.php?p=ot');
  else $msg=leave_post($me,$LT,'staff.php?p=apply','staff.php?p=mine');
}
function acct_card($uid){$U=rows(q('SELECT name,username FROM users WHERE id=?','i',$uid))[0]??null;if(!$U)return;?>
<div class="card" style="max-width:520px;margin:24px auto">
<h2>My Account (Change Username)</h2>
<form method="post"><?=csrf()?><input type="hidden" name="a" value="uname">
<label for="nm">Name</label><input id="nm" value="<?=e($U['name'])?>" disabled>
<label for="un">Username (used to log in)</label><input id="un" name="un" value="" placeholder="Type your new username" required minlength="3" maxlength="30" pattern="[A-Za-z0-9._-]+" autocomplete="username">
<p class="mut" style="font-size:13px;margin:8px 0 0">Letters, numbers, dot, dash and underscore only (3 to 30 characters). The password is set by the admin and cannot be changed here.</p>
<button class="btn">Save username</button></form></div>
<?php }
if(!empty($_SESSION['flash'])){$msg=$_SESSION['flash'];unset($_SESSION['flash']);}
head('Staff','staff.php',['apply'=>'Apply for Leave','ot'=>'Overtime','mine'=>'My Records','settings'=>'Settings'],$p);
if($msg)echo '<div class="msg">'.e($msg).'</div>';
if($p==='ot'){ot_page($me['id']);}elseif($p==='settings'){acct_card($me['id']);}elseif($p==='apply'){bal_card($me['id']);leave_form($LT,$me['role'],'staff.php?lt=1');}else{

 // attendance this month + approved half-day leave of that date (lh = AM or PM)
 $A=null;
 foreach(["(SELECT l.half FROM leave_requests l WHERE l.user_id=a.user_id AND l.status='Approved' AND l.half IS NOT NULL AND a.work_date BETWEEN l.from_date AND l.to_date LIMIT 1)","NULL"] as $lh){
  try{
   $A=rows(q("SELECT a.*,$lh AS lh FROM attendance a WHERE a.user_id=? AND a.work_date>=? ORDER BY a.work_date DESC",'is',$me['id'],date('Y-m-01')));
   break;
  }catch(mysqli_sql_exception $x){}   // 'half' column missing: fall back to no half-day info
 }
 $A=$A?:[];

 $th=0;$to=0;foreach($A as $a){$th+=(float)$a['hours'];$to+=(float)($a['overtime']??0);}
 $fd=7.0;$hd=3.0;
 try{foreach(rows(q("SELECT k,v FROM settings WHERE k IN('full_day_hours','half_day_hours')")) as $x){if($x['k']==='full_day_hours')$fd=(float)$x['v'];else $hd=(float)$x['v'];}}catch(mysqli_sql_exception $x){}

 // Day type. With approved half-day leave, working one half = a full working day.
 $dt=function($a)use($fd,$hd){
   if(!$a['clock_out'])return '-';
   $h=(float)$a['hours'];
   if(!empty($a['lh']))return $h>=$hd?'Full day (half leave)':'Under half';
   return $h>=$fd?'Full day':($h>=$hd?'Half day':'Under half');
 };
 $nf=$nh=0;foreach($A as $a){$k=$dt($a);if($k==='Full day'||$k==='Full day (half leave)')$nf++;elseif($k==='Half day')$nh++;}?>
<?php bal_card($me['id']);leave_table($me['id']);?>
<div class="card"><h2>My Attendance This Month</h2>
<p class="mut">Total worked: <b><?=round($th,2)?></b> hours (lunch break taken out). Overtime: <b><?=round($to,2)?></b> hours. Full days: <b><?=$nf?></b>, half days: <b><?=$nh?></b>.</p>
<div class="wrap"><table><tr><th>Date</th><th>In</th><th>Out</th><th>In status</th><th>Out status</th><th>Hours</th><th>Overtime</th><th>Day</th></tr>
<?php foreach($A as $a)echo '<tr><td>'.$a['work_date'].'</td><td>'.$a['clock_in'].'</td><td>'.($a['clock_out']?:($a['work_date']<date('Y-m-d')?'<span class="p bad">Missing clock out</span>':'-')).'</td><td>'.pill((string)$a['in_status']).'</td><td>'.($a['out_status']?pill($a['out_status']):'-').'</td><td>'.($a['hours']??'-').'</td><td>'.($a['clock_out']?e($a['overtime']??0):'-').'</td><td>'.$dt($a).'</td></tr>';
if(!$A)echo '<tr><td colspan="8" class="mut">No attendance recorded this month.</td></tr>';?></table></div></div>
<?php }foot();