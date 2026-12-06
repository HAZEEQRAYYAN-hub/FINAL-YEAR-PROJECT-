<?php
// ===== SETTINGS =====
const DB_HOST='localhost', DB_USER='root', DB_PASS='', DB_NAME='attendance_db';
const TAP_KEY='12345';           // secret the NodeMCU must send
const WORK_START='09:00', WORK_END='17:00';
const OFFICE_CLOSE='18:00';                // no taps accepted from this time
const LATE_GRACE=0, EARLIEST='06:00', MIN_GAP=1;   // minutes / time
date_default_timezone_set('Asia/Kuala_Lumpur');
// Roles. Admin and Super Admin can do everything; HR and Manager use the admin panel but cannot delete users, change admin accounts or open Settings.
const ROLE_LABELS=['staff'=>'Staff','hr'=>'HR','admin'=>'Admin','manager'=>'Manager','super_admin'=>'Super Admin'];
const ROLE_OPTS=['staff'=>'Staff (Normal Login)','hr'=>'HR (Human Resources)','admin'=>'Admin','manager'=>'Manager','super_admin'=>'Super Admin (Boss / Owner)'];
const ADMIN_ROLES=['admin','super_admin','hr','manager'];
const FULL_ROLES=['admin','super_admin'];
const ADMIN_TABS=['live'=>'Live Today','report'=>'Reports','leaves'=>'Leave Requests','manage_staff.php'=>'Manage Staff','manage_rfid.php'=>'Manage RFID'];
// ====================
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
// Login sessions: kept in our own folder (phpMyAdmin etc. cannot delete them), valid 8 hours of inactivity,
// and admin and staff use separate sessions so both can be open in one browser.
$sp=__DIR__.'/sessions';
if(!is_dir($sp)){@mkdir($sp,0700,true);@file_put_contents($sp.'/.htaccess',"Require all denied\n");}
if(is_dir($sp)&&is_writable($sp))session_save_path($sp);
ini_set('session.gc_maxlifetime','28800');
session_name(strcasecmp(basename($_SERVER['SCRIPT_NAME']??''),'staff.php')===0?'ATTSTAFF':'ATTADMIN');
session_set_cookie_params(['lifetime'=>0,'path'=>'/','httponly'=>true,'samesite'=>'Lax']);
if(strcasecmp(basename($_SERVER['SCRIPT_NAME']??''),'tap.php')!==0)session_start();   // card taps do not need a session
$db=new mysqli(DB_HOST,DB_USER,DB_PASS,DB_NAME); $db->set_charset('utf8mb4');
$refresh='';

function q($sql,$types='',...$p){global $db;$s=$db->prepare($sql);if($types)$s->bind_param($types,...$p);$s->execute();return $s;}
function rows($s){return $s->get_result()->fetch_all(MYSQLI_ASSOC);}
function e($v){return htmlspecialchars((string)$v,ENT_QUOTES);}
function mins($t){[$h,$m]=explode(':',$t);return $h*60+$m;}
function wd($a,$b){$n=0;for($d=strtotime($a);$d<=strtotime($b);$d+=86400)if(date('N',$d)<6)$n++;return $n;}
function is_full(){return in_array($_SESSION['u']['role']??'',FULL_ROLES,true);}
function admin_tabs(){return is_full()?ADMIN_TABS+['settings.php'=>'Settings']:ADMIN_TABS;}
function need($role){$r=$_SESSION['u']['role']??'';
  $ok=$role==='admin'?in_array($r,ADMIN_ROLES,true):($role==='full'?in_array($r,FULL_ROLES,true):$r===$role);
  if(!$ok){header('Location: '.($role==='full'&&in_array($r,ADMIN_ROLES,true)?'admin.php':'index.php'));exit;}}
function csrf(){if(empty($_SESSION['t']))$_SESSION['t']=bin2hex(random_bytes(16));return '<input type="hidden" name="t" value="'.$_SESSION['t'].'">';}
function chk(){if(!hash_equals($_SESSION['t']??'',$_POST['t']??''))die('Bad request');}
function is_current($u,$d){return !empty($u['active'])&&(empty($u['start_date'])||$u['start_date']<=$d)&&(empty($u['end_date'])||$u['end_date']>=$d);}
function pill($s){$c=preg_match('/On Time|Approved/',$s)?'ok':(preg_match('/Late|Pending|leave|Early/',$s)?'warn':(preg_match('/Rejected|Not in/',$s)?'bad':'mut'));return '<span class="p '.$c.'">'.e($s).'</span>';}

function head($title,$base='',$tabs=[],$cur=''){global $refresh;
$app=!empty($tabs);
echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e($title).'</title>'.$refresh.'<link href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;500;600;700&display=swap" rel="stylesheet"><style>';
echo <<<'CSS'
:root{--bg:#0b0d16;--card:#121521;--tx:#eceef6;--mut:#8f94ab;--pri:#9b51d8;--prx:#fff;--ln:#222639;--ok:#5fd39a;--warn:#f5a04b;--bad:#ff7d8d;--hd:#0e101b;--soft:#1d1830;--on:#1d1830;--inp:#0d101a;--stx:#a9aec4;--acc:#c78cf4;color-scheme:dark}
[data-theme="light"]{--bg:#f4effc;--card:#fbf8ff;--tx:#2a2140;--mut:#7b7391;--pri:#8b5cd6;--prx:#fff;--ln:#e1d6f3;--ok:#1f7a4a;--warn:#b0600a;--bad:#c0304a;--hd:#ebe3f8;--soft:#e8defa;--on:#dccdf3;--inp:#fff;--stx:#5f5578;--acc:#6f3fb8;color-scheme:light}
*{box-sizing:border-box}
body{margin:0;font:15px/1.5 "Instrument Sans",system-ui,-apple-system,"Segoe UI",sans-serif;background:var(--bg);color:var(--tx)}
a{color:inherit}
:focus-visible{outline:2px solid var(--pri);outline-offset:2px}
body.app{display:grid;grid-template-columns:230px 1fr;min-height:100vh}
main{width:100%;max-width:1100px;margin:0 auto;padding:26px clamp(14px,3vw,36px) 48px;min-width:0}

/* sidebar (pages with tabs) */
.side{background:var(--hd);color:var(--stx);border-right:1px solid var(--ln);padding:22px 14px;display:flex;flex-direction:column;gap:6px;position:sticky;top:0;height:100vh}
.brand{color:var(--acc);font-weight:700;font-size:17px;padding:0 10px 18px;white-space:nowrap}
.side nav{display:flex;flex-direction:column;gap:2px;margin:0}
.side nav a{display:flex;justify-content:space-between;align-items:center;padding:10px 12px;border-radius:8px;border-left:3px solid transparent;font-weight:500;color:var(--stx);text-decoration:none}
.side nav a:hover{background:var(--soft);color:var(--tx)}
.side nav a.on{background:var(--on);color:var(--acc);border-left-color:var(--pri);font-weight:600}
.count{background:var(--pri);color:#fff;border-radius:99px;font-size:12px;font-weight:700;padding:0 8px}
.who{padding:12px;border-top:1px solid var(--ln);font-size:13px;display:flex;flex-direction:column;gap:2px;margin-top:auto}
.who b{color:var(--tx);font-size:14px;margin-bottom:8px;text-align:center}
.who a{display:inline-block;text-align:center;color:var(--bad);border:1.5px solid currentColor;border-radius:10px;padding:6px 16px;font-weight:500;text-decoration:none}
.who a:hover{background:var(--bad);color:#fff}
.ur{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:10px}.ur b{flex:1;min-width:0;margin:0;font-size:14px;font-weight:500;line-height:38px;text-align:left;color:var(--tx);overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.ur .tgl{flex:none;width:38px;height:38px}.who a{font-size:14px}
.tgl{background:transparent;color:var(--stx);border:1.5px solid var(--ln);border-radius:10px;width:38px;height:38px;padding:0;display:inline-grid;place-items:center;align-self:center;cursor:pointer}.tgl svg{width:19px;height:19px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.side>.tgl{margin-top:auto;margin-bottom:14px}
.tgl:hover{background:var(--soft);color:var(--tx)}
header .tgl{margin:0}

/* top bar (login page only) */
header{background:var(--hd);color:var(--tx);border-bottom:1px solid var(--ln);padding:14px 22px;display:flex;align-items:center;gap:14px;flex-wrap:wrap}
header b{font-size:17px;flex:1}

/* cards, forms, buttons */
.card{background:var(--card);border:1px solid var(--ln);border-radius:14px;padding:18px 20px;margin-bottom:16px}
h2{margin:0 0 14px;font-size:16px;font-weight:700}
label{display:block;font-size:13px;color:var(--mut);margin:10px 0 4px;font-weight:500}
input,select,textarea{width:100%;padding:9px 12px;border:1px solid var(--ln);border-radius:10px;background:var(--inp);color:var(--tx);font:inherit}
.btn{background:var(--pri);color:var(--prx);border:0;padding:9px 18px;border-radius:10px;font:inherit;font-weight:600;cursor:pointer;margin-top:12px}
.btn:hover{filter:brightness(1.08)}
.btn.s{padding:4px 12px;margin:0 4px 0 0;font-size:13px}
.btn.x{background:transparent;color:var(--bad);box-shadow:inset 0 0 0 1.5px var(--bad)}
.row{display:flex;gap:12px;flex-wrap:wrap;align-items:end}.row>div{flex:1;min-width:130px}
.wrap{overflow-x:auto}
form.i{display:inline}
.msg{background:var(--soft);color:var(--tx);border-left:4px solid var(--pri);padding:11px 16px;border-radius:10px;margin-bottom:14px;font-weight:500}
.msg{display:flex;align-items:center;gap:12px;transition:opacity .4s}.msg.hide{opacity:0}.msg .cl{margin-left:auto;background:none;border:0;color:var(--mut);font:inherit;font-size:20px;line-height:1;cursor:pointer;padding:0 4px}.msg .cl:hover{color:var(--tx)}

/* tables */
table{border-collapse:collapse;width:100%;font-size:14px;font-variant-numeric:tabular-nums}
th{color:var(--mut);font-weight:600;font-size:13px;background:var(--bg)}
th,td{padding:11px 16px;border-bottom:1px solid var(--ln);text-align:left;white-space:nowrap}
tr:last-child td{border-bottom:0}
tbody tr:hover td,table tr:not(:first-child):hover td{background:var(--soft)}
.name{display:inline-flex;align-items:center;gap:10px;font-weight:600}
.av{width:28px;height:28px;border-radius:50%;background:var(--soft);color:var(--pri);display:inline-grid;place-items:center;font-size:12px;font-weight:700}

/* status pills */
.p{display:inline-block;padding:2px 11px;border-radius:99px;font-size:12.5px;font-weight:600;background:color-mix(in srgb,currentColor 14%,transparent)}
.ok{color:var(--ok)}.warn{color:var(--warn)}.bad{color:var(--bad)}.mut{color:var(--mut)}

/* counters: one strip */
.stats{display:flex;flex-wrap:wrap;background:var(--card);border:1px solid var(--ln);border-radius:14px;margin-bottom:16px;overflow:hidden}
.stats div{flex:1;min-width:120px;padding:14px 20px;border:0;border-left:1px solid var(--ln);border-radius:0;background:none;color:var(--mut);font-size:13px}
.stats div:first-child{border-left:0}
.stats b{display:block;font-size:30px;line-height:1.15;color:var(--tx)}

/* Latest scan banner (Live Today) */
#last{background:var(--pri);color:var(--prx);border:0;border-radius:18px;padding:22px 26px}
#last h2{font-size:13px;font-weight:500;opacity:.85;margin:0 0 2px}
#last h2::before{content:"";display:inline-block;width:9px;height:9px;border-radius:50%;background:var(--prx);margin-right:8px;animation:pg 2s infinite}
#lastTxt{font-size:24px!important;line-height:1.25}
@keyframes pg{0%{box-shadow:0 0 0 0 color-mix(in srgb,var(--prx) 60%,transparent)}70%,100%{box-shadow:0 0 0 10px color-mix(in srgb,var(--prx) 0%,transparent)}}
@media(prefers-reduced-motion:reduce){#last h2::before{animation:none}}

@media(max-width:820px){
 body.app{display:block}
 .side{position:static;height:auto;flex-direction:row;flex-wrap:wrap;align-items:center;padding:12px}
 .brand{padding:0 8px 0 0}.side nav{flex-direction:row;flex-wrap:wrap}.who{margin:0;border:0;padding:0;flex-direction:row;gap:12px;align-items:center}.side>.tgl{margin:0 0 0 auto}
}
@media print{.side,header,.noprint{display:none}body.app{display:block}body{background:#fff;color:#000}.card{background:#fff;color:#000;border-color:#999}th{background:#eee;color:#000}.mut,.ok,.warn,.bad{color:#000}}
CSS;
echo '</style><script>try{var t=localStorage.getItem("theme");if(t==="light"||t==="dark")document.documentElement.setAttribute("data-theme",t)}catch(e){}</script></head><body class="'.($app?'app':'').'">';
$u=$_SESSION['u']??null;
if($app){
  $badge=0;
  if($u&&in_array($u['role'],ADMIN_ROLES,true)){try{$badge=(int)rows(q("SELECT COUNT(*) c FROM leave_requests WHERE status='Pending'"))[0]['c'];}catch(Throwable $x){}}
  echo '<aside class="side"><div class="brand">Attendance System</div><nav aria-label="Main">';
  foreach($tabs as $k=>$l)echo '<a href="'.(strpos($k,'.php')!==false?$k:$base.'?p='.$k).'"'.($k===$cur?' class="on"':'').'>'.e($l).($k==='leaves'&&$badge>0?' <span class="count">'.$badge.'</span>':'').'</a>';
  echo '</nav>';
  if($u)echo '<div class="who"><div class="ur"><b>'.e($u['name']).'</b><button type="button" class="tgl" id="tgl"></button></div><a href="index.php?out='.($u['role']==='staff'?'staff':'admin').'">Log out</a></div>';
  echo '</aside><main>';
}else{
  echo '<header><b>Attendance System</b><button type="button" class="tgl" id="tgl"></button>';
  if($u)echo '<span>'.e($u['name']).'</span><a href="index.php?out='.($u['role']==='staff'?'staff':'admin').'">Log out</a>';
  echo '</header><main>';
}
echo <<<'JS'
<script>
(function(){var b=document.getElementById('tgl');if(!b)return;
function cur(){return document.documentElement.getAttribute('data-theme')==='light'?'light':'dark'}
var MOON='<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>',SUN='<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>';
function lab(){var l=cur()==='light';b.innerHTML=l?MOON:SUN;var t=l?'Switch to dark mode':'Switch to light mode';b.title=t;b.setAttribute('aria-label',t)}
lab();
b.onclick=function(){var n=cur()==='light'?'dark':'light';document.documentElement.setAttribute('data-theme',n);try{localStorage.setItem('theme',n)}catch(e){}lab()};
})();
document.addEventListener('DOMContentLoaded',function(){
  document.querySelectorAll('.msg').forEach(function(m){
    function close(){m.classList.add('hide');setTimeout(function(){m.remove()},400)}
    var x=document.createElement('button');x.type='button';x.className='cl';x.setAttribute('aria-label','Close');x.textContent='\u00d7';x.onclick=close;m.appendChild(x);
    setTimeout(close,4000);
  });
});
</script>
JS;
}
function foot(){echo '</main></body></html>';}