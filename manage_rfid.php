<?php
require 'config.php';need('admin');
$now=date('Y-m-d H:i:s');$msg='';
$WAIT=30;                                       // seconds the system waits for the new card to be tapped
if(isset($_GET['status'])){                       // used by the page to wait for the tap
  header('Content-Type: application/json');header('Cache-Control: no-store');
  $w=rows(q('SELECT user_id,reason FROM pending_enroll WHERE id=1 AND expires_at>?','s',$now));
  $h=rows(q('SELECT h.id,h.new_card,h.reason,u.name FROM card_history h JOIN users u ON u.id=h.user_id ORDER BY h.id DESC LIMIT 1'))[0]??['id'=>0];
  echo json_encode(['waiting'=>count($w)>0,'scan'=>$w&&$w[0]['reason']==='Scan','hid'=>(int)$h['id'],'name'=>$h['name']??'','card'=>$h['new_card']??'','reason'=>$h['reason']??'']);exit;
}
$WHY=['New card','Lost','Damaged','Replaced','Other'];
$dt=fn($v)=>preg_match('/^\d{4}-\d{2}-\d{2}$/',(string)$v)?$v:'';
function mkuser($n){$b=strtolower(preg_replace('/[^a-z0-9]/i','',$n))?:'user';$u=$b;$i=1;while(rows(q('SELECT id FROM users WHERE username=?','s',$u)))$u=$b.(++$i);return $u;}
if($_SERVER['REQUEST_METHOD']==='POST'){chk();
  if(isset($_POST['mode']))$_POST['id']=$_POST['mode']==='new'?'new':($_POST['pid']??'');   // form 1: new person or existing person
  $a=$_POST['a']??'';$id=(int)($_POST['id']??0);
  $why=in_array($_POST['why']??'',$WHY,true)?$_POST['why']:'Other';
  $U=rows(q('SELECT id,card_id FROM users WHERE id=?','i',$id))[0]??null;
  if($a==='cancel'){q('DELETE FROM pending_enroll WHERE id=1');$msg='Cancelled';}
  elseif($a==='scan'){                                              // step 1: wait for the OLD card
    $sw=in_array($_POST['why']??'',['Damaged','Replaced'],true)?$_POST['why']:'Replaced';
    q("REPLACE INTO pending_enroll(id,user_id,reason,new_name,expires_at) VALUES(1,NULL,'Scan',?,?)",'ss',$sw,date('Y-m-d H:i:s',time()+20));
    $msg='Ready. Tap the old card on the reader within 20 seconds.';
  }
  elseif($a==='confirm'){                                           // step 2: admin edits name / username / Card ID, then saves or scans the NEW card
    $H1=rows(q("SELECT p.user_id,p.reason,u.card_id FROM pending_enroll p JOIN users u ON u.id=p.user_id WHERE p.id=1 AND p.new_name='HOLD' AND p.expires_at>?",'s',$now))[0]??null;
    $nn=trim($_POST['n']??'');$un2=trim($_POST['un']??'');$cid=trim($_POST['cid']??'');
    $go=($_POST['go']??'')==='save'?'save':'card';
    if(!$H1)$msg='Time is up. Press Scan old card again.';
    elseif($nn==='')$msg='Enter the name';
    elseif($un2==='')$msg='Enter the username';
    elseif(rows(q('SELECT id FROM users WHERE username=? AND id<>?','si',$un2,$H1['user_id'])))$msg='That username is taken';
    elseif($go==='save'&&$cid==='')$msg='Enter the Card ID';
    elseif($go==='save'&&$cid!==(string)$H1['card_id']&&rows(q('SELECT id FROM users WHERE card_id=? AND id<>?','si',$cid,$H1['user_id'])))$msg='That Card ID is used by another person';
    elseif($go==='save'&&$cid!==(string)$H1['card_id']&&rows(q('SELECT id FROM card_history WHERE old_card=?','s',$cid)))$msg='That Card ID was retired earlier';
    else{
      try{
        q('UPDATE users SET name=?,username=? WHERE id=?','ssi',$nn,$un2,$H1['user_id']);
        if($go==='save'){                                            // option A: save the typed changes, no new card needed
          if($cid!==(string)$H1['card_id']){
            q('UPDATE users SET card_id=? WHERE id=?','si',$cid,$H1['user_id']);
            q('INSERT INTO card_history(user_id,old_card,new_card,reason) VALUES(?,?,?,?)','isss',$H1['user_id'],$H1['card_id'],$cid,$H1['reason']);
          }
          q('DELETE FROM pending_enroll WHERE id=1');
          $msg='Saved. Name, username and Card ID are updated. No new card is waiting: to register a new card, press Scan old card again and choose Replace card.';
        }else{                                                       // option B: save name + username, then scan the NEW card
          q("UPDATE pending_enroll SET new_name=NULL,expires_at=? WHERE id=1",'s',date('Y-m-d H:i:s',time()+$WAIT));
          $msg='Ready. Tap the NEW card on the reader within '.$WAIT.' seconds.';
        }
      }catch(mysqli_sql_exception $x){$msg='That username or Card ID already exists';}
    }
  }
  elseif($a==='enroll'&&($_POST['id']??'')==='new'){               // brand-new person
    $nm=trim($_POST['n']??'');$hi=($_POST['ty']??'')==='Management';$hrole=in_array($_POST['hr']??'',HIGH_ROLES,true)?$_POST['hr']:'manager';$ty=($_POST['ty']??'')==='Intern'?'Intern':'Staff';
    $sd=$dt($_POST['sd']??'');$ed=$dt($_POST['ed']??'');$un=trim($_POST['u']??'');$pw=$_POST['pw']??'';
    if($nm==='')$msg='Enter the name';
    elseif($hi&&!is_full())$msg='Only Admin or Super Admin can add CEO, Department Manager or HR Manager';
    elseif($sd!==''&&$ed!==''&&$ed<$sd)$msg='End date is before the start date';
    elseif($pw!==''&&strlen($pw)<6)$msg='Password must be 6 or more characters';
    elseif($un!==''&&rows(q('SELECT id FROM users WHERE username=?','s',$un)))$msg='That username is taken';
    else{
      if($un==='')$un=mkuser($nm);
      $gen=$pw==='';if($gen)$pw=bin2hex(random_bytes(4));
      if($hi){                                                      // CEO / Department Manager / HR Manager: create the account now, then wait for its card
        q("INSERT INTO users(username,password_hash,role,name,staff_type,start_date,end_date) VALUES(?,?,?,?,'Staff',NULLIF(?,''),NULLIF(?,''))",'ssssss',$un,password_hash($pw,PASSWORD_DEFAULT),$hrole,$nm,$sd,$ed);
        q("REPLACE INTO pending_enroll(id,user_id,reason,expires_at) VALUES(1,?,'New card',?)",'is',$db->insert_id,date('Y-m-d H:i:s',time()+$WAIT));
      }else q("REPLACE INTO pending_enroll(id,user_id,reason,expires_at,new_name,new_type,new_username,new_hash,new_start,new_end) VALUES(1,NULL,'New card',?,?,?,?,?,NULLIF(?,''),NULLIF(?,''))",'sssssss',date('Y-m-d H:i:s',time()+$WAIT),$nm,$ty,$un,password_hash($pw,PASSWORD_DEFAULT),$sd,$ed);
      $_SESSION['np']=['n'=>$nm,'u'=>$un,'p'=>$gen?$pw:null];
      $msg='Ready. Tap the new card on the reader within '.$WAIT.' seconds.';
    }
  }
  elseif($a==='enroll'){
    if(!$U)$msg='Choose a person';
    elseif($why==='New card'&&$U['card_id']!==null)$msg='This person already has a card. Use the lost, damaged or replaced section';
    elseif($why!=='New card'&&$U['card_id']===null)$msg='This person has no card yet. Use Add a new card';
    else{q('REPLACE INTO pending_enroll(id,user_id,reason,expires_at) VALUES(1,?,?,?)','iss',$id,$why,date('Y-m-d H:i:s',time()+$WAIT));
      $msg='Ready. Tap the new card on the reader within '.$WAIT.' seconds.';}
  }
}
$P=rows(q("SELECT id,name,staff_type,card_id,active FROM users WHERE role IN ('staff','".implode("','",HIGH_ROLES)."') ORDER BY name"));
$H=rows(q("SELECT h.*,u.name FROM card_history h JOIN users u ON u.id=h.user_id ORDER BY h.id DESC LIMIT 30"));
$pend=rows(q('SELECT COALESCE(u.name,p.new_name) name,p.expires_at FROM pending_enroll p LEFT JOIN users u ON u.id=p.user_id WHERE p.id=1 AND p.expires_at>?','s',$now))[0]??null;
if(!$pend)unset($_SESSION['np']);
$SCN=rows(q("SELECT expires_at FROM pending_enroll WHERE id=1 AND reason='Scan' AND expires_at>?",'s',$now))[0]??null;
if($SCN)$pend=null;
$HOLD=rows(q("SELECT p.expires_at,p.reason,u.name,u.username,u.card_id FROM pending_enroll p JOIN users u ON u.id=p.user_id WHERE p.id=1 AND p.new_name='HOLD' AND p.expires_at>?",'s',$now))[0]??null;
if($HOLD)$pend=null;
$hid0=(int)rows(q('SELECT COALESCE(MAX(id),0) m FROM card_history'))[0]['m'];
head('Manage RFID','admin.php',admin_tabs(),'manage_rfid.php');
if($msg)echo '<div class="msg">'.e($msg).'</div>';
$why='';foreach($WHY as $w)$why.='<option>'.$w.'</option>';
$optsNew='';$optsOld='<option value="">Choose...</option>';
foreach($P as $x){
  if($x['card_id']===null)$optsNew.='<option value="'.$x['id'].'">'.e($x['name']).'</option>';
  else $optsOld.='<option value="'.$x['id'].'">'.e($x['name']).' (card: '.e($x['card_id']).')</option>';
}?>
<?php $v=in_array($_GET['v']??'',['cards','history'],true)?$_GET['v']:'register';
subtabs('manage_rfid.php?v=',['register'=>'Register Card','cards'=>'Current Cards','history'=>'Card History'],$v);
if($v==='register'){
if($SCN){?>
<div class="card"><h2>Scan the old card</h2>
<p style="font-size:18px;font-weight:600">Tap the card you want to replace on the reader now...</p>
<p class="mut">The system will show the name of the person who holds it. Time left: <b id="left"><?=max(0,strtotime($SCN['expires_at'])-time())?></b> seconds</p>
<form method="post"><?=csrf()?><input type="hidden" name="a" value="cancel"><button class="btn x">Cancel</button></form>
<script>
let left=<?=max(0,strtotime($SCN['expires_at'])-time())?>;
setInterval(()=>{left=Math.max(0,left-1);document.getElementById('left').textContent=left;},1000);
const t=setInterval(async()=>{try{
  const r=await (await fetch('manage_rfid.php?status=1',{cache:'no-store'})).json();
  if(!r.scan){clearInterval(t);location.href='manage_rfid.php';}   // old card detected (next step) or time is up
}catch(e){}},1500);
</script></div>
<?php }elseif($HOLD){?>
<div class="card"><h2>Old card found</h2>
<p style="font-size:18px;font-weight:600">This card belongs to <?=e($HOLD['name'])?> (card: <?=e($HOLD['card_id'])?>)</p>
<p class="mut">Edit what you want to change. Time left: <b id="left"><?=max(0,strtotime($HOLD['expires_at'])-time())?></b> seconds</p>
<form method="post" autocomplete="off"><?=csrf()?><input type="hidden" name="a" value="confirm">
<div class="row">
<div><label for="hn">Name</label><input id="hn" name="n" required value="<?=e($HOLD['name'])?>"></div>
<div><label for="hu">Username (login)</label><input id="hu" name="un" required value="<?=e($HOLD['username'])?>"></div>
<div><label for="hc">Card ID</label><input id="hc" name="cid" value="<?=e($HOLD['card_id'])?>"></div></div>
<p class="mut" style="margin:10px 0 0"><b>Save changes</b> saves the name, username and the Card ID you typed (same physical card, or type the new Card ID by hand). <b>Replace card: scan new card</b> saves the name and username, then you tap a NEW card and its Card ID is set automatically (the Card ID box above is ignored). If the username changes, the person must log in with the new one.</p>
<button class="btn" name="go" value="save">Save changes</button>
<button class="btn" name="go" value="card">Replace card: scan new card</button></form>
<form method="post" style="margin-top:8px"><?=csrf()?><input type="hidden" name="a" value="cancel"><button class="btn x">Cancel</button></form>
<script>
let left=<?=max(0,strtotime($HOLD['expires_at'])-time())?>;
setInterval(()=>{left=Math.max(0,left-1);document.getElementById('left').textContent=left;if(left<=0)location.href='manage_rfid.php';},1000);
</script></div>
<?php }elseif($pend){?>
<div class="card" id="wc"><h2>Waiting for a card</h2>
<p id="wait" style="font-size:18px;font-weight:600">Waiting for a card for <?=e($pend['name'])?>... tap the new card on the reader now.</p>
<p class="mut">Time left: <b id="left"><?=max(0,strtotime($pend['expires_at'])-time())?></b> seconds</p>
<?php $np=$_SESSION['np']??null;if($np){?><p class="mut">Login for <?=e($np['n'])?>: username <b><?=e($np['u'])?></b><?=$np['p']?', password <b>'.e($np['p']).'</b> (note it down now)':''?></p><?php }?>
<form method="post"><?=csrf()?><input type="hidden" name="a" value="cancel"><button class="btn x">Cancel</button></form>
<script>
const hid0=<?=$hid0?>;
let left=<?=max(0,strtotime($pend['expires_at'])-time())?>;
const cd=setInterval(()=>{left=Math.max(0,left-1);const e=document.getElementById('left');if(e)e.textContent=left;if(left<=0)clearInterval(cd);},1000);
const cred=<?=json_encode($np?('username '.$np['u'].($np['p']?', password '.$np['p']:'')):'')?>;
const t=setInterval(async()=>{try{
  const r=await (await fetch('manage_rfid.php?status=1',{cache:'no-store'})).json();
  if(!r.waiting){clearInterval(t);
    const ok=r.hid>hid0,w=document.getElementById('wait');
    if(ok){const c=document.getElementById('wc');c.innerHTML='';
      const mk=(tag,txt,st)=>{const x=document.createElement(tag);x.textContent=txt;if(st)x.style.cssText=st;c.appendChild(x);return x;};
      mk('h2','Card has been '+(r.reason&&r.reason!=='New card'?'replaced':'added'));
      mk('p',r.name+' ('+r.card+') can use the new card now.','font-size:18px;font-weight:600');
      if(cred)mk('p','Login: '+cred+' (note it down now)','color:var(--mut)');
      const a=mk('a','Done');a.href='manage_rfid.php';a.className='btn';a.style.cssText='text-decoration:none;display:inline-block;margin-top:6px';
      if(!cred)setTimeout(()=>location.href='manage_rfid.php',4000);}
    else{w.textContent='Time is up. Press Start again.';setTimeout(()=>location.href='manage_rfid.php',2500);}}
}catch(e){}},2000);
</script></div>
<?php }else{?>
<div class="card"><h2>1. Add a New Card</h2>
<form method="post" autocomplete="off"><?=csrf()?><input type="hidden" name="a" value="enroll"><input type="hidden" name="why" value="New card">
<label style="display:flex;gap:8px;align-items:center;font-size:15px;color:var(--tx)"><input type="radio" name="mode" value="new" checked style="width:auto" onchange="sw()"> New person</label>
<div id="nw"><div class="row">
<div><label for="n">Full Name</label><input id="n" name="n" autocomplete="off" placeholder="e.g. Nurul Izzah"></div>
<div><label for="ty">Type</label><select id="ty" name="ty" onchange="sw()"><option>Staff</option><option>Intern</option><?php if(is_full()){?><option>Management</option><?php }?></select></div>
<div id="ew" style="display:none"><label for="ed">Last day of internship</label><input id="ed" name="ed" type="date"></div>
<div id="hw" style="display:none"><label for="hr">Role</label><select id="hr" name="hr"><?php foreach(HIGH_ROLES as $k)echo '<option value="'.$k.'">'.e(ROLE_LABELS[$k]).'</option>';?></select></div></div></div>
<?php if($optsNew!==''){?>
<div id="ow" style="display:none"><label for="pid">Person</label><select id="pid" name="pid"><option value="">Choose...</option><?=$optsNew?></select></div>
<?php }?>
<button class="btn">Start</button></form>
<script>
function sw(){const n=document.querySelector('input[name=mode]:checked').value==='new';
  document.getElementById('nw').style.display=n?'block':'none';
  const o=document.getElementById('ow');if(o)o.style.display=n?'none':'block';
  document.getElementById('ew').style.display=(n&&document.getElementById('ty').value==='Intern')?'block':'none';
  const hw=document.getElementById('hw');if(hw)hw.style.display=(n&&document.getElementById('ty').value==='Management')?'block':'none';}
window.addEventListener('load',()=>setTimeout(()=>{const f=document.getElementById('n');if(f&&document.activeElement!==f)f.value='';},300));
</script></div>

<div class="card"><h2>2. Damaged, Lost or Replaced Card</h2>
<p class="mut">Choose the person and the reason, press Start, then tap the new card.</p>
<form method="post"><?=csrf()?><input type="hidden" name="a" value="enroll"><div class="row">
<div><label for="ido">Full Name</label><select id="ido" name="id" required><?=$optsOld?></select></div>
<div><label for="whyo">Reason</label><select id="whyo" name="why"><option>Damaged</option><option>Lost</option><option>Replaced</option></select></div></div>
<button class="btn">Start</button></form></div>
<?php }
} if($v==='cards'){?>

<div class="card"><h2>Current Cards</h2><div class="wrap"><table><tr><th>Name</th><th>Type</th><th>Card ID</th><th>Card</th></tr>
<?php foreach($P as $x)echo '<tr><td>'.e($x['name']).'</td><td>'.e($x['staff_type']).'</td><td>'.e($x['card_id']?:'-').'</td><td>'.($x['card_id']?'<span class="p ok">Active</span>':'<span class="p bad">No card</span>').'</td></tr>';
if(!$P)echo '<tr><td colspan="4" class="mut">No staff yet.</td></tr>';?></table></div></div>

<?php } if($v==='history'){?>
<div class="card"><h2>Card History</h2><div class="wrap"><table><tr><th>Date</th><th>Name</th><th>Old card</th><th>New card</th><th>Reason</th></tr>
<?php foreach($H as $h)echo '<tr><td>'.e($h['changed_at']).'</td><td>'.e($h['name']).'</td><td>'.e($h['old_card']?:'-').'</td><td>'.e($h['new_card']?:'-').'</td><td>'.e($h['reason']).'</td></tr>';
if(!$H)echo '<tr><td colspan="5" class="mut">No card changes yet.</td></tr>';?></table></div></div>
<?php }
foot();