<?php
// ===== SETTINGS =====
const DB_HOST='localhost', DB_USER='root', DB_PASS='', DB_NAME='attendance_db';
const TAP_KEY='12345';           // secret the NodeMCU must send
const WORK_START='09:00', WORK_END='17:00';
const OFFICE_CLOSE='18:00';                // no taps accepted from this time
const LATE_GRACE=0, EARLIEST='06:00', MIN_GAP=1;   // minutes / time
date_default_timezone_set('Asia/Kuala_Lumpur');
const ADMIN_TABS=['live'=>'Live Today','report'=>'Reports','leaves'=>'Leave Requests','manage_staff.php'=>'Manage Staff','manage_rfid.php'=>'Manage RFID'];
// ====================
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
session_start();
$db=new mysqli(DB_HOST,DB_USER,DB_PASS,DB_NAME); $db->set_charset('utf8mb4');
$refresh='';

function q($sql,$types='',...$p){global $db;$s=$db->prepare($sql);if($types)$s->bind_param($types,...$p);$s->execute();return $s;}
function rows($s){return $s->get_result()->fetch_all(MYSQLI_ASSOC);}
function e($v){return htmlspecialchars((string)$v,ENT_QUOTES);}
function mins($t){[$h,$m]=explode(':',$t);return $h*60+$m;}
function wd($a,$b){$n=0;for($d=strtotime($a);$d<=strtotime($b);$d+=86400)if(date('N',$d)<6)$n++;return $n;}
function need($role){if(empty($_SESSION['u'])||$_SESSION['u']['role']!==$role){header('Location: index.php');exit;}}
function csrf(){if(empty($_SESSION['t']))$_SESSION['t']=bin2hex(random_bytes(16));return '<input type="hidden" name="t" value="'.$_SESSION['t'].'">';}
function chk(){if(!hash_equals($_SESSION['t']??'',$_POST['t']??''))die('Bad request');}
function is_current($u,$d){return !empty($u['active'])&&(empty($u['start_date'])||$u['start_date']<=$d)&&(empty($u['end_date'])||$u['end_date']>=$d);}
function pill($s){$c=preg_match('/On Time|Approved/',$s)?'ok':(preg_match('/Late|Pending|leave|Early/',$s)?'warn':(preg_match('/Rejected|Not in/',$s)?'bad':'mut'));return '<span class="p '.$c.'">'.e($s).'</span>';}

function head($title,$base='',$tabs=[],$cur=''){global $refresh;
$app=!empty($tabs);
echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e($title).'</title>'.$refresh.'<link href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;500;600;700&display=swap" rel="stylesheet"><style>';
echo <<<'CSS'
:root{--bg:#f2f5f4;--card:#fff;--tx:#16232b;--mut:#5d6d75;--pri:#0e7c72;--prx:#fff;--ln:#dde5e3;--ok:#17703a;--warn:#9a4a06;--bad:#b0123c;--hd:#12222b;--soft:#e3f2ef}
@media(prefers-color-scheme:dark){:root{--bg:#0e181d;--card:#15242b;--tx:#e7eff1;--mut:#93a6ad;--pri:#3cc9b8;--prx:#06211e;--ln:#26373f;--ok:#6fdc97;--warn:#f6b866;--bad:#ff8fa8;--hd:#0a1317;--soft:#12353a}}
*{box-sizing:border-box}
body{margin:0;font:15px/1.5 "Instrument Sans",system-ui,-apple-system,"Segoe UI",sans-serif;background:var(--bg);color:var(--tx)}
a{color:inherit}
:focus-visible{outline:2px solid var(--pri);outline-offset:2px}
body.app{display:grid;grid-template-columns:230px 1fr;min-height:100vh}
main{width:100%;max-width:1100px;margin:0 auto;padding:26px clamp(14px,3vw,36px) 48px;min-width:0}

/* sidebar (pages with tabs) */
.side{background:var(--hd);color:#c9d7db;padding:22px 14px;display:flex;flex-direction:column;gap:6px;position:sticky;top:0;height:100vh}
.brand{color:#fff;font-weight:700;font-size:17px;padding:0 10px 18px}
.mark{width:26px;height:26px;border-radius:8px;background:var(--pri);position:relative;flex:none}
.mark::after{content:"";position:absolute;inset:7px;border:2px solid var(--prx);border-radius:50%;border-left-color:transparent}
.side nav{display:flex;flex-direction:column;gap:2px;margin:0}
.side nav a{display:flex;justify-content:space-between;align-items:center;padding:10px 12px;border-radius:10px;font-weight:500;color:#c9d7db;text-decoration:none;border:0}
.side nav a:hover{background:rgba(255,255,255,.08);color:#fff}
.side nav a.on{background:var(--pri);color:var(--prx);font-weight:600}
.count{background:#fde7ec;color:#b0123c;border-radius:99px;font-size:12px;font-weight:700;padding:0 8px}
.who{margin-top:auto;padding:12px;border-top:1px solid rgba(255,255,255,.12);font-size:13px;display:flex;flex-direction:column;gap:2px}
.who b{color:#fff;font-size:14px;margin-bottom:8px;text-align:center}
.who a{display:inline-block;text-align:center;color:#fff;border:1.5px solid currentColor;border-radius:10px;padding:6px 16px;font-weight:500;text-decoration:none}
.who a:hover{background:#fff;color:#12222b}

/* top bar (login page only) */
header{background:var(--hd);color:#fff;padding:14px 22px;display:flex;align-items:center;gap:14px;flex-wrap:wrap}
header b{font-size:17px;flex:1}

/* cards, forms, buttons */
.card{background:var(--card);border:1px solid var(--ln);border-radius:14px;padding:18px 20px;margin-bottom:16px}
h2{margin:0 0 14px;font-size:16px;font-weight:700}
label{display:block;font-size:13px;color:var(--mut);margin:10px 0 4px;font-weight:500}
input,select,textarea{width:100%;padding:9px 12px;border:1px solid var(--ln);border-radius:10px;background:var(--card);color:var(--tx);font:inherit}
.btn{background:var(--pri);color:var(--prx);border:0;padding:9px 18px;border-radius:10px;font:inherit;font-weight:600;cursor:pointer;margin-top:12px}
.btn:hover{filter:brightness(1.08)}
.btn.s{padding:4px 12px;margin:0 4px 0 0;font-size:13px}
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
@keyframes pg{0%{box-shadow:0 0 0 0 rgba(255,255,255,.7)}70%,100%{box-shadow:0 0 0 10px rgba(255,255,255,0)}}
@media(prefers-reduced-motion:reduce){#last h2::before{animation:none}}

@media(max-width:820px){
 body.app{display:block}
 .side{position:static;height:auto;flex-direction:row;flex-wrap:wrap;align-items:center;padding:12px}
 .brand{padding:0 8px 0 0}.side nav{flex-direction:row;flex-wrap:wrap}.who{margin:0 0 0 auto;border:0;padding:0;flex-direction:row;gap:12px;align-items:center}
}
@media print{.side,header,.noprint{display:none}body.app{display:block}body{background:#fff;color:#000}}
CSS;
echo '</style></head><body class="'.($app?'app':'').'">';
$u=$_SESSION['u']??null;
if($app){
  $badge=0;
  if($u&&$u['role']==='admin'){try{$badge=(int)rows(q("SELECT COUNT(*) c FROM leave_requests WHERE status='Pending'"))[0]['c'];}catch(Throwable $x){}}
  echo '<aside class="side"><div class="brand">Attendance System</div><nav aria-label="Main">';
  foreach($tabs as $k=>$l)echo '<a href="'.(strpos($k,'.php')!==false?$k:$base.'?p='.$k).'"'.($k===$cur?' class="on"':'').'>'.e($l).($k==='leaves'&&$badge>0?' <span class="count">'.$badge.'</span>':'').'</a>';
  echo '</nav>';
  if($u)echo '<div class="who"><b>'.e($u['name']).'</b><a href="index.php?out=1">Log out</a></div>';
  echo '</aside><main>';
}else{
  echo '<header><b>Attendance System</b>';
  if($u)echo '<span>'.e($u['name']).'</span><a href="index.php?out=1">Log out</a>';
  echo '</header><main>';
}
}
function foot(){echo '</main></body></html>';}