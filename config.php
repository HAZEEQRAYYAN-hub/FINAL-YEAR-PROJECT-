<?php
// ===== SETTINGS =====
const DB_HOST='localhost', DB_USER='root', DB_PASS='', DB_NAME='attendance_db';
const DEFAULT_MGMT_PASSWORD='admin123';   // default for management accounts
const DEFAULT_PASSWORD='meca123';   // password given to every new staff account (staff cannot change it; the admin can reset it)
const TAP_KEY='12345';           // secret the NodeMCU must send
const WORK_START='09:00', WORK_END='17:00';
const OFFICE_CLOSE='18:00';                // no taps accepted from this time
const LATE_GRACE=0, EARLIEST='06:00', MIN_GAP=1;   // minutes / time
date_default_timezone_set('Asia/Kuala_Lumpur');
const ADMIN_TABS=['live'=>'Live Today','report'=>'Reports','leaves'=>'Leave Requests','ot'=>'Overtime','manage_staff.php'=>'Manage Staff','manage_rfid.php'=>'Manage RFID'];

// ===== ROLES =====
const ROLE_LABELS=['super_admin'=>'Super Admin','admin'=>'Admin','ceo'=>'CEO','manager'=>'Department Manager','hr'=>'HR Manager','staff'=>'Staff'];
const ROLE_OPTS=['super_admin'=>'Super Admin','admin'=>'Admin','ceo'=>'CEO','manager'=>'Department Manager','hr'=>'HR Manager','staff'=>'Staff'];   // choices in the Role drop-down
const ADMIN_ROLES=['super_admin','admin','ceo','manager','hr'];   // roles allowed into the admin pages
const HIGH_ROLES=['ceo','manager','hr'];                         // management: attendance is recorded for them too
const APPROVERS=['staff'=>['manager','hr'],'manager'=>['hr','ceo'],'hr'=>['ceo']];   // who approves leave, by the role of the person who applied (Admin / Super Admin can approve all)
const LEAVE_ROLES=['manager','hr'];                        // panel roles that apply for their own leave (My Leave tab)
const FULL_ROLES=['super_admin','admin'];                    // roles with full rights (add/delete users, change roles, Settings)
// ====================
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
// staff use their own session, so a staff login never replaces an admin login in the same browser
if(basename($_SERVER['SCRIPT_NAME']??'')==='staff.php')session_name('ATTSTAFF');
session_start();
$db=new mysqli(DB_HOST,DB_USER,DB_PASS,DB_NAME); $db->set_charset('utf8mb4');
$refresh='';

function q($sql,$types='',...$p){global $db;$s=$db->prepare($sql);if($types)$s->bind_param($types,...$p);$s->execute();return $s;}
function rows($s){return $s->get_result()->fetch_all(MYSQLI_ASSOC);}
function e($v){return htmlspecialchars((string)$v,ENT_QUOTES);}
function mins($t){[$h,$m]=explode(':',$t);return $h*60+$m;}
function wd($a,$b){$n=0;for($d=strtotime($a);$d<=strtotime($b);$d+=86400)if(date('N',$d)<6)$n++;return $n;}
function is_full(){return !empty($_SESSION['u'])&&in_array($_SESSION['u']['role'],FULL_ROLES,true);}
// need('admin') = any admin role, need('full') = Admin / Super Admin only, need('staff') = staff
function need($role){
  $r=$_SESSION['u']['role']??null;
  $ok=$r!==null&&($role==='admin'?in_array($r,ADMIN_ROLES,true):($role==='full'?in_array($r,FULL_ROLES,true):$r===$role));
  if(!$ok){header('Location: '.($r!==null&&in_array($r,ADMIN_ROLES,true)?'admin.php':'index.php'));exit;}   // logged-in admin roles without permission go back to the admin page, not the login page
}
function admin_tabs(){$t=[];foreach(ADMIN_TABS as $k=>$l){if($k==='leaves'&&in_array($_SESSION['u']['role']??'',LEAVE_ROLES,true))$t['myleave']='My Leave';if($k==='ot'){if(in_array($_SESSION['u']['role']??'',LEAVE_ROLES,true))$t['myot']='My Overtime';$n=ot_pending();if($n)$l.=" ($n)";}$t[$k]=$l;}return $t+(is_full()?['settings.php'=>'Settings']:[]);}
function csrf(){if(empty($_SESSION['t']))$_SESSION['t']=bin2hex(random_bytes(16));return '<input type="hidden" name="t" value="'.$_SESSION['t'].'">';}
function chk(){if(!hash_equals($_SESSION['t']??'',$_POST['t']??''))die('Bad request');}
function is_current($u,$d){return !empty($u['active'])&&(empty($u['start_date'])||$u['start_date']<=$d)&&(empty($u['end_date'])||$u['end_date']>=$d);}
function pill($s){$c=preg_match('/On Time|Approved/',$s)?'ok':(preg_match('/Late|Pending|leave|Early/',$s)?'warn':(preg_match('/Rejected|Not in/',$s)?'bad':'mut'));return '<span class="p '.$c.'">'.e($s).'</span>';}

// ===== LEAVE APPROVAL RULES =====
function req_roles($vr){   // roles of the applicants that this role may decide on
  if(in_array($vr,FULL_ROLES,true))return array_keys(APPROVERS);
  $o=[];foreach(APPROVERS as $r=>$ap)if(in_array($vr,$ap,true))$o[]=$r;return $o;}
function can_decide($vr,$applicantRole){return in_array($applicantRole,req_roles($vr),true);}
function approver_text($role){return implode(' / ',array_map(fn($r)=>ROLE_LABELS[$r]??$r,APPROVERS[$role]??[]));}
function pending_count(){   // pending requests that the logged-in person is allowed to decide
  $u=$_SESSION['u']??null;if(!$u)return 0;$R=req_roles($u['role']);if(!$R)return 0;
  $in="'".implode("','",$R)."'";   // roles come from the constants above, safe
  return (int)rows(q("SELECT COUNT(*) c FROM leave_requests l JOIN users x ON x.id=l.user_id WHERE l.status='Pending' AND x.role IN ($in) AND l.user_id<>?",'i',(int)$u['id']))[0]['c'];}

// ===== LEAVE DOCUMENTS (MC etc.): saved in a private folder, shown only through admin.php?doc= / staff.php?doc= =====
function doc_dir(){$d=__DIR__.'/leave_docs';if(!is_dir($d)){@mkdir($d,0755,true);@file_put_contents($d.'/.htaccess',"<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");}return $d;}
function doc_save($f,&$err){   // null = no file chosen, false = rejected (reason in $err), [stored name, original name] = saved
  if(empty($f)||($f['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE)return null;
  try{
    if($f['error']!==UPLOAD_ERR_OK){$err=in_array($f['error'],[UPLOAD_ERR_INI_SIZE,UPLOAD_ERR_FORM_SIZE],true)?'File is too big (max 5 MB)':'Upload failed (code '.$f['error'].'), please try again';return false;}
    if($f['size']>5*1024*1024){$err='File is too big (max 5 MB)';return false;}
    $ext=strtolower(pathinfo($f['name'],PATHINFO_EXTENSION));
    if(!in_array($ext,['pdf','jpg','jpeg','png'],true)){$err='Only PDF, JPG or PNG files are allowed';return false;}
    if(function_exists('finfo_open')&&($fi=finfo_open(FILEINFO_MIME_TYPE))){$mt=(string)finfo_file($fi,$f['tmp_name']);finfo_close($fi);
      if($mt!==''&&!in_array($mt,['application/pdf','image/jpeg','image/pjpeg','image/png','image/x-png'],true)){$err='The file type is not accepted ('.$mt.'). Use PDF, JPG or PNG';return false;}}
    $d=doc_dir();
    if(!is_dir($d)||!is_writable($d)){$err='Cannot save the file: the leave_docs folder is missing or not writable';return false;}
    $name=bin2hex(random_bytes(16)).'.'.$ext;
    if(!move_uploaded_file($f['tmp_name'],$d.'/'.$name)){$err='Could not save the file to the leave_docs folder';return false;}
    return [$name,substr(preg_replace('/[^A-Za-z0-9._ -]/','_',basename($f['name'])),0,150)];
  }catch(Throwable $x){$err='Upload error: '.$x->getMessage();return false;}
}
function doc_send($id,$uid=null){   // $uid set = staff may only open their own document
  @ini_set('display_errors','0');while(ob_get_level())ob_end_clean();   // nothing may be printed before the file
  $r=rows(q('SELECT user_id,doc_name,doc_orig FROM leave_requests WHERE id=?','i',$id))[0]??null;
  if(!$r||!$r['doc_name']||($uid!==null&&(int)$r['user_id']!==$uid)){http_response_code(404);die('Document not found');}
  $p=doc_dir().'/'.basename($r['doc_name']);if(!is_file($p)){http_response_code(404);die('The file is missing on the server (leave_docs folder)');}
  $ext=strtolower(pathinfo($p,PATHINFO_EXTENSION));
  $ct=['pdf'=>'application/pdf','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png'][$ext]??'application/octet-stream';
  session_write_close();
  header('Content-Type: '.$ct);header('X-Content-Type-Options: nosniff');
  header('Content-Disposition: '.(isset($_GET['dl'])?'attachment':'inline').'; filename="'.str_replace('"','',$r['doc_orig']?:$r['doc_name']).'"');
  header('Content-Length: '.filesize($p));readfile($p);exit;
}
function doc_link($l){   // "View" button: opens the document in a pop-up viewer
  return '<a class="dv" href="'.e(basename($_SERVER['SCRIPT_NAME'])).'?doc='.(int)$l['id'].'" data-name="'.e($l['doc_orig']??'Document').'" target="_blank" rel="noopener"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8S1 12 1 12z"/><circle cx="12" cy="12" r="3"/></svg>View</a>';}
function doc_purge($uid){try{foreach(rows(q('SELECT doc_name FROM leave_requests WHERE user_id=? AND doc_name IS NOT NULL','i',$uid)) as $r)@unlink(doc_dir().'/'.basename($r['doc_name']));}catch(mysqli_sql_exception $x){}}

function head($title,$base='',$tabs=[],$cur=''){global $refresh;
$app=!empty($tabs);
echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e($title).'</title>'.$refresh.'<link href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;500;600;700&display=swap" rel="stylesheet"><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.css"><script defer src="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.js"></script><style>';
echo <<<'CSS'
:root{--bg:#0b0d16;--card:#121521;--tx:#eceef6;--mut:#8f94ab;--pri:#9b51d8;--prx:#fff;--ln:#222639;--ok:#5fd39a;--warn:#f5a04b;--bad:#ff7d8d;--hd:#0e101b;--soft:#1d1830;--on:#1d1830;--inp:#0d101a;--stx:#a9aec4;--acc:#c78cf4;color-scheme:dark}
[data-theme="light"]{--bg:#f5f0fc;--card:#fcfaff;--tx:#2a1f3d;--mut:#7b6f94;--pri:#8e5bd4;--prx:#fff;--ln:#e4d9f3;--ok:#1f7a4a;--warn:#b0600a;--bad:#c0304a;--hd:#ede4f8;--soft:#e6daf6;--on:#dccdf1;--inp:#fff;--stx:#5f5478;--acc:#7a3fc0;color-scheme:light}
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
.who{margin-top:auto;padding:14px 4px 4px;border-top:1px solid var(--ln);font-size:13px;display:flex;flex-direction:column;gap:12px}
.wr{display:flex;align-items:center;justify-content:space-between;gap:10px}
.who b{color:var(--tx);font-size:14px}
.who a{display:block;text-align:center;color:var(--bad);border:1.5px solid currentColor;border-radius:10px;padding:8px 16px;font-weight:500;text-decoration:none}
.who a:hover{background:var(--bad);color:#fff}
.tgl{width:40px;height:40px;padding:0;display:inline-grid;place-items:center;flex:none;background:var(--soft);color:var(--acc);border:1px solid var(--ln);border-radius:12px;cursor:pointer}
.tgl svg{width:20px;height:20px}
.tgl:hover{filter:brightness(1.06);color:var(--tx)}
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
.btn.s{padding:4px 12px;margin:0 12px 0 0;font-size:13px}
.btn.x{background:transparent;color:var(--bad);box-shadow:inset 0 0 0 1.5px var(--bad)}
.row{display:flex;gap:12px;flex-wrap:wrap;align-items:end}.row>div{flex:1;min-width:130px}
.wrap{overflow-x:auto}
form.i{display:inline}
.msg{background:var(--soft);color:var(--tx);border-left:4px solid var(--pri);padding:11px 16px;border-radius:10px;margin-bottom:14px;font-weight:500}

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

/* date picker (shows dd/mm/yyyy) */
.dt{padding-right:40px;cursor:text;background:var(--inp) url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%238f94ab' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Crect x='3' y='4' width='18' height='18' rx='2'/%3E%3Cpath d='M16 2v4M8 2v4M3 10h18'/%3E%3C/svg%3E") no-repeat right 12px center/18px}
.flatpickr-calendar{background:var(--card);color:var(--tx);border:1px solid var(--ln);box-shadow:0 8px 24px rgba(0,0,0,.3)}
.flatpickr-months .flatpickr-month,.flatpickr-current-month .flatpickr-monthDropdown-months,.flatpickr-current-month input.cur-year,span.flatpickr-weekday{color:var(--tx);fill:var(--tx);background:transparent}
.flatpickr-monthDropdown-months option{background:var(--card);color:var(--tx)}
.flatpickr-months .flatpickr-prev-month svg,.flatpickr-months .flatpickr-next-month svg{fill:var(--tx)}
.flatpickr-day{color:var(--tx)}
.flatpickr-day.prevMonthDay,.flatpickr-day.nextMonthDay{color:var(--mut)}
.flatpickr-day:hover{background:var(--soft);border-color:var(--soft)}
.flatpickr-day.today{border-color:var(--pri)}
.flatpickr-day.selected,.flatpickr-day.selected:hover{background:var(--pri);border-color:var(--pri);color:#fff}
.flatpickr-calendar.arrowTop:before,.flatpickr-calendar.arrowTop:after{border-bottom-color:var(--card)}
/* document "View" button and pop-up viewer */
.dv{display:inline-flex;align-items:center;gap:6px;padding:4px 12px;border-radius:99px;font-size:13px;font-weight:600;text-decoration:none;color:var(--acc);background:var(--soft);box-shadow:inset 0 0 0 1px var(--ln);transition:background .15s,color .15s}
.dv:hover{background:var(--pri);color:#fff}
.dv svg{width:15px;height:15px;flex:none}
.dm{position:fixed;inset:0;z-index:1000;background:rgba(5,6,12,.72);display:flex;align-items:center;justify-content:center;padding:20px}
.dm-b{background:var(--card);border:1px solid var(--ln);border-radius:16px;width:min(920px,100%);height:min(88vh,100%);display:flex;flex-direction:column;overflow:hidden;box-shadow:0 20px 60px rgba(0,0,0,.45)}
.dm-h{display:flex;align-items:center;gap:8px;padding:12px 16px;border-bottom:1px solid var(--ln);flex-wrap:wrap}
.dm-h b{flex:1;min-width:120px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.dm-c{flex:1;min-height:0;display:flex}
.dm-c iframe{flex:1;width:100%;border:0;background:#fff}
.dm-im{align-items:center;justify-content:center;padding:14px;background:var(--inp);overflow:auto}
.dm-im img{max-width:100%;max-height:100%;object-fit:contain;cursor:zoom-in;border-radius:8px}
.dm-im.z{display:block}
.dm-im.z img{max-width:none;max-height:none;cursor:zoom-out}
@media(max-width:820px){
 body.app{display:block}
 .side{position:static;height:auto;flex-direction:row;flex-wrap:wrap;align-items:center;padding:12px}
 .brand{padding:0 8px 0 0}.side nav{flex-direction:row;flex-wrap:wrap}.who{margin:0 0 0 auto;border:0;padding:0;flex-direction:row;gap:12px;align-items:center}
}
@media print{.side,header,.noprint{display:none}body.app{display:block}body{background:#fff;color:#000}.card{background:#fff;color:#000;border-color:#999}th{background:#eee;color:#000}.mut,.ok,.warn,.bad{color:#000}}
CSS;
echo '</style><script>(function(){try{var th=localStorage.getItem("theme");if(th==="light"||th==="dark")document.documentElement.setAttribute("data-theme",th)}catch(e){}})();</script></head><body class="'.($app?'app':'').'">';
$u=$_SESSION['u']??null;
$out=($u&&$u['role']==='staff')?'index.php?out=staff':'index.php?out=1';   // staff have their own session
if($app){
  $badge=0;
  if($u&&in_array($u['role'],ADMIN_ROLES,true)){try{$badge=pending_count();}catch(Throwable $x){}}
  echo '<aside class="side"><div class="brand">Attendance System</div><nav aria-label="Main">';
  foreach($tabs as $k=>$l)echo '<a href="'.(strpos($k,'.php')!==false?$k:$base.'?p='.$k).'"'.($k===$cur?' class="on"':'').'>'.e($l).($k==='leaves'&&$badge>0?' <span class="count">'.$badge.'</span>':'').'</a>';
  echo '</nav>';
  if($u)echo '<div class="who"><div class="wr"><div style="min-width:0"><b>'.e($u['name']).'</b><span class="mut" style="display:block;font-weight:500;font-size:13px">'.e(ROLE_LABELS[$u['role']]??$u['role']).'</span></div><button type="button" class="tgl" id="tgl"></button></div><a href="'.$out.'">Log out</a></div>';
  echo '</aside><main>';
}else{
  echo '<header><b>Attendance System</b><button type="button" class="tgl" id="tgl"></button>';
  if($u)echo '<span>'.e($u['name']).' ('.e(ROLE_LABELS[$u['role']]??$u['role']).')</span><a href="'.$out.'">Log out</a>';
  echo '</header><main>';
}
echo <<<'JS'
<script>
(function(){var b=document.getElementById('tgl');if(!b)return;
function cur(){return document.documentElement.getAttribute('data-theme')==='light'?'light':'dark'}
function lab(){var l=cur()==='light';b.title=b.ariaLabel=l?'Switch to dark mode':'Switch to light mode';
b.innerHTML=l?'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>'
:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>'}
lab();
b.onclick=function(){var n=cur()==='light'?'dark':'light';document.documentElement.setAttribute('data-theme',n);try{localStorage.setItem('theme',n)}catch(e){}lab()};
})();
</script>
<script>
document.addEventListener('click',function(e){
  var a=e.target.closest&&e.target.closest('a.dv[data-name]');if(!a||e.ctrlKey||e.metaKey||e.shiftKey||e.button)return;
  e.preventDefault();
  var u=a.getAttribute('href'),d=u+(u.indexOf('?')<0?'?':'&')+'dl=1',m=document.createElement('div');
  m.className='dm';m.setAttribute('role','dialog');m.setAttribute('aria-modal','true');
  m.innerHTML='<div class="dm-b"><div class="dm-h"><b></b><a class="dv" target="_blank" rel="noopener">Open in new tab</a><a class="dv">Download</a><button type="button" class="dv" style="border:0;cursor:pointer;font:inherit;font-weight:600">Close</button></div><div class="dm-c"></div></div>';
  m.querySelector('b').textContent=a.getAttribute('data-name')||'Document';
  var l=m.querySelectorAll('.dm-h a');l[0].href=u;l[1].href=d;
  var c=m.querySelector('.dm-c'),ext=(a.getAttribute('data-name')||'').split('.').pop().toLowerCase();
  function frame(){c.className='dm-c';c.innerHTML='';var f=document.createElement('iframe');f.title='Document';f.src=u;c.appendChild(f);}
  if(['png','jpg','jpeg'].indexOf(ext)>=0){c.className='dm-c dm-im';var im=document.createElement('img');im.alt='';im.title='Click to zoom in or out';im.onclick=function(){c.classList.toggle('z')};im.onerror=frame;im.src=u;c.appendChild(im);}
  else frame();
  function k(ev){if(ev.key==='Escape')close()}
  function close(){m.remove();document.removeEventListener('keydown',k)}
  m.querySelector('button').onclick=close;
  m.addEventListener('click',function(ev){if(ev.target===m)close()});
  document.addEventListener('keydown',k);document.body.appendChild(m);
});
document.addEventListener('input',function(e){
  var t=e.target;if(!t.classList||!t.classList.contains('dt'))return;
  var d=t.value.replace(/\D/g,'').slice(0,8),o=d;
  if(d.length>4)o=d.slice(0,2)+'/'+d.slice(2,4)+'/'+d.slice(4);else if(d.length>2)o=d.slice(0,2)+'/'+d.slice(2);
  t.value=o;
});
document.addEventListener('DOMContentLoaded',function(){
  if(window.flatpickr)document.querySelectorAll('input[type=date]').forEach(function(i){i.setAttribute('placeholder','dd/mm/yyyy');flatpickr(i,{altInput:true,altInputClass:'dt',altFormat:'d/m/Y',dateFormat:'Y-m-d',allowInput:true,disableMobile:true});});
  document.querySelectorAll('.msg').forEach(function(m){
    setTimeout(function(){m.style.transition='opacity .4s';m.style.opacity='0';setTimeout(function(){m.remove()},420)},6000);
  });
});
</script>
JS;
}
function subtabs($base,$tabs,$cur){   // tab buttons at the top of a page
  echo '<div class="noprint" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px">';
  foreach($tabs as $k=>$l)echo '<a class="btn" style="margin:0;text-decoration:none'.($k===$cur?'':';background:var(--soft);color:var(--tx)').'" href="'.$base.$k.'">'.e($l).'</a>';
  echo '</div>';
}
function foot(){
  if(in_array($_SESSION['u']['role']??'',ADMIN_ROLES,true)&&basename($_SERVER['SCRIPT_NAME'])!=='staff.php')echo '<script src="notify.js"></script>';   // live notifications for management
  echo '</main></body></html>';}
require_once __DIR__.'/OT.php';