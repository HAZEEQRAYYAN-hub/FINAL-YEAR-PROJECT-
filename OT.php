<?php
// Overtime (OT): request, approve, and count only approved OT
const OT_AUTO_AFTER=60;    // no request: detect OT when clock out is this many minutes after work ends
const OT_LATEST='22:00';   // OT cannot end later than this (10 p.m.)
function ot_set($k,$def){try{return rows(q('SELECT v FROM settings WHERE k=?','s',$k))[0]['v']??$def;}catch(mysqli_sql_exception $x){return $def;}}
function ot_start(){   // weekday OT starts at the later of End of Work and Clock out Opens (Settings page)
  return max(ot_set('work_end',WORK_END),ot_set('clock_out_from',WORK_END));
}
function ot_approved($uid,$date){
  try{return rows(q("SELECT * FROM ot_requests WHERE user_id=? AND work_date=? AND status='Approved' LIMIT 1",'is',$uid,$date))[0]??null;}catch(mysqli_sql_exception $x){return null;}
}
function ot_hours($O,$in,$out){   // hours actually worked inside the approved OT time
  if(!$O)return 0.0;
  $s=max(mins($in),mins($O['start_time']));$e=min(mins($out),mins($O['end_time']),mins(OT_LATEST));$m=max(0,$e-$s);
  if(date('N',strtotime($O['work_date']))>=6)$m=max(0,$m-max(0,min($e,mins(ot_set('break_to','14:00')))-max($s,mins(ot_set('break_from','13:00')))));   // weekend: no lunch
  return round($m/60,2);
}
function ot_detect($uid,$date,$in,$out){   // no request: create a Pending record for the manager to check
  $start=date('N',strtotime($date))>=6?mins($in):mins(ot_start());   // weekend: from clock in
  $end=min(mins($out),mins(OT_LATEST));
  if($end-max($start,mins($in))<OT_AUTO_AFTER)return;
  $f=fn($m)=>sprintf('%02d:%02d',intdiv($m,60),$m%60);
  try{
    if(rows(q("SELECT id FROM ot_requests WHERE user_id=? AND work_date=? AND status<>'Cancelled'",'is',$uid,$date)))return;
    q('INSERT INTO ot_requests(user_id,work_date,start_time,end_time,reason) VALUES(?,?,?,?,?)','issss',$uid,$date,$f($start),$f($end),'Auto detected from clock out');
  }catch(mysqli_sql_exception $x){}
}
function ot_missing(){   // earlier days this month with a clock in but no clock out (no OT is counted)
  $u=$_SESSION['u'];$R=array_keys(APPROVERS);   // same list for admin and management
  $L=rows(q("SELECT x.name,a.work_date,a.clock_in FROM attendance a JOIN users x ON x.id=a.user_id WHERE a.clock_out IS NULL AND a.work_date>=? AND a.work_date<? AND a.user_id<>? AND x.role IN ('".implode("','",$R)."') ORDER BY a.work_date DESC",'ssi',date('Y-m-01'),date('Y-m-d'),(int)$u['id']));
  echo '<div class="card"><h2>Missing Clock Out (This Month)</h2><div class="wrap"><table><tr><th>Name</th><th>Date</th><th>Clock in</th></tr>';
  foreach($L as $a)echo '<tr><td>'.e($a['name']).'</td><td>'.date('d/m/Y',strtotime($a['work_date'])).'</td><td>'.e($a['clock_in']).'</td></tr>';
  if(!$L)echo '<tr><td colspan="3" class="mut">None.</td></tr>';
  echo '</table></div></div>';
}
function ot_pending(){
  $u=$_SESSION['u']??null;$R=$u?req_roles($u['role']):[];if(!$R)return 0;
  try{return (int)rows(q("SELECT COUNT(*) c FROM ot_requests o JOIN users x ON x.id=o.user_id WHERE o.status='Pending' AND x.role IN ('".implode("','",$R)."') AND o.user_id<>?",'i',(int)$u['id']))[0]['c'];}catch(mysqli_sql_exception $x){return 0;}
}
function ot_post($me,$url){   // apply or cancel; returns an error message, or redirects
  chk();
  try{
    if(($_POST['a']??'')==='ot_cancel'){
      q("UPDATE ot_requests SET status='Cancelled' WHERE id=? AND user_id=? AND status='Pending'",'ii',(int)($_POST['id']??0),$me['id']);
      $_SESSION['flash']='OT request cancelled';
    }else{
      $d=$_POST['d']??'';$s=$_POST['s']??'';$t=$_POST['te']??'';$r=mb_substr(trim($_POST['r']??''),0,200);
      $time='/^([01]\d|2[0-3]):[0-5]\d$/';
      if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$d)||$d<date('Y-m-d'))return 'Choose today or a later date';
      if(!preg_match($time,$s)||!preg_match($time,$t)||$t<=$s)return 'End time must be after start time';
      if($t>OT_LATEST)return 'Overtime limit until 10 p.m';
      if(date('N',strtotime($d))<6&&$s<ot_start())return 'On a working day, OT can only start after work ends ('.ot_start().')';
      if(strtotime("$d $s")<time()+3600)return 'Apply at least 1 hour before OT starts';
      if(rows(q("SELECT id FROM ot_requests WHERE user_id=? AND work_date=? AND status IN('Pending','Approved')",'is',$me['id'],$d)))return 'You already have an OT request for that date';
      q('INSERT INTO ot_requests(user_id,work_date,start_time,end_time,reason) VALUES(?,?,?,?,?)','issss',$me['id'],$d,$s,$t,$r);
      $_SESSION['flash']='OT request submitted';
    }
  }catch(mysqli_sql_exception $x){return 'Could not save. Run update_ot.sql in phpMyAdmin.';}
  header('Location: '.$url);exit;
}
function ot_decide($me){
  $id=(int)($_POST['id']??0);$st=$_POST['s']??'';
  $o=rows(q('SELECT o.*,u.role FROM ot_requests o JOIN users u ON u.id=o.user_id WHERE o.id=?','i',$id))[0]??null;
  if(!$o||!in_array($st,['Approved','Rejected'],true)||(int)$o['user_id']===(int)$me['id']||!can_decide($me['role'],$o['role']))return 'You are not allowed to decide this request';
  $x=q("UPDATE ot_requests SET status=?,remark=NULLIF(?,''),decided_by=? WHERE id=? AND status='Pending'",'ssii',$st,mb_substr(trim($_POST['remark']??''),0,200),$me['id'],$id);
  if(!$x->affected_rows)return 'This request is no longer pending';
  if($st==='Approved'){   // approved after the person already clocked out: count it now
    $a=rows(q('SELECT id,clock_in,clock_out FROM attendance WHERE user_id=? AND work_date=? AND clock_out IS NOT NULL','is',$o['user_id'],$o['work_date']))[0]??null;
    if($a)q('UPDATE attendance SET overtime=? WHERE id=?','di',ot_hours($o,$a['clock_in'],$a['clock_out']),$a['id']);
  }
  return 'Overtime '.strtolower($st);
}
function ot_page($uid){   // the applicant's screen?>
<div class="card"><h2>Apply for Overtime</h2><p class="warn" style="margin:-6px 0 4px;font-weight:600">Reminder: Apply for OT at least 1 hour before it starts.</p><form method="post"><?=csrf()?><input type="hidden" name="a" value="ot_apply">
<div class="row"><div><label for="d">Date</label><input id="d" type="date" name="d" value="<?=date('Y-m-d')?>" required></div>
<div><label for="s">Start</label><select id="s" name="s" required></select></div>
<div><label for="t">End (latest 10 p.m)</label><select id="t" name="te" required></select></div></div>
<script>
(function(){var d=document.getElementById('d'),s=document.getElementById('s'),t=document.getElementById('t');
var out=<?=(int)mins(ot_start())?>,max=<?=(int)mins(OT_LATEST)?>;
function p(n){return ('0'+n).slice(-2);}
function fill(el,from,to){var old=el.value;el.innerHTML='';
  for(var m=from;m<=to;m=(Math.floor(m/30)+1)*30){var o=document.createElement('option'),h=Math.floor(m/60);
    o.value=p(h)+':'+p(m%60);o.textContent=((h%12)||12)+':'+p(m%60)+(h>=12?' p.m':' a.m');el.appendChild(o);}
  el.value=old;if(el.selectedIndex<0)el.selectedIndex=0;}
function ends(){var v=s.value.split(':'),m=v[0]*60+ +v[1];fill(t,(Math.floor(m/30)+1)*30,max);}
function starts(){var day=new Date(d.value+'T00:00').getDay();
  fill(s,day===0||day===6?6*60:out,max-30);ends();
  if(!s.options.length){var n=document.createElement('option');n.value='';n.textContent='No OT time: check End of Work in Settings';s.appendChild(n);}}
function warn(){s.setCustomValidity(new Date(d.value+'T'+s.value)-Date.now()<3600000?'Apply at least 1 hour before OT starts':'');}
setInterval(async function(){try{   // admin changed the Settings: update the times without a refresh
  var h=await (await fetch(location.href,{cache:'no-store'})).text(),m=/var out=(\d+),/.exec(h);
  if(m&&+m[1]!==out){out=+m[1];starts();}
}catch(e){}},5000);
d.addEventListener('change',function(){starts();warn();});s.addEventListener('change',function(){ends();warn();});
starts();   // fill today's times as soon as the page opens
s.form.addEventListener('click',function(e){if(e.target.closest('.btn'))warn();});   // the button is further down the page
})();
</script>
<label for="r">Reason (optional)</label><textarea id="r" name="r" rows="3" maxlength="200"></textarea>
<button class="btn">Submit OT request</button></form></div>
<?php ot_list('o.user_id='.(int)$uid,'My Overtime','own');
}
function ot_list($where,$title,$mode){   // $mode: own, decide, history ($where is built from our own values only)
  try{$L=rows(q("SELECT o.*,u.name,u.role urole FROM ot_requests o JOIN users u ON u.id=o.user_id WHERE $where ORDER BY o.work_date DESC,o.id DESC"));}
  catch(mysqli_sql_exception $x){echo '<div class="msg">Run update_ot.sql in phpMyAdmin first.</div>';return;}
  echo '<div class="card"><h2>'.e($title).'</h2><div class="wrap"><table><tr><th>Name</th><th>Date</th><th>Time</th><th>Reason</th><th>Status</th><th>Remark</th><th></th></tr>';
  foreach($L as $o){$b='';
    $hid=csrf().'<input type="hidden" name="id" value="'.(int)$o['id'].'">';
    if($mode==='own'&&$o['status']==='Pending')$b='<form class="i" method="post">'.$hid.'<input type="hidden" name="a" value="ot_cancel"><button class="btn s x">Cancel</button></form>';
    if($mode==='decide'&&!can_decide($_SESSION['u']['role'],$o['urole']))$b='<span class="mut">To be approved by '.e(approver_text($o['urole'])).'</span>';
    elseif($mode==='decide')$b='<form class="i" method="post">'.$hid.'<input type="hidden" name="a" value="ot_decide"><input name="remark" maxlength="200" placeholder="Remark (optional)" style="width:160px;margin-right:8px"><button class="btn s" name="s" value="Approved">Approve</button><button class="btn s x" name="s" value="Rejected">Reject</button></form>';
    echo '<tr><td>'.e($o['name']).'</td><td>'.date('d/m/Y',strtotime($o['work_date'])).'</td><td>'.substr($o['start_time'],0,5).' - '.substr($o['end_time'],0,5).'</td><td style="white-space:normal">'.e($o['reason']?:'-').'</td><td>'.pill($o['status']).'</td><td style="white-space:normal">'.e($o['remark']?:'-').'</td><td>'.$b.'</td></tr>';}
  if(!$L)echo '<tr><td colspan="7" class="mut">No overtime requests.</td></tr>';
  echo '</table></div></div>';
  if($mode==='history')ot_missing();
}