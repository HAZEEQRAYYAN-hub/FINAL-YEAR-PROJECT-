<?php
require 'config.php';need('admin');
$msg='';$today=date('Y-m-d');$me=(int)$_SESSION['u']['id'];
$dt=fn($v)=>preg_match('/^\d{4}-\d{2}-\d{2}$/',(string)$v)?$v:'';
if($_SERVER['REQUEST_METHOD']==='POST'){chk();
  $a=$_POST['a']??'';$id=(int)($_POST['id']??0);
  try{
    if($a==='save'){
      $un=trim($_POST['u']??'');$nm=trim($_POST['n']??'');$pw=$_POST['pw']??'';
      $hi=($_POST['ty']??'')==='Management';$rIn=$_POST['r']??'';$role=($hi&&$rIn!=='staff'&&in_array($rIn,array_keys(ROLE_LABELS),true))?$rIn:($hi?'manager':'staff');if(!is_full())$role='staff';   // only Admin / Super Admin can give a panel role
      $ty=($_POST['ty']??'')==='Intern'?'Intern':'Staff';
      $sd=$dt($_POST['sd']??'');$ed=$dt($_POST['ed']??'');$card=trim($_POST['c']??'');
      if(!$id&&$pw==='')$pw=$role==='staff'?DEFAULT_PASSWORD:DEFAULT_MGMT_PASSWORD;   // new account with no password typed: use the default one
      if($nm==='')$msg='Enter the name';
      elseif($sd!==''&&$ed!==''&&$ed<$sd)$msg='End date is before the start date';
      elseif($id&&$un==='')$msg='Enter the username';
      elseif($id&&rows(q('SELECT id FROM users WHERE username=? AND id<>?','si',$un,$id)))$msg='That username is already taken';
      elseif($id&&!is_full()&&in_array(rows(q('SELECT role FROM users WHERE id=?','i',$id))[0]['role']??'staff',ADMIN_ROLES,true))$msg='Only Admin or Super Admin can change this account';
      elseif($id){
        $old=rows(q('SELECT card_id FROM users WHERE id=?','i',$id))[0]['card_id']??null;
        q("UPDATE users SET username=?,name=?,role=?,staff_type=?,card_id=NULLIF(?,''),start_date=NULLIF(?,''),end_date=NULLIF(?,'') WHERE id=?",'sssssssi',$un,$nm,$role,$ty,$card,$sd,$ed,$id);
        if($card!==''&&$card!==(string)$old)q('INSERT INTO card_history(user_id,old_card,new_card,reason) VALUES(?,?,?,?)','isss',$id,$old,$card,$old===null?'New card':'Other');
        if($pw!==''){if(strlen($pw)<6)$msg='Password must be 6 or more characters';else q('UPDATE users SET password_hash=? WHERE id=?','si',password_hash($pw,PASSWORD_DEFAULT),$id);}
        elseif(!empty($_POST['rp']))q('UPDATE users SET password_hash=? WHERE id=?','si',password_hash($role==='staff'?DEFAULT_PASSWORD:DEFAULT_MGMT_PASSWORD,PASSWORD_DEFAULT),$id);   // reset to the default password
        $msg=$msg?:'Saved';
      }elseif($un===''||strlen($pw)<6)$msg='Enter a username and a password of 6 or more characters';
      else{
        q("INSERT INTO users(username,password_hash,role,name,card_id,staff_type,start_date,end_date) VALUES(?,?,?,?,NULLIF(?,''),?,NULLIF(?,''),NULLIF(?,''))",'ssssssss',$un,password_hash($pw,PASSWORD_DEFAULT),$role,$nm,$card,$ty,$sd,$ed);
        $msg='Added '.$nm;
      }
    }
    if($a==='toggle'&&$id!==$me){
      $U=rows(q('SELECT active,role FROM users WHERE id=?','i',$id))[0]??null;
      if($U&&!is_full()&&in_array($U['role'],ADMIN_ROLES,true)){$msg='Only Admin or Super Admin can change this account';}
      elseif($U&&$U['active']){q('UPDATE users SET active=0,end_date=COALESCE(end_date,?) WHERE id=?','si',$today,$id);$msg='Deactivated. This person can no longer clock in or log in.';}
      elseif($U){q('UPDATE users SET active=1,end_date=IF(end_date<?,NULL,end_date) WHERE id=?','si',$today,$id);$msg='Activated';}
    }
    if($a==='delete'&&!is_full())$msg='Only Admin or Super Admin can delete users';
    elseif($a==='delete'&&$id!==$me){
      doc_purge($id);q('DELETE FROM leave_requests WHERE user_id=?','i',$id);q('DELETE FROM users WHERE id=?','i',$id);$msg='User deleted (attendance records are kept)';
    }
  }catch(mysqli_sql_exception $x){$msg='That username or Card ID already exists';}
  if(($a==='save'&&($msg==='Saved'||strncmp($msg,'Added ',6)===0))||$a==='toggle'||$a==='delete'){$_SESSION['flash']=$msg;header('Location: manage_staff.php');exit;}   // back to a clean Add form
}
if(!empty($_SESSION['flash'])){$msg=$_SESSION['flash'];unset($_SESSION['flash']);}
$E=isset($_GET['edit'])?(rows(q('SELECT * FROM users WHERE id=?','i',(int)$_GET['edit']))[0]??null):null;
$U=rows(q('SELECT * FROM users ORDER BY role,name'));
$rank=['super_admin'=>1,'admin'=>2,'ceo'=>3,'manager'=>4,'hr'=>5,'staff'=>6];   // highest role first, then by name
usort($U,fn($a,$b)=>[$rank[$a['role']]??9,strtolower($a['name'])]<=>[$rank[$b['role']]??9,strtolower($b['name'])]);
function st($u,$t){if(!$u['active'])return ['Inactive','bad'];if($u['start_date']&&$u['start_date']>$t)return ['Not started','warn'];if($u['end_date']&&$u['end_date']<$t)return ['Ended','mut'];return ['Active','ok'];}
head('Manage staff','admin.php',admin_tabs(),'manage_staff.php');
if($msg)echo '<div class="msg">'.e($msg).'</div>';?>
<div class="card"><h2><?=$E?'Edit '.e($E['name']):'Add New Staff or Intern'?></h2>
<form method="post"><?=csrf()?><input type="hidden" name="a" value="save"><input type="hidden" name="id" value="<?=$E?(int)$E['id']:0?>"><div class="row">
<div><label for="n">Full Name</label><input id="n" name="n" required value="<?=e($E['name']??'')?>"></div>
<div><label for="u">Username (Login)</label><input id="u" name="u" required value="<?=e($E['username']??'')?>"></div>
<div><label for="pw"><?=$E?'New password (empty = keep)':'Password (empty = default)'?></label><input id="pw" name="pw" type="password" autocomplete="new-password"></div>
<div><label for="c">Card ID</label><input id="c" name="c" value="<?=e($E['card_id']??'')?>"></div></div>
<div class="row">
<div><label for="ty">Type</label><select id="ty" name="ty" onchange="tyr()"><?php $curT=$E?(($E['role']??'staff')!=='staff'?'Management':($E['staff_type']??'Staff')):'Staff';foreach(array_merge(['Staff','Intern'],is_full()?['Management']:[]) as $o)echo '<option'.($curT===$o?' selected':'').'>'.$o.'</option>';?></select></div>
<div><label for="r">Role</label><select id="r" name="r"><?php foreach(ROLE_OPTS as $k=>$o){if($k!=='staff'&&(!is_full()||(in_array($k,['super_admin','admin'],true)&&($E['role']??'')!==$k)))continue;echo '<option value="'.$k.'" data-g="'.($k==='staff'?'s':'h').'"'.(($E['role']??'staff')===$k?' selected':'').'>'.$o.'</option>';}?></select></div>
<div><label for="sd">Start Date</label><input id="sd" name="sd" type="date" value="<?=e($E['start_date']??'')?>"></div>
<div><label for="ed">End Date (Interns)</label><input id="ed" name="ed" type="date" value="<?=e($E['end_date']??'')?>"></div></div>
<?php if($E)echo '<label style="display:flex;align-items:center;gap:8px;margin-top:12px"><input type="checkbox" name="rp" value="1" style="width:auto;margin:0"> Reset password to the default one</label>';?>
<button class="btn"><?=$E?'Save changes':'Add'?></button> <?php if($E)echo '<a href="manage_staff.php" class="btn" style="text-decoration:none;display:inline-block;background:var(--soft);color:var(--tx);box-shadow:inset 0 0 0 1.5px var(--ln);margin-left:6px">Cancel</a>';?></form></div>
<script>
function tyr(){var hd=document.getElementById('ty').value==='Management',r=document.getElementById('r'),f=null;
  [].forEach.call(r.options,function(o){var ok=(o.dataset.g==='h')===hd;o.disabled=!ok;o.hidden=!ok;if(ok&&!f)f=o;});
  if(f&&r.options[r.selectedIndex].disabled)r.value=f.value;}
tyr();
</script>

<style>.stf{font-size:13.5px;table-layout:fixed;width:100%;min-width:860px}.stf td{overflow-wrap:anywhere}.stf th,.stf td{padding:10px 4px;white-space:normal}.stf th:nth-child(n+5),.stf td:nth-child(n+5){white-space:nowrap}.stf th:last-child,.stf td:last-child{white-space:nowrap}.stf .btn.s{margin:0 4px 0 0;padding:4px 9px}</style>
<?php foreach([['Admin and Other Roles',array_filter($U,fn($x)=>$x['role']!=='staff'),'No other users.'],['Staff',array_filter($U,fn($x)=>$x['role']==='staff'),'No staff yet.']] as [$ttl,$list,$empty]){?>
<div class="card"><h2><?=e($ttl)?></h2><div class="wrap"><table class="stf"><colgroup><col style="width:9%"><col style="width:10.5%"><col style="width:10.5%"><col style="width:11%"><col style="width:9%"><col style="width:9.5%"><col style="width:9.5%"><col style="width:8%"><col style="width:23%"></colgroup><tr><th>Name</th><th>Username</th><th>Type</th><th>Role</th><th>Card ID</th><th>Start</th><th>End</th><th>Status</th><th></th></tr>
<?php foreach($list as $u){[$l,$c]=st($u,$today);
 echo '<tr><td>'.e($u['name']).'</td><td>'.e($u['username']).'</td><td>'.e($u['role']!=='staff'?'Management':$u['staff_type']).'</td><td>'.e(ROLE_LABELS[$u['role']]??$u['role']).'</td><td>'.e($u['card_id']?:'-').'</td><td>'.e($u['start_date']?:'-').'</td><td>'.e($u['end_date']?:'-').'</td><td><span class="p '.$c.'">'.$l.'</span></td><td>';
 $lock=!is_full()&&in_array($u['role'],ADMIN_ROLES,true);   // HR / Manager cannot touch admin accounts
 if(!$lock)echo '<a class="btn s" style="text-decoration:none;display:inline-block" href="?edit='.$u['id'].'">Edit</a>';
 if(!$lock&&(int)$u['id']!==$me){
  echo '<form class="i" method="post">'.csrf().'<input type="hidden" name="a" value="toggle"><input type="hidden" name="id" value="'.$u['id'].'"><button class="btn s">'.($u['active']?'Deactivate':'Activate').'</button></form>';
  if(is_full())echo '<form class="i" method="post" onsubmit="return confirm(&quot;Delete this person and their leave requests? Attendance records are kept.&quot;)">'.csrf().'<input type="hidden" name="a" value="delete"><input type="hidden" name="id" value="'.$u['id'].'"><button class="btn s x">Delete</button></form>';
 }
 echo '</td></tr>';}
if(!$list)echo '<tr><td colspan="9" class="mut">'.e($empty).'</td></tr>';?></table></div></div>
<?php }
foot();