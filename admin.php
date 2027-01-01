<?php
require 'config.php';need('admin');
require 'leave_ui.php';
if(isset($_GET['doc'])){   // a document can be opened by its owner or by someone who may decide that leave
  $dr=rows(q('SELECT l.user_id,u.role FROM leave_requests l JOIN users u ON u.id=l.user_id WHERE l.id=?','i',(int)$_GET['doc']))[0]??null;
  if(!$dr||((int)$dr['user_id']!==(int)$_SESSION['u']['id']&&!can_decide($_SESSION['u']['role'],$dr['role'])))die('Not found');
  doc_send((int)$_GET['doc']);}
$p=$_GET['p']??'live';$today=date('Y-m-d');$msg='';
$LTa=rows(q('SELECT code,name FROM leave_types WHERE active=1 ORDER BY sort,code'));$myrole=$_SESSION['u']['role'];
if($_SERVER['REQUEST_METHOD']==='POST'&&$p==='myleave'&&in_array($myrole,LEAVE_ROLES,true))$msg=leave_post($_SESSION['u'],$LTa,'admin.php?p=myleave','admin.php?p=myleave');   // my own leave
if($_SERVER['REQUEST_METHOD']==='POST'&&$p==='myot'&&in_array($myrole,LEAVE_ROLES,true))$msg=ot_post($_SESSION['u'],'admin.php?p=myot');
if($_SERVER['REQUEST_METHOD']==='POST'){chk();
  $a=$_POST['a']??'';
  if($a==='decide'&&in_array($_POST['s']??'',['Approved','Rejected'],true)){
    $LR=rows(q('SELECT l.user_id,u.role FROM leave_requests l JOIN users u ON u.id=l.user_id WHERE l.id=?','i',(int)($_POST['id']??0)))[0]??null;
    if(!$LR||(int)$LR['user_id']===(int)$_SESSION['u']['id']||!can_decide($myrole,$LR['role']))$msg='You are not allowed to decide this request';
    else{
    try{$d=q("UPDATE leave_requests SET status=?,admin_remark=NULLIF(?,'') WHERE id=? AND status='Pending'",'ssi',$_POST['s'],mb_substr(trim($_POST['remark']??''),0,200),(int)$_POST['id']);
      $msg=$d->affected_rows?'Leave '.strtolower($_POST['s']):'This request is no longer pending';}
    catch(mysqli_sql_exception $x){$msg='Run update7.sql in phpMyAdmin first';}}}
  if($a==='ot_decide')$msg=ot_decide($_SESSION['u']);
  if($a==='lt_add'){
    $c=strtoupper(trim($_POST['code']??''));$nm=trim($_POST['lname']??'');
    if(!preg_match('/^[A-Z0-9]{2,10}$/',$c)||$nm==='')$msg='Enter a short code (2 to 10 letters or numbers) and a name';
    else try{
      $mx=(int)rows(q('SELECT COALESCE(MAX(sort),0) m FROM leave_types'))[0]['m'];
      q('INSERT INTO leave_types(code,name,sort) VALUES(?,?,?)','ssi',$c,$nm,$mx+1);$msg='Leave type added';
    }catch(mysqli_sql_exception $x){$msg='That code already exists';}
  }
  if($a==='lt_toggle'){q('UPDATE leave_types SET active=1-active WHERE code=?','s',(string)($_POST['code']??''));$msg='Leave type updated';}
  if($a==='lt_delete'){                                             // delete a leave type (only if no leave request uses it)
    $lc=(string)($_POST['code']??'');
    $used=(int)rows(q('SELECT COUNT(*) c FROM leave_requests WHERE type=?','s',$lc))[0]['c'];
    if($used>0)$msg='Cannot delete '.$lc.': '.$used.' leave request(s) use it. Use Hide instead.';
    else{q('DELETE FROM leave_types WHERE code=?','s',$lc);$msg='Leave type deleted';}
  }
  if($a==='delete'&&!is_full())$msg='Only Admin or Super Admin can delete users';
  elseif($a==='delete'){
    $id=(int)($_POST['id']??0);
    if($id===(int)$_SESSION['u']['id'])$msg='You cannot delete your own account';
    elseif(!rows(q('SELECT id FROM users WHERE id=?','i',$id)))$msg='User not found';
    else{doc_purge($id);q('DELETE FROM leave_requests WHERE user_id=?','i',$id);q('DELETE FROM users WHERE id=?','i',$id);$msg='User deleted';}
  }
  if($a==='user'&&!is_full())$msg='Only Admin or Super Admin can add users';
  elseif($a==='user'){
    $u=trim($_POST['u']);$n=trim($_POST['n']);$pw=$_POST['pw'];
    if($u===''||$n===''||strlen($pw)<6)$msg='Enter username, name and a password of 6 or more characters';
    else try{
      q("INSERT INTO users(username,password_hash,role,name,card_id) VALUES(?,?,?,?,NULLIF(?,'')) ON DUPLICATE KEY UPDATE password_hash=VALUES(password_hash),role=VALUES(role),name=VALUES(name),card_id=VALUES(card_id)",
        'sssss',$u,password_hash($pw,PASSWORD_DEFAULT),$_POST['r']==='admin'?'admin':'staff',$n,trim($_POST['c']));
      $msg='User saved';
    }catch(mysqli_sql_exception $x){$msg='That Card ID is already used by another user';}
  }
}
if($_SERVER['REQUEST_METHOD']==='POST'){$_SESSION['flash']=$msg;header('Location: '.$_SERVER['REQUEST_URI']);exit;}   // reload as a normal page, so Refresh does not re-send the form
if(!empty($_SESSION['flash'])){$msg=$_SESSION['flash'];unset($_SESSION['flash']);}
head('Admin','admin.php',admin_tabs(),$p);
if($msg)echo '<div class="msg">'.e($msg).'</div>';

if($p==='live'){?>
<style>@keyframes fl{0%{box-shadow:0 0 0 0 color-mix(in srgb,var(--pri) 70%,transparent)}100%{box-shadow:0 0 0 22px color-mix(in srgb,var(--pri) 0%,transparent)}}#last.flash{animation:fl 1.4s}#tb1,#tb2{table-layout:fixed;width:100%}#tb1 th:first-child,#tb2 th:first-child{width:22%}#tb1 th:not(:first-child),#tb2 th:not(:first-child){width:18%}#tb1 th:nth-child(2),#tb1 th:nth-child(3),#tb2 th:nth-child(2),#tb2 th:nth-child(3){width:24%}#tb1 th:nth-child(4),#tb2 th:nth-child(4){width:14%}#tb1 th:nth-child(5),#tb2 th:nth-child(5){width:16%}#tb1 td,#tb2 td{white-space:normal;overflow-wrap:break-word}</style>
<div class="card" id="last" style="display:none"><h2>Latest scan</h2><div id="lastTxt" style="font-size:20px;font-weight:600"></div></div>
<div class="stats" id="stats"></div>
<div class="card"><h2>Management <span class="mut" id="lt" style="font-size:13px;margin-left:16px;font-weight:500"></span></h2><p class="mut" style="margin:-8px 0 12px;font-size:13px">CEO, HR Manager, Department Manager</p><div class="wrap"><table id="tb1"></table></div></div>
<div class="card"><h2>Staff</h2><div class="wrap"><table id="tb2"></table></div></div>
<script>
const esc=s=>String(s==null?'':s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const cls=s=>/On Time|Approved/.test(s)?'ok':/Late|Pending|leave|Early/.test(s)?'warn':/Rejected|Not in/.test(s)?'bad':'mut';
let prev=null,hideT=null;
async function go(){
  try{
    const res=await fetch('live.php',{cache:'no-store'});
    if(res.status===401){location='index.php';return}
    const r=await res.json();
    document.getElementById('stats').innerHTML=[['Total',r.rows.length],['In Office',r.in],['Late',r.late],['Pending Leave',r.pending]]
      .map(x=>'<div><b>'+x[1]+'</b>'+x[0]+'</div>').join('');
    document.getElementById('lt').textContent='Updated '+r.time+' (live, every 2 seconds)';
    const RL={ceo:'CEO',manager:'Department Manager',hr:'HR Manager'};
    const head='<tr><th>Name</th><th>Clock in</th><th>Clock out</th><th>Worked</th><th>Status</th></tr>';
    const row=x=>'<tr><td>'+esc(x.name)+(RL[x.role]?' <span class="mut">('+RL[x.role]+')</span>':'')+'</td><td>'+(x.clock_in||'-')+(x.lh==='AM'?'<br><span class="warn">Half day: starts '+r.half_start+'</span>'+(x.clock_in&&x.clock_in<r.half_start_24?'<br><span class="mut">Came in during leave</span>':''):'')+'</td><td>'+(x.clock_out||'-')+(x.lh==='PM'?'<br><span class="warn">Half day: leaves '+r.half_end+'</span>':'')+'</td><td>'+(x.worked||'-')+'</td><td><span class="p '+cls(x.st)+'">'+esc(x.st)+'</span>'+'</td></tr>';
    const fill=(id,list,none)=>{document.getElementById(id).innerHTML=head+(list.length?list.map(row).join(''):'<tr><td colspan="5" class="mut">'+none+'</td></tr>')};
    fill('tb1',r.rows.filter(x=>x.role!=='staff'),'No management yet.');
    fill('tb2',r.rows.filter(x=>x.role==='staff'),'No staff yet.');
    if(r.last){
      const out=r.last.clock_out&&r.last.clock_out>=r.last.clock_in;
      const t=out?r.last.clock_out:r.last.clock_in;
      const box=document.getElementById('last');
      const key=r.last.name+t;
      if(prev!==null&&prev!==key){                       // a NEW tap just happened
        document.getElementById('lastTxt').textContent=r.last.name+(out?' clocked out at ':' clocked in at ')+t;
        box.style.display='block';
        box.classList.remove('flash');void box.offsetWidth;box.classList.add('flash');
        clearTimeout(hideT);
        hideT=setTimeout(function(){box.style.display='none';box.classList.remove('flash')},3000);   // hide after 3 seconds
      }
      prev=key;
    }
  }catch(e){document.getElementById('lt').textContent='Connection lost, retrying...'}
}
go();setInterval(go,2000);
</script>
<?php }

if($p==='report'){
  function wdl($a,$b){$o=[];for($d=strtotime($a);$d<=strtotime($b);$d+=86400)if(date('N',$d)<6)$o[]=date('Y-m-d',$d);return $o;}
  $per=in_array($_GET['t']??'',['daily','weekly','monthly'],true)?$_GET['t']:'daily';
  $grp=in_array($_GET['g']??'',['staff','high','both'],true)?$_GET['g']:'staff';   // which group to show / print
  $ref=preg_match('/^\d{4}-\d{2}-\d{2}$/',$_GET['d']??'')?$_GET['d']:$today;
  $d=new DateTime($ref);
  if($per==='daily'){$f=clone $d;$t=clone $d;}
  elseif($per==='weekly'){$f=(clone $d)->modify('monday this week');$t=(clone $f)->modify('+6 days');}
  else{$f=(clone $d)->modify('first day of this month');$t=(clone $d)->modify('last day of this month');}
  $from=$f->format('Y-m-d');$to=$t->format('Y-m-d');$end=min($to,$today);
  $exp=$from<=$end?wd($from,$end):0;
  $fd=7.0;$hd=3.0;
  try{foreach(rows(q("SELECT k,v FROM settings WHERE k IN('full_day_hours','half_day_hours')")) as $x){if($x['k']==='full_day_hours')$fd=(float)$x['v'];else $hd=(float)$x['v'];}}catch(mysqli_sql_exception $x){}
  $fds=sprintf('%.2F',$fd);$hds=sprintf('%.2F',$hd);
  $S=[];$rl="'staff','".implode("','",HIGH_ROLES)."'";
  foreach(['a.overtime','0'] as $otc){
    try{$S=rows(q("SELECT u.id,u.name,u.role,u.start_date,u.end_date,COUNT(a.id) present,COALESCE(SUM(a.in_status='Late'),0) late,COALESCE(SUM(a.out_status='Early Leave'),0) early,COALESCE(SUM(a.hours),0) hrs,COALESCE(SUM($otc),0) ot,COALESCE(SUM(a.clock_out IS NOT NULL AND a.hours>=$fds),0) fulld,COALESCE(SUM(a.clock_out IS NOT NULL AND a.hours>=$hds AND a.hours<$fds),0) halfd,COALESCE(SUM(a.clock_out IS NOT NULL AND a.hours<$hds),0) shortd,COALESCE(SUM(a.clock_out IS NULL AND a.work_date<'$today'),0) noout
      FROM users u LEFT JOIN attendance a ON a.user_id=u.id AND a.work_date BETWEEN ? AND ? WHERE u.role IN ($rl) AND (u.start_date IS NULL OR u.start_date<=?) AND (u.end_date IS NULL OR u.end_date>=?) GROUP BY u.id,u.name,u.role,u.start_date,u.end_date ORDER BY u.name",'ssss',$from,$to,$to,$from));break;}catch(mysqli_sql_exception $x){}
  }
  $AD=[];foreach(rows(q('SELECT user_id,work_date FROM attendance WHERE work_date BETWEEN ? AND ?','ss',$from,$to)) as $x)$AD[$x['user_id']][$x['work_date']]=1;
  $L=[];$P=[];$LD=[];$LR=[];
  foreach(['half','NULL'] as $hc){
    try{$LR=rows(q("SELECT user_id,type,status,from_date,to_date,$hc half FROM leave_requests WHERE status IN('Approved','Pending') AND from_date<=? AND to_date>=?",'ss',$to,$from));break;}catch(mysqli_sql_exception $x){}
  }
  foreach($LR as $l){
    $fr=$l['half']?0.5:1;$uid=$l['user_id'];
    $a=max($l['from_date'],$from);$b=min($l['to_date'],$to);
    if($l['status']==='Approved'){
      foreach(wdl($a,min($b,$end)) as $dd){$L[$uid][$l['type']]=($L[$uid][$l['type']]??0)+$fr;$LD[$uid][$dd]=min(1,($LD[$uid][$dd]??0)+$fr);}
    }else $P[$uid]=($P[$uid]??0)+$fr*wd($a,$b);
  }
  $LT=[];foreach(rows(q('SELECT code,name,active FROM leave_types ORDER BY sort,code')) as $t)$LT[$t['code']]=$t;
  $cols=[];foreach($LT as $c=>$t){$used=false;foreach($L as $lu)if(($lu[$c]??0)>0)$used=true;if($t['active']||$used)$cols[]=$c;}
  ?>
<style>main{max-width:none}.rep-f{margin-bottom:26px}.rep-f .btn{margin-top:0;white-space:nowrap}.rep-f .bt{flex:none;display:flex;gap:8px;flex-wrap:nowrap}.rep{table-layout:auto;width:100%}.rep th,.rep td{padding:8px 4px;font-size:12.5px;text-align:center;white-space:normal;line-height:1.25}.rep th:first-child,.rep td:first-child{text-align:left;padding-left:12px;white-space:nowrap}.rep td{white-space:nowrap}@media print{@page{size:landscape;margin:8mm}main{padding:0;max-width:none}.card{border:0;padding:0}.wrap{overflow:visible}.rep{width:100%}.rep th,.rep td{font-size:10px;padding:5px 2px}.rep th:first-child,.rep td:first-child{padding-left:4px}.rep td{white-space:nowrap}}@media print{.repg+.repg{break-before:page;page-break-before:always}}</style>
<div class="card"><h2>Reports</h2><form class="row noprint rep-f" method="get" action="admin.php"><input type="hidden" name="p" value="report">
<div><label for="t">Period</label><select id="t" name="t" onchange="this.form.submit()"><?php foreach(['daily'=>'Daily','weekly'=>'Weekly (Mon to Sun)','monthly'=>'Monthly'] as $k=>$v)echo '<option value="'.$k.'"'.($k===$per?' selected':'').'>'.$v.'</option>';?></select></div>
<div><label for="d">Date</label><input id="d" type="date" name="d" value="<?=e($ref)?>" onchange="this.form.submit()"></div>
<div><label for="g">Show</label><select id="g" name="g" onchange="this.form.submit()"><?php foreach(['staff'=>'Staff only','high'=>'Management only','both'=>'Both (Staff and Management)'] as $k=>$v)echo '<option value="'.$k.'"'.($k===$grp?' selected':'').'>'.$v.'</option>';?></select></div>
<div class="bt"><button class="btn" type="submit">Generate</button><button class="btn" type="button" onclick="window.print()">Print</button></div></form></div>
<?php foreach([['Management',false],['Staff',true]] as [$gt,$isS]){if(($grp==='high'&&$isS)||($grp==='staff'&&!$isS))continue;$G=array_filter($S,fn($x)=>($x['role']==='staff')===$isS);?>
<div class="card repg"><h2><?=e($gt)?></h2><?php if(!$isS)echo '<p class="mut" style="margin:-8px 0 12px;font-size:13px">CEO, HR Manager, Department Manager</p>';?><div class="wrap"><table class="rep"><tr><th>Name</th><th>Present</th><th>Late</th><th>Early leave</th><th>Hours</th><th>Avg/day</th><th>Overtime</th><th>Full days</th><th>Half days</th><th>Under half</th><th>No clock out</th><?php foreach($cols as $c)echo '<th title="'.e($LT[$c]['name']).'">'.e($c).'</th>';?><th>Pending leave</th><th>Absent</th></tr>
<?php foreach($G as $s){$i=$s['id'];$s0=max($from,$s['start_date']?:$from);$s1=min($end,$s['end_date']?:$end);
 $ab=0;if($s0<=$s1)foreach(wdl($s0,$s1) as $dd){if(empty($AD[$i][$dd]))$ab+=max(0,1-($LD[$i][$dd]??0));}
 $lc='';foreach($cols as $c)$lc.='<td>'.round($L[$i][$c]??0,1).'</td>';
 echo '<tr><td>'.e($s['name']).'</td><td>'.$s['present'].'</td><td>'.$s['late'].'</td><td>'.$s['early'].'</td><td>'.round($s['hrs'],2).'</td><td>'.($s['present']?round($s['hrs']/$s['present'],2):0).'</td><td>'.round($s['ot'],2).'</td><td>'.$s['fulld'].'</td><td>'.$s['halfd'].'</td><td>'.$s['shortd'].'</td><td>'.$s['noout'].'</td>'.$lc.'<td>'.round($P[$i]??0,1).'</td><td>'.round($ab,1).'</td></tr>';}
if(!$G)echo '<tr><td colspan="'.(13+count($cols)).'" class="mut">'.($isS?'No staff yet.':'No management yet.').'</td></tr>';?></table></div></div>
<?php }}

if($p==='myleave'&&in_array($myrole,LEAVE_ROLES,true)){bal_card($_SESSION['u']['id']);leave_form($LTa,$myrole,'');leave_table($_SESSION['u']['id']);}
if($p==='myot'&&in_array($myrole,LEAVE_ROLES,true))ot_page($_SESSION['u']['id']);
if($p==='ot'){
  $in="'".implode("','",array_keys(APPROVERS))."'";$w="u.role IN ($in) AND o.user_id<>".(int)$_SESSION['u']['id'];
  ot_list("$w AND o.status='Pending'",'Overtime Requests','decide');
  ot_list("$w AND o.status<>'Pending'",'Overtime History','history');
}
if($p==='leaves'){
  $vr=req_roles($myrole);   // only requests this role is allowed to decide
  $R=array_values(array_filter(rows(q("SELECT l.*,u.name,u.role urole FROM leave_requests l JOIN users u ON u.id=l.user_id ORDER BY l.id DESC")),fn($l)=>in_array($l['urole'],$vr,true)&&(int)$l['user_id']!==(int)$_SESSION['u']['id']));?>
<style>.lrq th,.lrq td{padding:10px 8px;white-space:normal;vertical-align:middle}.lrq .nw{white-space:nowrap}.lrq .act{display:flex;flex-direction:column;gap:8px;width:200px;margin:0 auto}.lrq .act input{width:100%;padding:8px 12px;font-size:13px;text-align:center;border-radius:10px}.lrq .act div{display:flex;gap:8px}.lrq .act .btn{flex:1;margin:0;padding:8px 12px;font-size:13px;text-align:center;line-height:1.2}.lrq th:last-child,.lrq td:last-child{text-align:center}.lrq.lh th:last-child,.lrq.lh td:last-child{text-align:left}</style>
<?php $cm=function($l){return '<td>'.e($l['name']).'<br><span class="mut" style="font-size:12px">'.e(ROLE_LABELS[$l['urole']]??$l['urole']).'</span></td><td>'.e($l['type']).'</td><td class="nw">'.$l['from_date'].'</td><td class="nw">'.$l['to_date'].'</td><td>'.(!empty($l['half'])?'Half day<br><span class="mut" style="font-size:12px">'.($l['half']==='AM'?'Morning off':'Afternoon off').'</span>':($l['days']+0).' day'.(($l['days']+0)==1?'':'s')).'</td><td>'.(trim((string)$l['reason'])!==''?e($l['reason']):'-').'</td><td>'.(!empty($l['doc_name'])?doc_link($l):'-').'</td><td class="nw">'.pill($l['status']).'</td>';};
$PD=array_reverse(array_values(array_filter($R,fn($l)=>$l['status']==='Pending')));   // waiting for a decision, oldest first
$HI=array_values(array_filter($R,fn($l)=>$l['status']!=='Pending'));                  // approved, rejected or cancelled, newest first?>
<?php $v=in_array($_GET['v']??'',['history','types'],true)?$_GET['v']:'requests';
subtabs('admin.php?p=leaves&v=',['requests'=>'Requests','history'=>'History','types'=>'Leave Types'],$v);
if($v==='requests'){?>
<div class="card"><h2>Leave Requests</h2><div class="wrap"><table class="lrq"><tr><th>Staff</th><th>Type</th><th>From</th><th>To</th><th>Days</th><th>Reason</th><th>Document</th><th>Status</th><th></th></tr>
<?php foreach($PD as $l){echo '<tr>'.$cm($l).'<td><form class="i act" method="post">'.csrf().'<input type="hidden" name="a" value="decide"><input type="hidden" name="id" value="'.$l['id'].'"><input name="remark" maxlength="200" placeholder="Remark (optional)" aria-label="Remark"><div><button class="btn s" name="s" value="Approved">Approve</button><button class="btn s x" name="s" value="Rejected">Reject</button></div></form></td></tr>';}
if(!$PD)echo '<tr><td colspan="9" class="mut">No pending leave requests.</td></tr>';?></table></div></div>
<?php } if($v==='history'){?>
<div class="card"><h2>Leave History</h2><div class="wrap"><table class="lrq lh"><tr><th>Staff</th><th>Type</th><th>From</th><th>To</th><th>Days</th><th>Reason</th><th>Document</th><th>Status</th><th>Remark</th></tr>
<?php foreach($HI as $l)echo '<tr>'.$cm($l).'<td>'.(e($l['admin_remark']??'')?:'-').'</td></tr>';
if(!$HI)echo '<tr><td colspan="9" class="mut">No approved or rejected leave yet.</td></tr>';?></table></div></div>
<?php } if($v==='types'){
$LT=rows(q('SELECT * FROM leave_types ORDER BY sort,code'));?>
<style>.ltt th:last-child,.ltt td:last-child{text-align:center}.ltt .btn.s{margin:0 6px}</style>
<div class="card"><h2>Leave Types</h2>
<div class="wrap"><table class="ltt"><tr><th>Code</th><th>Name</th><th>Status</th><th></th></tr>
<?php foreach($LT as $t)echo '<tr><td>'.e($t['code']).'</td><td>'.e($t['name']).'</td><td>'.($t['active']?'<span class="p ok">Available</span>':'<span class="p mut">Hidden</span>').'</td><td><form class="i" method="post">'.csrf().'<input type="hidden" name="a" value="lt_toggle"><input type="hidden" name="code" value="'.e($t['code']).'"><button class="btn s">'.($t['active']?'Hide':'Show').'</button></form><form class="i" method="post" onsubmit="return confirm(&quot;Delete this leave type?&quot;)">'.csrf().'<input type="hidden" name="a" value="lt_delete"><input type="hidden" name="code" value="'.e($t['code']).'"><button class="btn s x">Delete</button></form></td></tr>';?></table></div></div>
<div class="card"><h2>Add Leave Type</h2>
<form method="post"><?=csrf()?><input type="hidden" name="a" value="lt_add"><div class="row">
<div><label for="lc">Code (for example SL)</label><input id="lc" name="code" maxlength="10" required></div>
<div><label for="ln">Name</label><input id="ln" name="lname" required></div></div>
<button class="btn">Add Leave Type</button></form></div>
<?php }
}

if($p==='staff'){
  $U=rows(q('SELECT id,username,name,role,card_id FROM users ORDER BY role,name'));?>
<div class="card"><h2>Add or update a user</h2><p class="mut">Using an existing username updates that user, including a new password. Card ID is the text written on the card.</p>
<form method="post"><?=csrf()?><input type="hidden" name="a" value="user"><div class="row">
<div><label for="u">Username</label><input id="u" name="u" required></div><div><label for="n">Name</label><input id="n" name="n" required></div>
<div><label for="pw">Password</label><input id="pw" name="pw" type="password" required></div>
<div><label for="c">Card ID</label><input id="c" name="c"></div>
<div><label for="r">Role</label><select id="r" name="r"><option value="staff">Staff</option><option value="admin">Admin</option></select></div></div>
<button class="btn">Save user</button></form></div>
<div class="card"><h2>Users</h2><div class="wrap"><table><tr><th>Username</th><th>Name</th><th>Role</th><th>Card ID</th><th></th></tr>
<?php $cf='return confirm(&quot;Delete this user and their leave requests? Attendance records are kept.&quot;)';
foreach($U as $u){echo '<tr><td>'.e($u['username']).'</td><td>'.e($u['name']).'</td><td>'.e(ROLE_LABELS[$u['role']]??$u['role']).'</td><td>'.e($u['card_id']?:'-').'</td><td>';
 if((int)$u['id']!==(int)$_SESSION['u']['id'])echo '<form class="i" method="post" onsubmit="'.$cf.'">'.csrf().'<input type="hidden" name="a" value="delete"><input type="hidden" name="id" value="'.$u['id'].'"><button class="btn s x">Delete</button></form>';
 echo '</td></tr>';}?></table></div></div>
<?php }
foot();