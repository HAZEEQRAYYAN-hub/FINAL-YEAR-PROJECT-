<?php
require 'config.php';need('staff');

function leave_bal($uid){   // yearly balance per leave type (only types where the admin set an allowance)
  $o=[];
  try{
    $A=rows(q('SELECT code,name,allowance FROM leave_types WHERE active=1 AND allowance IS NOT NULL ORDER BY sort,code'));
    $U=[];foreach(rows(q("SELECT type,SUM(CASE WHEN status='Approved' THEN days ELSE 0 END) ap,SUM(CASE WHEN status='Pending' THEN days ELSE 0 END) pe FROM leave_requests WHERE user_id=? AND YEAR(from_date)=? GROUP BY type",'ii',$uid,(int)date('Y'))) as $x)$U[$x['type']]=$x;
    foreach($A as $a){$ap=(float)($U[$a['code']]['ap']??0);$pe=(float)($U[$a['code']]['pe']??0);$al=(float)$a['allowance'];
      $o[$a['code']]=['name'=>$a['name'],'al'=>$al,'ap'=>$ap,'pe'=>$pe,'left'=>$al-$ap-$pe];}
  }catch(mysqli_sql_exception $x){}
  return $o;
}
function bal_card($uid){$B=leave_bal($uid);if(!$B)return;
  echo '<div class="card"><h2>Leave Balance '.date('Y').'</h2><div class="wrap"><table><tr><th>Type</th><th>Entitled</th><th>Used</th><th>Pending</th><th>Remaining</th></tr>';
  foreach($B as $c=>$b)echo '<tr><td>'.e($c.' ('.$b['name'].')').'</td><td>'.($b['al']+0).'</td><td>'.($b['ap']+0).'</td><td>'.($b['pe']+0).'</td><td><b>'.($b['left']+0).'</b></td></tr>';
  echo '</table></div></div>';}
$me=$_SESSION['u'];$p=$_GET['p']??'apply';$msg='';
$LT=rows(q('SELECT code,name FROM leave_types WHERE active=1 ORDER BY sort,code'));$codes=array_column($LT,'code');
if(isset($_GET['lt'])){session_write_close();header('Content-Type: application/json');header('Cache-Control: no-store');echo json_encode($LT);exit;}   // live list of leave types
if(isset($_GET['doc']))doc_send((int)$_GET['doc'],(int)$me['id']);   // staff can only open their own document
if($_SERVER['REQUEST_METHOD']==='POST'){chk();
 if(($_POST['a']??'')==='cancel'){                  // staff cancels their own request, only while it is still Pending
  try{$c=q("UPDATE leave_requests SET status='Cancelled' WHERE id=? AND user_id=? AND status='Pending'",'ii',(int)($_POST['id']??0),$me['id']);
    $_SESSION['flash']=$c->affected_rows?'Leave request cancelled':'This request can no longer be cancelled';
  }catch(mysqli_sql_exception $x){$_SESSION['flash']='Could not cancel. Ask the admin to run update7.sql.';}
  header('Location: staff.php?p=mine');exit;
 }
 $ty=$_POST['ty']??'';$f=$_POST['f']??'';$t=$_POST['to']??'';
 $half=in_array($_POST['du']??'',['AM','PM'],true)?$_POST['du']:'';
 if($half)$t=$f;                                   // half day = one day only
 $ok=preg_match('/^\d{4}-\d{2}-\d{2}$/',$f)&&preg_match('/^\d{4}-\d{2}-\d{2}$/',$t);
 if(!in_array($ty,$codes,true)||!$ok||$t<$f)$msg='Check the leave type and dates';
 elseif(($d=wd($f,$t))<1)$msg='Selected dates have no working days';
 else{
  $days=$half?0.5:$d;$B=leave_bal($me['id']);
  if(isset($B[$ty])&&$days>$B[$ty]['left'])$msg='Not enough '.$ty.' balance: '.($B[$ty]['left']+0).' day(s) left this year';
  else{
   $err='';$dc=doc_save($_FILES['doc']??null,$err);
   if($dc===false)$msg=$err;
   else{
    try{
      q("INSERT INTO leave_requests(user_id,type,from_date,to_date,days,reason,half,doc_name,doc_orig) VALUES(?,?,?,?,?,?,NULLIF(?,''),?,?)",'isssdssss',$me['id'],$ty,$f,$t,$days,substr(trim($_POST['r']??''),0,200),$half,$dc[0]??null,$dc[1]??null);
      $msg=($half?'Half-day leave submitted ('.($half==='AM'?'morning off':'afternoon off').')':"Leave submitted ($d working days)").($dc?' with document':'');
    }catch(mysqli_sql_exception $x){if($dc)@unlink(doc_dir().'/'.$dc[0]);$msg='Could not save. Ask the admin to run update7.sql.';}
   }
  }
 }
}
if($_SERVER['REQUEST_METHOD']==='POST'&&(strpos($msg,'Leave submitted')===0||strpos($msg,'Half-day leave submitted')===0)){$_SESSION['flash']=$msg;header('Location: staff.php?p=apply');exit;}   // Refresh must not submit the leave twice
if(!empty($_SESSION['flash'])){$msg=$_SESSION['flash'];unset($_SESSION['flash']);}
head('Staff','staff.php',['apply'=>'Apply for Leave','mine'=>'My Records'],$p);
if($msg)echo '<div class="msg">'.e($msg).'</div>';
if($p==='apply'){?>
<?php bal_card($me['id']);?>
<div class="card"><h2>Apply for Leave</h2><form method="post" enctype="multipart/form-data"><?=csrf()?>
<label for="ty">Type</label><select id="ty" name="ty"><?php foreach($LT as $t)echo '<option value="'.e($t['code']).'">'.e($t['code'].' ('.$t['name'].')').'</option>';?></select>
<label for="du">Duration</label><select id="du" name="du" onchange="document.getElementById('tw').style.display=this.value==='full'?'block':'none'">
<option value="full">Full day(s)</option>
<option value="AM">Half day: morning off (I come in for the afternoon)</option>
<option value="PM">Half day: afternoon off (I leave at lunchtime)</option></select>
<div class="row"><div><label for="f">From</label><input id="f" type="date" name="f" value="<?=date('Y-m-d')?>" required></div>
<div id="tw"><label for="to">To</label><input id="to" type="date" name="to" value="<?=date('Y-m-d')?>" required></div></div>
<label for="r">Reason</label><textarea id="r" name="r" rows="3" maxlength="200"></textarea>
<label for="doc">Supporting Document (Optional)</label>
<style>
.fu{position:relative}
.fu-in{position:absolute;width:1px;height:1px;opacity:0;pointer-events:none}
.fu-drop{display:flex;align-items:center;gap:14px;margin:0;padding:16px 18px;border:1.5px dashed var(--ln);border-radius:12px;background:var(--inp);color:var(--tx);cursor:pointer;font-size:14px;font-weight:500;transition:border-color .15s,background .15s}
.fu-drop:hover,.fu-drop.on,.fu-in:focus-visible+.fu-drop{border-color:var(--pri);background:var(--soft)}
.fu-drop svg{flex:none;width:30px;height:30px;color:var(--pri)}
.fu-drop b{color:var(--acc);font-weight:600}
.fu-drop small{display:block;color:var(--mut);font-size:12.5px;font-weight:400;margin-top:2px}
.fu-file{display:flex;align-items:center;gap:12px;padding:10px 14px;border:1px solid var(--pri);border-radius:12px;background:var(--soft)}
.fu-file[hidden],.fu-drop[hidden]{display:none}
.fu-th{flex:none;width:42px;height:42px;border-radius:8px;background:var(--inp);display:grid;place-items:center;overflow:hidden;color:var(--pri)}
.fu-th img{width:100%;height:100%;object-fit:cover}
.fu-th svg{width:22px;height:22px}
.fu-i{flex:1;min-width:0;line-height:1.3}
.fu-n{display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-weight:600}
.fu-s{color:var(--mut);font-size:12.5px}
.fu-x{margin:0!important;flex:none}
.fu-e{margin:6px 0 0;font-size:13px;min-height:0}
</style>
<div class="fu">
<input id="doc" class="fu-in" type="file" name="doc" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png">
<label for="doc" class="fu-drop" id="fuDrop"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="M17 8l-5-5-5 5"/><path d="M12 3v12"/></svg><span><b>Choose a file</b> or drag it here<small>PDF, JPG or PNG, max 5 MB</small></span></label>
<div class="fu-file" id="fuFile" hidden><div class="fu-th" id="fuTh"></div><div class="fu-i"><span class="fu-n" id="fuN"></span><span class="fu-s" id="fuS"></span></div><button type="button" class="btn s x fu-x" id="fuX" title="Remove this file" aria-label="Remove this file">Remove</button></div>
<p class="bad fu-e" id="fuE" role="alert"></p>
</div>
<script>
(function(){var i=document.getElementById('doc');if(!i)return;
var dr=document.getElementById('fuDrop'),fl=document.getElementById('fuFile'),th=document.getElementById('fuTh'),n=document.getElementById('fuN'),sz=document.getElementById('fuS'),x=document.getElementById('fuX'),er=document.getElementById('fuE'),url=null;
var DOC='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/></svg>';
function clear(){i.value='';if(url){URL.revokeObjectURL(url);url=null}fl.hidden=true;dr.hidden=false;th.innerHTML='';}
function show(){er.textContent='';var f=i.files&&i.files[0];if(!f){clear();return}
  var ext=(f.name.split('.').pop()||'').toLowerCase();
  if(['pdf','jpg','jpeg','png'].indexOf(ext)<0){clear();er.textContent='Only PDF, JPG or PNG files are allowed';return}
  if(f.size>5*1024*1024){clear();er.textContent='File is too big (max 5 MB)';return}
  n.textContent=f.name;sz.textContent=f.size>=1048576?(f.size/1048576).toFixed(1)+' MB':Math.max(1,Math.round(f.size/1024))+' KB';
  if(url){URL.revokeObjectURL(url);url=null}
  if(ext!=='pdf'){url=URL.createObjectURL(f);th.innerHTML='<img alt="" src="'+url+'">';}else th.innerHTML=DOC;
  dr.hidden=true;fl.hidden=false;}
i.addEventListener('change',show);
x.addEventListener('click',function(){clear();er.textContent='';});
['dragenter','dragover'].forEach(function(t){dr.addEventListener(t,function(e){e.preventDefault();dr.classList.add('on')})});
['dragleave','drop'].forEach(function(t){dr.addEventListener(t,function(e){e.preventDefault();dr.classList.remove('on')})});
dr.addEventListener('drop',function(e){if(e.dataTransfer&&e.dataTransfer.files.length){i.files=e.dataTransfer.files;show();}});
})();
</script>
<div style="display:flex;justify-content:flex-end"><button class="btn">Submit Leave</button></div></form></div>
<script>
(function(){var s=document.getElementById('ty'),last=JSON.stringify(<?=json_encode($LT)?>);
setInterval(async function(){try{
  var r=await fetch('staff.php?lt=1',{cache:'no-store'});var t=await r.json(),j=JSON.stringify(t);
  if(j===last)return;last=j;var v=s.value;s.innerHTML='';
  t.forEach(function(x){var o=document.createElement('option');o.value=x.code;o.textContent=x.code+' ('+x.name+')';s.appendChild(o)});
  if(t.some(function(x){return x.code===v}))s.value=v;
}catch(e){}},3000);})();
</script>
<?php }else{
 $L=rows(q('SELECT * FROM leave_requests WHERE user_id=? ORDER BY id DESC','i',$me['id']));
 $A=rows(q('SELECT * FROM attendance WHERE user_id=? AND work_date>=? ORDER BY work_date DESC','is',$me['id'],date('Y-m-01')));
 $th=0;$to=0;foreach($A as $a){$th+=(float)$a['hours'];$to+=(float)($a['overtime']??0);}
 $fd=7.0;$hd=3.0;
 try{foreach(rows(q("SELECT k,v FROM settings WHERE k IN('full_day_hours','half_day_hours')")) as $x){if($x['k']==='full_day_hours')$fd=(float)$x['v'];else $hd=(float)$x['v'];}}catch(mysqli_sql_exception $x){}
 $dt=function($a)use($fd,$hd){if(!$a['clock_out'])return '-';$h=(float)$a['hours'];return $h>=$fd?'Full day':($h>=$hd?'Half day':'Under half');};
 $nf=$nh=0;foreach($A as $a){$k=$dt($a);if($k==='Full day')$nf++;elseif($k==='Half day')$nh++;}?>
<?php bal_card($me['id']);?>
<div class="card"><h2>My Leave</h2><div class="wrap"><table><tr><th>Type</th><th>From</th><th>To</th><th>Days</th><th>Document</th><th>Status</th><th>Remark</th><th></th></tr>
<?php foreach($L as $l){echo '<tr><td>'.e($l['type']).'</td><td>'.$l['from_date'].'</td><td>'.$l['to_date'].'</td><td>'.e($l['days']+0).(!empty($l['half'])?' ('.($l['half']==='AM'?'morning off':'afternoon off').')':'').'</td><td>'.(!empty($l['doc_name'])?'<a href="staff.php?doc='.(int)$l['id'].'" target="_blank" rel="noopener">View</a>':'-').'</td><td>'.pill($l['status']).'</td><td style="white-space:normal;min-width:170px">'.(e($l['admin_remark']??'')?:'-').'</td><td>'.($l['status']==='Pending'?'<form class="i" method="post" onsubmit="return confirm(&quot;Cancel this leave request?&quot;)">'.csrf().'<input type="hidden" name="a" value="cancel"><input type="hidden" name="id" value="'.(int)$l['id'].'"><button class="btn s x">Cancel</button></form>':'').'</td></tr>';}
if(!$L)echo '<tr><td colspan="8" class="mut">No leave submitted yet.</td></tr>';?></table></div></div>
<div class="card"><h2>My Attendance This Month</h2>
<p class="mut">Total worked: <b><?=round($th,2)?></b> hours (lunch break taken out). Overtime: <b><?=round($to,2)?></b> hours. Full days: <b><?=$nf?></b>, half days: <b><?=$nh?></b>.</p>
<div class="wrap"><table><tr><th>Date</th><th>In</th><th>Out</th><th>In status</th><th>Out status</th><th>Hours</th><th>Overtime</th><th>Day</th></tr>
<?php foreach($A as $a)echo '<tr><td>'.$a['work_date'].'</td><td>'.$a['clock_in'].'</td><td>'.($a['clock_out']?:'-').'</td><td>'.pill((string)$a['in_status']).'</td><td>'.($a['out_status']?pill($a['out_status']):'-').'</td><td>'.($a['hours']??'-').'</td><td>'.($a['clock_out']?e($a['overtime']??0):'-').'</td><td>'.$dt($a).'</td></tr>';
if(!$A)echo '<tr><td colspan="8" class="mut">No attendance recorded this month.</td></tr>';?></table></div></div>
<?php }foot();