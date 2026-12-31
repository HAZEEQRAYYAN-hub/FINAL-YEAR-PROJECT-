// Live notifications for management: pop-up, sound, menu count and list update, without refreshing
(function(){
var box=document.createElement('div'),sig=null,busy=false;
box.style.cssText='position:fixed;right:18px;bottom:18px;z-index:999;display:flex;flex-direction:column;gap:10px;max-width:340px';
box.setAttribute('aria-live','polite');document.body.appendChild(box);
document.addEventListener('click',function(){   // browsers only ask for permission after a click
  if(window.Notification&&Notification.permission==='default')Notification.requestPermission();
},{once:true});

function beep(){try{var c=new AudioContext(),o=c.createOscillator(),g=c.createGain();
  o.connect(g);g.connect(c.destination);g.gain.value=.08;o.frequency.value=880;o.start();o.stop(c.currentTime+.2);
  o.onended=function(){c.close()};}catch(e){}}

function toast(text,page){
  var a=document.createElement('a');a.href='admin.php?p='+page;a.className='card';
  a.style.cssText='margin:0;text-decoration:none;border-left:4px solid var(--pri);box-shadow:0 8px 24px rgba(0,0,0,.35)';
  a.textContent=text;box.appendChild(a);
  setTimeout(function(){a.remove()},10000);
  if(window.Notification&&Notification.permission==='granted')try{new Notification('Attendance System',{body:text})}catch(e){}
}

function counts(d){
  var l=document.querySelector('.side a[href$="?p=leaves"]'),o=document.querySelector('.side a[href$="?p=ot"]');
  if(l){l.textContent='Leave Requests';if(d.leave.length){var s=document.createElement('span');s.className='count';s.textContent=d.leave.length;l.appendChild(s);}}
  if(o)o.textContent='Overtime'+(d.ot.length?' ('+d.ot.length+')':'');
}

// update the request tables on the open page; returns false to try again later (admin is typing a remark)
async function lists(){
  var p=new URLSearchParams(location.search).get('p');
  var titles=p==='leaves'?['Leave Requests','Leave History']:p==='ot'?['Overtime Requests','Overtime History']:null;
  if(!titles)return true;
  function cards(doc){return [].filter.call(doc.querySelectorAll('main .card'),function(c){var h=c.querySelector('h2');return h&&titles.indexOf(h.textContent.trim())>=0})}
  function typing(){return cards(document).some(function(c){return [].some.call(c.querySelectorAll('input[name=remark]'),function(i){return i.value!==''||i===document.activeElement})})}
  if(typing())return false;
  var html=await (await fetch(location.href,{cache:'no-store'})).text();
  if(typing())return false;
  var fresh=cards(new DOMParser().parseFromString(html,'text/html'));
  cards(document).forEach(function(c,i){if(fresh[i])c.innerHTML=fresh[i].innerHTML});
  return true;
}

async function check(){
  if(busy)return;busy=true;
  try{
    var res=await fetch('notify.php',{cache:'no-store'});
    if(res.ok){
      var d=await res.json(),key='seen'+d.user,seen=null;
      try{seen=JSON.parse(sessionStorage.getItem(key))}catch(e){}
      var now=[],added=0;
      [['leave','leaves'],['ot','ot']].forEach(function(t){d[t[0]].forEach(function(r){
        var id=t[0]+r.id;now.push(id);
        if(seen&&seen.indexOf(id)<0){toast(r.text,t[1]);added++;}
      })});
      if(added)beep();
      try{sessionStorage.setItem(key,JSON.stringify(now))}catch(e){}
      counts(d);
      var s=now.join();
      if(sig===null||sig===s||await lists())sig=s;
    }
  }catch(e){}
  busy=false;
}
check();setInterval(check,3000);
})();