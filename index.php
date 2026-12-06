<?php
require 'config.php';
if(isset($_GET['out'])){
  if($_GET['out']==='staff'){session_write_close();session_name('ATTSTAFF');session_start();}
  session_destroy();header('Location: index.php');exit;}
$err='';
if($_SERVER['REQUEST_METHOD']==='POST'){chk();
  $u=rows(q('SELECT * FROM users WHERE username=?','s',trim($_POST['u']??'')))[0]??null;
  if($u&&$u['active']&&password_verify($_POST['p']??'',$u['password_hash'])){
    if(!in_array($u['role'],ADMIN_ROLES,true)){session_write_close();session_name('ATTSTAFF');session_start();}   // staff use their own session
    session_regenerate_id(true);
    $_SESSION['u']=['id'=>$u['id'],'role'=>$u['role'],'name'=>$u['name'],'card'=>$u['card_id']];
    header('Location: '.(in_array($u['role'],ADMIN_ROLES,true)?'admin.php':'staff.php'));exit;
  }
  $err='Wrong username or password';
}
head('Log in');?>
<div class="card" style="max-width:340px;margin:50px auto"><h2>Log in</h2>
<form method="post"><?=csrf()?>
<label for="u">Username</label><input id="u" name="u" required autofocus>
<label for="p">Password</label>
<div style="position:relative"><input id="p" name="p" type="password" required style="padding-right:46px">
<button type="button" id="eye" title="Show password" aria-label="Show password" style="position:absolute;right:6px;top:50%;transform:translateY(-50%);background:none;border:0;color:var(--mut);cursor:pointer;padding:6px;display:grid;place-items:center;margin:0"></button></div>
<button class="btn">Log in</button></form>
<p class="bad"><?=e($err)?></p></div>
<script>
(function(){var p=document.getElementById('p'),b=document.getElementById('eye');
var S='<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">';
var on=S+'<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8S1 12 1 12z"/><circle cx="12" cy="12" r="3"/></svg>';
var off=S+'<path d="M17.9 17.9A10.9 10.9 0 0 1 12 20C5 20 1 12 1 12a18.5 18.5 0 0 1 5.1-5.9M9.9 4.2A9.1 9.1 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.2 3.2M1 1l22 22"/></svg>';
b.innerHTML=on;
b.onclick=function(){var show=p.type==='password';p.type=show?'text':'password';b.innerHTML=show?off:on;b.title=b.ariaLabel=show?'Hide password':'Show password';p.focus();};
})();
</script>
<?php foot();