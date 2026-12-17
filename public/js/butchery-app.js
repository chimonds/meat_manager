const $=s=>document.querySelector(s);
const il=x=>x==='Tripe'?'Tripe (Matumbo)':x==='Live'?'Live animal':x;
const esc=s=>String(s??'').replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
const num=v=>Number(v)||0, f1=v=>num(v).toFixed(1), fm=v=>num(v).toLocaleString(undefined,{maximumFractionDigits:2});
const byNew=(a,b)=>a.date<b.date?1:a.date>b.date?-1:num(b.at)-num(a.at);
// Animal types (goat, sheep, cow, ...). Records from before there were animal types are goat.
const AN0='goat';
/** Items kept in cold rooms. Every animal slaughtered and not condemned adds its carcass, tripe, one head and one skin. */
const STOCKED=['Carcass','Tripe','Head','Skin'];
/** Skins are kept from this day: animals slaughtered before it add no skin to the cold room. */
const SKINS_FROM='2026-12-08';
const hasSkin=s=>(s.date||'')>=SKINS_FROM;
/** Items counted in pieces rather than weighed. */
function inPcs(item){return item==='Head'||item==='Skin'}
const anList=()=>st.ans.slice().sort((a,b)=>num(a.at)-num(b.at));
const anIds=()=>[...new Set([AN0,...anList().map(a=>a.id)])];
const anOf=id=>st.ans.find(a=>a.id===(id||AN0));
const anName=id=>{const a=anOf(id);return __(a?a.name:(id||AN0)===AN0?'Goat':'Unknown')};
const anOpts=()=>anList().map(a=>'<option value="'+a.id+'">'+esc(a.name)+'</option>').join('');
function anSel(el,keep){const k=keep!=null?keep:el.value;el.innerHTML=anOpts();if(st.ans.some(a=>a.id===k))el.value=k;else if(st.ans.length)el.value=anList()[0].id}
const lotAn=l=>(l&&l.animal)||AN0;
const slAn=s=>s.animal||lotAn(lotOf(s.lot));
const recAn=x=>(x&&x.animal)||AN0;
// Limits for an animal type: carcass at most pct% of live weight, tripe at most tmax kg (null = no limit), usual yield lo..hi %,
// live weight at least minLive kg to be slaughtered (null = no minimum).
function lim(id){const a=anOf(id)||{};return {pct:a.carcassPct!=null?num(a.carcassPct):60,tmax:a.tripeMax!=null&&a.tripeMax!==''?num(a.tripeMax):null,lo:a.yieldLo!=null?num(a.yieldLo):45,hi:a.yieldHi!=null?num(a.yieldHi):60,minLive:num(a.minLive)>0?num(a.minLive):null}}
const lc=t=>t.charAt(0).toLowerCase()+t.slice(1);
// Slaughter fees: kind → rate field on the animal type, provider field on the slaughter, label.
const FEEK=[['owner','feeOwner','owner','Slaughter owner'],['slaughter','feeSlaughter','slaughterer','Slaughter guy'],['vet','feeVet','vet','Vet']];
const feeLab=k=>__((FEEK.find(f=>f[0]===k)||[,,,k])[3]);
const pvOf=id=>st.pvs.find(p=>p.id===id);
const pvName=id=>id?((pvOf(id)||{}).name||__('Unknown')):__('Not chosen');
const feeRate=(an,k)=>{const a=anOf(an)||{},f=FEEK.find(x=>x[0]===k);return num(a[f[1]])};
// Provider choices for a fee kind; keep the current one even if it was switched off.
function pvSel(el,kind,keep){const k=keep!=null?keep:el.value,ps=st.pvs.filter(p=>p.role===kind&&(p.active||p.id===k)).sort((a,b)=>a.name.localeCompare(b.name));el.innerHTML='<option value="">'+esc(__('Choose'))+'</option>'+ps.map(p=>'<option value="'+p.id+'">'+esc(p.name)+'</option>').join('');if(ps.some(p=>p.id===k))el.value=k}
// The providers on the latest slaughter, offered first on the next one.
function lastPv(field){const s=st.sl.filter(x=>x[field]).sort((a,b)=>num(b.at)-num(a.at))[0];return s?s[field]:''}
// A product is an item of an animal type: "Goat carcass", "Cow tripe (Matumbo)".
const pil=x=>__(':animal :item',{animal:anName(recAn(x)),item:lc(__(il(x.item)))});
const PS=20;
const st={rsns:[],pvs:[],fees:[],fps:[],ans:[],lots:[],sl:[],db:null,me:'Staff',edit:false,got:0,gws:[],gts:[],ggs:[],gcs:[],sups:[],cust:[],sales:[],pays:[],prices:[],pls:[],settings:[],reps:[],adjs:[],sadj:[],trs:[],chi:[],chd:[],staff:[],roles:[],seen:[],admin:false,meId:null,user:null,crs:[],ecs:[],exs:[],ecRen:null,crRen:null,plRen:null,plEdit:null,repRen:null,repOpen:new Set(),cuEdit:null,pg:{},ren:null,open:new Set()};
const localDay=()=>today();
function today(){const d=new Date();return d.getFullYear()+'-'+String(d.getMonth()+1).padStart(2,'0')+'-'+String(d.getDate()).padStart(2,'0')}
$('#date').value=today();
$('#date').onchange=live;
$('#mfrom').onchange=$('#mto').onchange=live;
$('#rfrom').onchange=$('#rto').onchange=$('#rcond').onchange=live;
$('#rtag').oninput=$('#rsup').onchange=live;
$('#sfrom').onchange=$('#sto').onchange=live;
$('#ssearch').oninput=$('#ssup').onchange=$('#syld').onchange=live;
const SUB={sum:'Overview',recv:'Deliveries',slau:'Slaughtered animals',sales:'Sales list',paysec:'Payments list',custsec:'Customer list',prices:'Price lists',repsec:'Sales rep list',sups:'Supplier list',cold:'Cold rooms',exps:'Expense list',expcat:'Category list',pnl:'Matched to animal cost',anim:'Animal types',rsn:'Reasons for stock adjustments',fees:'Owed to providers',mpesa:'Customer insights',appset:'Name, description and logo',texts:'Words shown in the app',usr:'User list',rol:'Role list',chk:'Daily tasks',reg:'Daily carcass stock'};
function setCrumb(b){
  $('#crSec').textContent=b.title;
  const s=SUB[b.dataset.t]||'';
  $('#crSub').textContent=s;$('#crSub').hidden=!s;$('#crSep2').hidden=!s;
}
$('#crHome').onclick=()=>document.querySelector('nav button[data-t="sum"]').click();
const wide=()=>window.matchMedia('(min-width:760px)').matches;
function closeMenu(){$('#side').classList.remove('open');$('#scrim').hidden=true;$('#menuBtn').setAttribute('aria-expanded','false')}
const toggleMenu=()=>{
  const s=$('#side');
  if(wide()){
    const c=s.classList.toggle('collapsed');
    try{localStorage.setItem('sideCollapsed',c?'1':'0')}catch(e){}
    $('#menuBtn').setAttribute('aria-expanded',String(!c));
  }else{
    const o=s.classList.toggle('open');
    $('#scrim').hidden=!o;
    $('#menuBtn').setAttribute('aria-expanded',String(o));
  }
};
$('#menuBtn').onclick=$('#sideBtn').onclick=toggleMenu;
$('#scrim').onclick=closeMenu;
try{if(localStorage.getItem('sideCollapsed')==='1')$('#side').classList.add('collapsed')}catch(e){}
// The cold room balances box floats over every page; keep it open or collapsed as last left.
try{if(localStorage.getItem('crfClosed')==='1')$('#crfloat').open=false}catch(e){}
$('#crfloat').ontoggle=()=>{try{localStorage.setItem('crfClosed',$('#crfloat').open?'0':'1')}catch(e){}};
$('#menuBtn').setAttribute('aria-expanded',String(wide()&&!$('#side').classList.contains('collapsed')));
document.querySelectorAll('nav button').forEach(b=>b.onclick=()=>{
  document.querySelectorAll('nav button').forEach(x=>x.setAttribute('aria-selected',x===b));
  ['recv','slau','sales','paysec','mpesa','custsec','prices','repsec','sum','sups','cold','custprof','exps','expcat','pnl','usr','rol','chk','reg','anim','fees','appset','rsn','texts'].forEach(id=>$('#'+id).hidden=id!==b.dataset.t);
  if(b.dataset.t==='usr'||b.dataset.t==='rol')usrTab();
  setCrumb(b);
  if(b.dataset.t==='pnl')pnlTab();
  if(b.dataset.t==='appset')setTab();
  if(b.dataset.t==='mpesa')mpTab();
  if(b.dataset.t==='texts')txTab();
  if(!wide())closeMenu();
  window.scrollTo(0,0);
});
const say=(t,w)=>{if(w&&st.denyAt>Date.now()-2000)t=st.denyMsg;if(st.noAccess){t='Your account has no access to any page. Ask an administrator for a role.';w=1}const e=$('#status');e.textContent=t;e.className='msg'+(w?' warn':'');const d=$('#dstat');d.textContent=$('#rdlg').open?t:'';d.className='msg'+(w?' warn':'');const s2=$('#sstat');s2.textContent=$('#sdlg').open?t:'';s2.className='msg'+(w?' warn':'');[['lstat','ldlg'],['pstat','pdlg'],['cstat','cdlg'],['npstat','npdlg'],['repstat','rpdlg'],['custat','cudlg'],['spstat','spdlg'],['crstat','crdlg'],['erstat','erdlg'],['exstat','exdlg'],['adjstat','adjdlg'],['sastat','sadlg'],['ckstat','ckdlg'],['anstat','andlg'],['pvstat','pvdlg'],['fpstat','fpdlg'],['txstat','txdlg'],['rlstat','rldlg'],['usstat','usdlg'],['trstat','trdlg'],['ecstat','ecdlg']].forEach(x=>{const n=$('#'+x[0]);n.textContent=$('#'+x[1]).open?t:'';n.className='msg'+(w?' warn':'')})};
/** Animals of a delivery sold alive (sales of item Live): position → sale. */
function soldLive(lotId){const m=new Map();st.sales.forEach(x=>{if(x.item==='Live'&&x.lot===lotId)(x.idxs||[]).forEach(i=>m.set(Number(i),x))});return m}
/** Positions of a delivery's animals that were slaughtered or sold alive. */
function gone(l){const u=new Set(st.sl.filter(s=>s.lot===l.id).map(s=>s.idx));soldLive(l.id).forEach((x,i)=>u.add(i));return u}
function left(l){return num(l.count)-gone(l).size}
/** Animals of a delivery not yet slaughtered: ok can be slaughtered, under weigh less than their type's minimum live weight. */
function waitOf(l){
  const n=Math.max(0,left(l)),min=lim(lotAn(l)).minLive;
  if(min==null)return {ok:n,under:0};
  const used=gone(l);
  const under=Math.min(n,(l.weights||[]).filter((w,i)=>!used.has(i)&&num(w)<min).length);
  return {ok:n-under,under};
}
function lotOf(id){return st.lots.find(l=>l.id===id)}
function yieldOf(s){const l=lotOf(s.lot);const lv=num(s.liveKg)||(l&&num(l.count)?num(l.liveKg)/num(l.count):0);return lv?num(s.carcassKg)/lv*100:0}
const lotUsed=id=>st.sl.some(s=>s.lot===id)||st.sales.some(x=>x.item==='Live'&&x.lot===id);
// Why a record cannot be removed yet, or '' when it can.
function delBlock(path){
  const [c,id]=path.split('/');
  if(c==='lots'&&lotUsed(id))return 'This delivery cannot be removed because some of its animals were already slaughtered or sold alive. Remove those slaughter records or sales first.';
  if(c==='sales'&&st.adjs.some(a=>a.sale===id))return 'This sale has credit or debit adjustments. Remove those adjustments first.';
  if(c==='slaughters'&&st.fees.some(f=>f.slaughter===id&&f.payment))return 'Fees for this animal have already been paid, so it cannot be removed. Undo the payment first.';
  if(c==='providers'&&st.fees.some(f=>f.provider===id))return 'This provider has slaughter fees, so it cannot be removed. Switch it off instead.';
  if(c==='slaughters'){
    const s=st.sl.find(x=>x.id===id);
    if(s&&!s.condemned&&s.cr){
      const need=[['Carcass',num(s.carcassKg)],['Tripe',num(s.tripeKg)],['Head',1],['Skin',hasSkin(s)?1:0]];
      if(need.some(([it,q])=>q>0&&stockOf(slAn(s),it,s.cr)-q<-1e-9))return 'Some of this animal’s meat has already been sold or moved from its cold room, so the record cannot be removed. Correct it with Edit instead.';
    }
  }
  if(c==='animals'&&(id===AN0||st.lots.some(l=>lotAn(l)===id)||st.sales.some(x=>recAn(x)===id)||st.sadj.some(x=>recAn(x)===id)||st.trs.some(x=>recAn(x)===id)))return 'This animal type has deliveries, stock or sales, so it cannot be removed.';
  if(c==='coldrooms'){
    const r=crOf(id);
    if(st.sl.some(s=>!s.condemned&&s.cr===id)||st.reps.some(x=>x.cr===id)||st.sales.some(x=>x.cr===id)||st.sadj.some(x=>x.cr===id)||st.trs.some(x=>x.from===id||x.to===id)||(r&&(num(r.obC)||num(r.obT)||num(r.obH)||num(r.obS))))return 'This cold room has stock records (slaughtered animals, sales, adjustments, transfers, opening stock) or sales reps, so it cannot be removed.';
  }
  return '';
}
function del(path){return e=>{const b=e.target;const why=delBlock(path);if(why)return say(why,1);if(!b.dataset.a){b.dataset.a=1;b.textContent='Tap again';setTimeout(()=>{delete b.dataset.a;b.textContent='Remove'},3000);return}
  const s=path.startsWith('slaughters/')?st.sl.find(x=>x.id===path.slice(11)):null;
  st.db.doc(path).delete().then(()=>{if(s&&st.raw)st.raw.doc(claimPath(s.lot,s.idx)).delete().catch(()=>{})}).catch(()=>say('Could not remove. Try again.',1))}}
function rm(path){const b=document.createElement('button');b.className='x';b.textContent='Remove';b.onclick=del(path);return b}
function pageOf(key,total){
  const max=Math.max(1,Math.ceil(total/PS));
  let p=st.pg[key]||1;
  if(p>max)p=max;
  st.pg[key]=p;
  return p;
}
function pager(el,key,total,redraw){
  if(total<=PS)return;
  const p=pageOf(key,total),max=Math.ceil(total/PS),d=document.createElement('div');
  d.style.cssText='display:flex;gap:14px;align-items:center;justify-content:center;padding:14px 0';
  const info=document.createElement('span');
  info.className='msg';info.style.cssText='padding:0;text-align:center;min-width:150px';
  info.textContent=__('Page :page of :pages (:rows rows)',{page:p,pages:max,rows:total});
  const prev=mkb('Previous',()=>{st.pg[key]=p-1;redraw()}),next=mkb('Next',()=>{st.pg[key]=p+1;redraw()});
  prev.disabled=p<=1;next.disabled=p>=max;
  d.append(prev,info,next);
  el.append(d);
}
function fill(el,head,rows,path,det,act,cls){
  el.innerHTML='';
  if(!rows.length){el.innerHTML='<div class="msg">Nothing found for this selection.</div>';return}
  const t=document.createElement('table');
  t.innerHTML='<tr>'+head.map(h=>'<th>'+h+'</th>').join('')+(act?'<th></th>':'')+(st.edit?'<th></th>':'')+'</tr>';
  const pg=pageOf(el.id,rows.length);
  rows.map((r,i)=>i).slice((pg-1)*PS,pg*PS).forEach(i=>{const r=rows[i],tr=document.createElement('tr');tr.innerHTML=r.map(c=>'<td>'+c+'</td>').join('');
    if(cls&&cls(i))tr.className='bad';
    const key=path&&path[i],isOpen=det&&(st.q||st.open.has(key));
    if(det){tr.style.cursor='pointer';const f=tr.firstElementChild;f.innerHTML=(isOpen?'▾ ':'▸ ')+f.innerHTML;tr.setAttribute('aria-expanded',!!isOpen);tr.tabIndex=0;
      const tg=()=>{st.open.has(key)?st.open.delete(key):st.open.add(key);live()};
      tr.onclick=e=>{if(e.target.tagName!=='BUTTON')tg()};tr.onkeydown=e=>{if(e.key==='Enter')tg()}}
    if(act){const td=document.createElement('td'),b=act(i);if(b)td.append(b);tr.append(td)}
    if(st.edit&&path){const td=document.createElement('td');td.append(rm(path[i]));tr.append(td)}t.append(tr);
    if(isOpen){const d=document.createElement('tr'),c=document.createElement('td');c.colSpan=99;c.innerHTML=det[i];d.append(c);t.append(d)}});
  el.append(t);
  pager(el,el.id,rows.length,live);
}
function cnd(l,i){return (l.conds||[])[i]||'fit'}
function cn(c){return __({fit:'Fit to slaughter',recovering:'Recovering',sick:'Sick'}[c]||'Fit to slaughter')}
function ready(l){const used=gone(l);return (l.weights||[]).map((w,i)=>i).filter(i=>!used.has(i)&&cnd(l,i)==='fit')}
function condCell(l,i){
  const c=cnd(l,i);
  if(!st.edit)return c==='fit'?'Ready':cn(c);
  return '<select data-lot="'+l.id+'" data-i="'+i+'" style="margin:0;padding:4px;width:auto">'+['fit','recovering','sick'].map(v=>'<option value="'+v+'"'+(v===c?' selected':'')+'>'+cn(v)+'</option>').join('')+'</select>';
}
function gtxt(l,i){return __({M:'Male',F:'Female'}[(l.genders||[])[i]]||'–')}
function gname(l,i){const g=(l.genders||[])[i];return g==='F'?__('Female')+' · ':g==='M'?__('Male')+' · ':''}
function goatRows(l){
  const w=l.weights||[],tg=l.tags||[];
  if(!w.length)return '<div class="msg">No individual animal records for this delivery.</div>';
  const rc=$('#rcond').value;
  const rows=w.map((x,i)=>{
    if(rc&&cnd(l,i)!==rc)return '';
    if(st.q&&!String(tg[i]||l.code+'-'+(i+1)).toLowerCase().includes(st.q))return '';
    const s=st.sl.find(z=>z.lot===l.id&&z.idx===i),sold=s?null:soldLive(l.id).get(i);
    return '<tr><td>'+esc(tg[i]||l.code+'-'+(i+1))+'</td><td>'+gtxt(l,i)+'</td><td>'+f1(x)+' kg</td><td>'+(s?(s.condemned?'Condemned':__('Slaughtered :date',{date:esc(s.date)})):sold?esc(__('Sold live :date',{date:sold.date})):condCell(l,i))+'</td><td>'+(s&&!s.condemned?f1(s.carcassKg)+' kg · '+f1(yieldOf(s))+'%':'–')+'</td></tr>';
  }).join('');
  return '<table><tr><th>Tag</th><th>Gender</th><th>Live</th><th>Status</th><th>Carcass · Yield</th></tr>'+rows+'</table>';
}
function supFilters(){
  const names=[...new Set([...st.sups.map(x=>x.name),...st.lots.map(l=>l.supplier)].filter(Boolean))].sort((a,b)=>a.localeCompare(b));
  ['rsup','ssup'].forEach(id=>{
    const s=$('#'+id),keep=s.value;
    s.innerHTML='<option value="">All suppliers</option>'+names.map(n=>'<option value="'+esc(n)+'">'+esc(n)+'</option>').join('');
    if(names.includes(keep))s.value=keep;
  });
}
const oddY=s=>{if(s.condemned)return false;const y=Math.round(yieldOf(s)*10)/10,L=lim(slAn(s));return y>0&&(y<L.lo||y>L.hi)};
function anFilters(){['rani','sani','rgan'].forEach(id=>{const e=$('#'+id);if(!e)return;const k=e.value;e.innerHTML='<option value="">All animal types</option>'+anOpts();if(st.ans.some(a=>a.id===k))e.value=k})}
/** Summary tiles: carcass written off as waste after slaughter (every stock adjustment that takes carcass out), per animal slaughtered, one tile per animal type. */
function wasteTiles(ok,inM){
  const isWaste=a=>a.item==='Carcass'&&num(a.qty)<0&&inM(a.date);
  const ans=[...new Set([...ok.map(slAn),...st.sadj.filter(isWaste).map(a=>a.animal)])];
  if(!ans.length)return [['–','Carcass waste per animal']];
  return ans.map(an=>{
    const done=ok.filter(s=>slAn(s)===an),kg=st.sadj.filter(a=>isWaste(a)&&a.animal===an).reduce((t,a)=>t-num(a.qty),0),carcass=done.reduce((t,s)=>t+num(s.carcassKg),0);
    return [done.length?(kg/done.length).toFixed(2)+' kg':'–',__(':animal: carcass waste per animal (:pct% of carcass)',{animal:anName(an),pct:carcass?f1(100*kg/carcass):'–'})];
  });
}
/**
 * Summary tiles: days of stock left before restocking, one tile per animal type.
 * Stock is the carcass in all cold rooms plus the animals still waiting that meet the type's minimum live weight, each counted at the type's average carcass weight.
 * Use is the carcass sold or written off per day over the date filter, or the 14 days up to the working date.
 * Tiles under the warning set on the Settings page (3 days unless changed) are shown in red.
 */
/** Days of stock left below which a restock tile is shown in red: set on the Settings page, 3 until then, 0 for no warning. */
const restockWarnDays=()=>{const s=st.settings.find(x=>x.id==='restockwarn');return s&&s.days!=null&&s.days!==''?num(s.days):3};
function restockTiles(){
  const d=$('#date').value||today();
  let f=$('#mfrom').value,t=$('#mto').value;
  if(!f||!t||f>t){t=d;f=new Date(Date.parse(d)-13*864e5).toISOString().slice(0,10)}
  const days=Math.round((Date.parse(t)-Date.parse(f))/864e5)+1,inR=x=>x>=f&&x<=t;
  const rows=anIds().map(an=>{
    const kg=Math.max(0,st.crs.reduce((a,c)=>a+(stockOf(an,'Carcass',c.id)||0),0));
    const ok=st.sl.filter(s=>!s.condemned&&slAn(s)===an&&num(s.carcassKg)>0),avg=ok.length?ok.reduce((a,s)=>a+num(s.carcassKg),0)/ok.length:0;
    const wait=st.lots.filter(l=>lotAn(l)===an).reduce((a,l)=>a+waitOf(l).ok,0);
    const used=st.sales.filter(s=>s.item==='Carcass'&&recAn(s)===an&&inR(s.date)).reduce((a,s)=>a+num(s.qty),0)
      +st.sadj.filter(a=>a.item==='Carcass'&&recAn(a)===an&&num(a.qty)<0&&inR(a.date)).reduce((a,x)=>a-num(x.qty),0);
    return {an,kg,wait,total:kg+wait*avg,rate:used/days};
  }).filter(r=>r.kg>1e-9||r.wait||r.rate);
  if(!rows.length)return [['–','Days of stock left']];
  return rows.map(r=>{
    if(!(r.rate>0))return ['–',__(':animal: days of stock left (no carcass sold :from to :to)',{animal:anName(r.an),from:f,to:t})];
    const n=r.total/r.rate,by=new Date(Date.parse(d)+Math.floor(n)*864e5).toISOString().slice(0,10);
    return [Math.floor(n)+' '+__(Math.floor(n)===1?'day':'days'),__(':animal: days of stock left, restock by :date (:kg kg carcass in cold rooms + :n waiting; :rate kg used a day, :from to :to)',{animal:anName(r.an),date:by,kg:f1(r.kg),n:r.wait,rate:f1(r.rate),from:f,to:t}),null,n<restockWarnDays()?'var(--rd)':''];
  });
}
function live(){
  supFilters();anFilters();
  const d=$('#date').value;
  const xf=$('#mfrom').value,xt=$('#mto').value,inM=x=>(!xf||x>=xf)&&(!xt||x<=xt);
  const ls=st.lots.filter(l=>inM(l.date)), ss=st.sl.filter(s=>inM(s.date));
  const rf=$('#rfrom').value,rt=$('#rto').value,rc=$('#rcond').value,rq=$('#rtag').value.trim().toLowerCase(),rs=$('#rsup').value;st.q=rq;
  const sf=$('#sfrom').value,stt=$('#sto').value;
  const sq=$('#ssearch').value.trim().toLowerCase(),sv=$('#ssup').value,sani=$('#sani').value,rani=$('#rani').value;
  const sr=st.sl.filter(s=>(!sani||slAn(s)===sani)&&(!sv||(lotOf(s.lot)||{}).supplier===sv)&&(sq?String(s.tag).toLowerCase().includes(sq):((!sf||s.date>=sf)&&(!stt||s.date<=stt)))&&(!$('#syld').value||($('#syld').value==='bad'?oddY(s):!s.condemned&&!oddY(s)))).sort((a,b)=>num(b.at)-num(a.at));
  const lr=st.lots.filter(l=>(!rani||lotAn(l)===rani)&&(rq||((!rf||l.date>=rf)&&(!rt||l.date<=rt)))&&(!rc||(l.weights||[]).some((w,i)=>cnd(l,i)===rc))&&(!rs||l.supplier===rs)&&(!rq||(l.tags||[]).some(t=>String(t).toLowerCase().includes(rq)))).sort(byNew);st.lr=lr;
  fill($('#listR'),['Code','Animal','Date','Supplier','Animals','Live kg','Paid','Per animal','By'],
    lr.map(l=>[esc(l.code),esc(anName(lotAn(l))),esc(l.date),esc(l.supplier),l.count,f1(l.liveKg),esc(l.cost),num(l.count)?fm(num(l.cost)/num(l.count)):'–',esc(l.by)]),lr.map(l=>'lots/'+l.id),lr.map(goatRows),st.edit?i=>{const b=document.createElement('button');b.className='x';b.textContent=__('Edit');b.onclick=()=>openLotEdit(lr[i]);return b}:null);
  fill($('#listS'),['Tag','Animal','Date','Delivery','Supplier','Carcass kg','Tripe (Matumbo) kg','Yield','Status','By'],
    sr.map(s=>[esc(s.tag),esc(anName(slAn(s))),esc(s.date),esc(lotOf(s.lot)?.code||'?'),esc(lotOf(s.lot)?.supplier||'–'),f1(s.carcassKg),s.tripeKg?f1(s.tripeKg):'–',s.condemned?'–':f1(yieldOf(s))+'%',s.condemned?'Condemned':'OK',esc(s.by)]),sr.map(s=>'slaughters/'+s.id),null,st.edit?i=>{const b=document.createElement('button');b.className='x';b.textContent='Edit';b.onclick=()=>openSlEdit(sr[i]);return b}:null,i=>oddY(sr[i]));
  const sel=$('#lotsel'),keep=sel.value;
  const open=st.lots.filter(l=>ready(l).length>0).sort(byNew);
  sel.innerHTML=open.length?open.map(l=>`<option value="${l.id}">${esc(l.code)} · ${esc(anName(lotAn(l)))} · ${esc(l.supplier)} · ${__(':n ready',{n:ready(l).length})}</option>`).join(''):'<option value="">No animals cleared for slaughter</option>';
  if(open.some(l=>l.id===keep))sel.value=keep;goats();supplierList();supTab();coldTab();profTab();chartsTab();expTab();pnlTab();salesTab();plTab();repTab();custTab();payTab();chkTab();regTab();anTab();feeTab();rsnTab();if(!$('#mpesa').hidden)mpDraw();
  const ok=ss.filter(s=>!s.condemned),ck=ok.reduce((a,s)=>a+num(s.carcassKg),0),tr=ok.reduce((a,s)=>a+num(s.tripeKg),0);
  const ys=ok.map(yieldOf).filter(Boolean),ay=ys.length?ys.reduce((a,b)=>a+b,0)/ys.length:0;
  const rec=ls.reduce((a,l)=>a+num(l.count),0),paid=ls.reduce((a,l)=>a+num(l.cost),0);
  const waits=st.lots.map(waitOf),waiting=waits.reduce((a,w)=>a+w.ok,0),under=waits.reduce((a,w)=>a+w.under,0);
  const sok=sr.filter(s=>!s.condemned);
  $('#slstats').innerHTML=[[sr.length,'Heads slaughtered'],[sr.filter(s=>s.condemned).length,'Condemned'],[f1(sok.reduce((a,s)=>a+num(s.carcassKg),0))+' kg','Carcass total'],[f1(sok.reduce((a,s)=>a+num(s.tripeKg),0))+' kg','Tripe (Matumbo) total']].map(x=>`<div><b>${x[0]}</b><span>${x[1]}</span></div>`).join('');
  crFloat();targetTiles();
  $('#stats').innerHTML=[[rec,__('Animals received')+recBy(ls)],[ss.length,'Heads slaughtered'],[ss.length-ok.length,'Condemned'],[st.sales.filter(x=>x.item==='Live'&&inM(x.date)).reduce((a,x)=>a+(x.idxs||[]).length,0),'Animals sold live'],[f1(ck)+' kg','Carcass weight'],[f1(tr)+' kg','Tripe (Matumbo) weight'],[ys.length?f1(ay)+'%':'–','Average yield'],...wasteTiles(ok,inM),...restockTiles(),[waiting,under?__('Animals still waiting (:n under the minimum live weight not counted)',{n:under}):'Animals still waiting']].map((x,i)=>`<div${x[2]?' class="hl"':` class="ct" style="--c:${x[3]||TILEC[i%TILEC.length]}"`}><b>${x[0]}</b><span>${x[1]}</span></div>`).join('')+`<div class="ct" style="--c:#c0587a"><b>${fm(paid)}</b><span>Paid for animals received</span></div><div class="ct" style="--c:#3a7ca5"><b>${rec?fm(paid/rec):'–'}</b><span>Average price per animal</span></div>`;
}
const profitTarget=()=>num((st.settings.find(x=>x.id==='profittarget')||{}).amount);
// Summary tiles: net profit on the working date, and the average per day over the date filter
// (or the working date's month so far), against the daily target set on the Settings page.
function targetTiles(){
  const el=$('#tgstats'),tg=profitTarget();
  el.hidden=!(tg>0)||perm('pnl')==='none';
  if(el.hidden){el.innerHTML='';return}
  const d=$('#date').value||today(),day=pnlCalc(d,d).net;
  let f=$('#mfrom').value,t=$('#mto').value;
  if(!f||!t||f>t){f=d.slice(0,8)+'01';t=d}
  const days=Math.round((Date.parse(t)-Date.parse(f))/864e5)+1,avg=pnlCalc(f,t).net/days;
  const tile=(val,label,ratio)=>`<div class="${ratio>=1?'hl':'ct'}" style="--c:${ratio>=0.5?'#d49a10':'#d6447f'}"><b>${val}</b><span>${label}</span><i class="tgbar"><i style="width:${Math.max(0,Math.min(100,ratio*100))}%"></i></i></div>`;
  el.innerHTML=tile(fm(day),__('Net profit on :date (:pct% of the :target target)',{date:d,target:fm(tg),pct:Math.round(day/tg*100)}),day/tg)
    +(day>=tg?tile('+'+fm(day-tg),__('Target met: above the target on :date',{date:d}),1):tile(fm(tg-day),__('Still needed on :date to reach the target',{date:d}),day/tg))
    +tile(fm(avg),__('Average net profit per day, :from to :to (:pct% of the target)',{from:f,to:t,pct:Math.round(avg/tg*100)}),avg/tg);
}
// " (12 goat, 2 cow)" when deliveries of more than one animal type are counted.
function recBy(ls){const m={};ls.forEach(l=>{const a=lotAn(l);m[a]=(m[a]||0)+num(l.count)});const k=Object.keys(m);return k.length>1?' ('+k.map(a=>__(':n :animal',{n:m[a],animal:lc(anName(a))})).join(', ')+')':''}
async function save(col,data,btn){
  if(!st.db)return say('Saving is not available. Check your connection and sign in again.',1);
  if(data.date&&data.date>today()){say('The date cannot be in the future. Check the working date at the top of the page.',1);return false}
  btn.disabled=true;
  let ok=false;
  try{await st.db.collection(col).add({...data,by:st.me,at:Date.now()});say('Saved.');ok=true}
  catch(e){say('Could not save. Check your connection and try again.',1)}
  btn.disabled=false;
  return ok;
}
function goats(){
  const l=lotOf($('#lotsel').value),g=$('#goatsel'),keep=g.value;
  if(!l){g.innerHTML='<option value="">–</option>';return}
  const used=gone(l);
  g.innerHTML=(l.weights||[]).map((w,i)=>used.has(i)||cnd(l,i)!=='fit'?'':`<option value="${i}">${esc((l.tags||[])[i]||l.code+'-'+(i+1))} · ${gname(l,i)}${__(':kg kg live',{kg:f1(w)})}</option>`).join('')||'<option value="">No animals cleared</option>';
  if([...g.options].some(o=>o.value===keep))g.value=keep;
  fillLive();slimTxt();
}
// The slaughter limits of the chosen delivery's animal type.
function slFeeTxt(){const l=lotOf($('#lotsel').value),a=lotAn(l),e=$('#slfee');if(!e)return;const parts=FEEK.filter(f=>feeRate(a,f[0])>0).map(f=>feeLab(f[0])+' '+fm(feeRate(a,f[0])));e.textContent=l?(parts.length?__('Fees charged for this :animal: :fees',{animal:lc(anName(a)),fees:parts.join(' · ')}):__('No slaughter fees are set for :animal.',{animal:lc(anName(a))})):''}
function slimTxt(){slFeeTxt();const l=lotOf($('#lotsel').value),a=lotAn(l),L=lim(a),e=$('#slim');if(!e)return;e.textContent=__('* Required. Carcass and tripe (Matumbo) weights are not needed for condemned animals.')+' '+(l?__(':animal: carcass weight can be up to :pct% of the live weight.',{animal:anName(a),pct:L.pct}):__('Carcass weight can be up to :pct% of the live weight.',{pct:L.pct}))+(L.tmax!=null?' '+__('Tripe (Matumbo) weight must be between 0 and :kg kg.',{kg:L.tmax}):'')+(l&&L.minLive!=null?' '+__(':animal must weigh at least :min kg live to be slaughtered.',{animal:anName(a),min:fm(L.minLive)}):'')}
function avgp(){
  const c=num($('#cost').value),n=st.gws.length;
  $('#avgp').textContent=n&&c?__('Average price per animal: :price (:n animals)',{price:fm(c/n),n}):'';
}
$('#cost').oninput=avgp;
function chips(){
  avgp();
  const g=$('#gl');
  if(!st.gws.length){g.className='msg';g.textContent='No animals added yet.';return}
  g.className='';
  g.innerHTML='<div class="msg">'+esc(__(':n animals · :kg kg total',{n:st.gws.length,kg:f1(st.gws.reduce((a,b)=>a+b,0))}))+'</div><div class="wrap"><table><tr>'+st.gws.map((w,i)=>'<td>'+esc(st.gts[i])+' · '+__(st.ggs[i]==='F'?'Female':'Male')+' · '+f1(w)+' kg'+(st.gcs[i]==='fit'?'':' · '+cn(st.gcs[i]))+'</td>').join('')+'</tr></table></div>';
  const b=document.createElement('button');b.className='x';b.textContent='Remove last';b.onclick=()=>{st.gws.pop();st.gts.pop();st.ggs.pop();st.gcs.pop();chips()};g.append(b);
}
function tagUsed(t){return st.lots.some(l=>(l.tags||[]).some(x=>String(x).toLowerCase()===t.toLowerCase()))}
function addG(){
  const w=num($('#gw').value),t=$('#gt').value.trim();
  if(!t)return say('Enter the animal’s tag.',1);
  if(st.gts.some(x=>x.toLowerCase()===t.toLowerCase()))return say('That tag is already in this delivery.',1);
  if(tagUsed(t))return say('That tag is already used by another animal. Tags must be unique.',1);
  if(w<=0)return say('Enter the animal’s live weight in kg.',1);
  st.gws.push(w);st.gts.push(t);st.ggs.push($('#gg').value);st.gcs.push($('#gc').value);$('#gc').value='fit';$('#gw').value='';$('#gt').value='';chips();$('#gt').focus();
}
const crOf=id=>st.crs.find(c=>c.id===id);
function crSel(){
  const a=$('#crsel'),k=a.value;
  a.innerHTML='<option value="">Choose a cold room</option>'+st.crs.slice().sort((x,y)=>x.name.localeCompare(y.name)).map(c=>'<option value="'+c.id+'">'+esc(c.name)+'</option>').join('');
  if(st.crs.some(c=>c.id===k))a.value=k;
  const b=$('#repcr'),k2=b.value;
  b.innerHTML='<option value="">Choose a cold room</option>'+st.crs.slice().sort((x,y)=>x.name.localeCompare(y.name)).map(c=>'<option value="'+c.id+'">'+esc(c.name)+'</option>').join('');
  if(st.crs.some(c=>c.id===k2))b.value=k2;
  const e=$('#ercr'),k3=e.value;e.innerHTML=b.innerHTML;if(st.crs.some(c=>c.id===k3))e.value=k3;
}
function trList(){
  const rows=st.trs.slice().sort(byNew),nm=id=>{const c=crOf(id);return esc(c?c.name:'–')};
  fill($('#listTR'),['Date','From','To','Item','Quantity','Note'],rows.map(a=>[esc(a.date),nm(a.from),nm(a.to),esc(pil(a)),fm(a.qty)+(inPcs(a.item)?' pcs':' kg'),esc(a.reason||'')]),rows.map(a=>'transfers/'+a.id));
}
function openTR(c){
  st.trFrom=c.id;
  $('#trinfo').textContent=__('Moving stock out of cold room: :room.',{room:c.name});
  $('#trstat').textContent='';anSel($('#tran'));$('#tritem').value='Carcass';$('#trqty').value='';$('#trwhy').value='';
  $('#trto').innerHTML='<option value="">Choose a cold room</option>'+st.crs.filter(x=>x.id!==c.id).sort((a,b)=>a.name.localeCompare(b.name)).map(x=>'<option value="'+x.id+'">'+esc(x.name)+'</option>').join('');
  trAfter();$('#trdlg').showModal();
}
function trAfter(){
  const an=$('#tran').value,it=$('#tritem').value,q=num($('#trqty').value),u=inPcs(it)?'pcs':'kg',e=$('#trafter'),to=$('#trto').value;
  if(!st.trFrom)return;
  const s=stockOf(an,it,st.trFrom),r=s-q;
  e.className='msg'+(r<-1e-9?' warn':'');
  let x=__('In stock here: :qty :unit.',{qty:fm(s),unit:u})+(q?' '+__('After the transfer: :qty :unit.',{qty:fm(r),unit:u}):'');
  if(to)x+=' '+__('In the other room now: :qty :unit',{qty:fm(stockOf(an,it,to)),unit:u})+(q?' → '+fm(stockOf(an,it,to)+q):'')+'.';
  e.textContent=x;
}
$('#tran').onchange=$('#tritem').onchange=$('#trto').onchange=$('#trqty').oninput=trAfter;
$('#closeTR').onclick=()=>$('#trdlg').close();
$('#saveTR').onclick=async e=>{
  const from=st.trFrom,to=$('#trto').value,an=$('#tran').value,it=$('#tritem').value,q=num($('#trqty').value);
  if(!st.ans.some(a=>a.id===an))return say('Choose the animal type.',1);
  if(!to)return say('Choose the cold room to move the stock to.',1);
  if(q<=0)return say('Enter the quantity.',1);
  if(inPcs(it)&&Math.abs(q-Math.round(q))>1e-9)return say(it==='Head'?'Heads must be a whole number.':'Skins must be a whole number.',1);
  if(q>stockOf(an,it,from)+1e-9)return say(__('You cannot move more than is in stock (:qty).',{qty:fm(stockOf(an,it,from))}),1);
  const ok=await save('transfers',{from,to,animal:an,item:it,qty:q,date:$('#date').value,reason:$('#trwhy').value.trim()},e.target);
  if(ok)$('#trdlg').close();
};
function saList(){
  const rows=st.sadj.slice().sort(byNew);
  fill($('#listSA'),['Date','Cold room','Item','Change','Cost added','Reason'],rows.map(a=>{const c=crOf(a.cr);return [esc(a.date),esc(c?c.name:'–'),esc(pil(a)),fs(num(a.qty))+(inPcs(a.item)?' pcs':' kg'),num(a.qty)>0?fm(a.cost):'–',esc(a.reason||'')]}),rows.map(a=>'stockadj/'+a.id));
}
function coldTab(){
  crSel();saList();trList();
  const el=$('#crlist');el.innerHTML='';
  const rooms=st.crs.slice().sort((a,b)=>a.name.localeCompare(b.name)).map(c=>({id:c.id,name:c.name,c}));
  const loose=st.sl.filter(s=>!s.condemned&&!crOf(s.cr));
  if(loose.length)rooms.push({id:'',name:'Not assigned (older records)',c:null});
  if(!rooms.length){el.innerHTML='<div class="msg">No cold rooms yet. Add one, then choose it when recording a slaughter.</div>';return}
  const btn=(t,f)=>{const b=document.createElement('button');b.className='x';b.textContent=t;b.onclick=f;return b};
  rooms.forEach(m=>{
    const gs=st.sl.filter(s=>!s.condemned&&(m.c?s.cr===m.id:!crOf(s.cr))),ss=m.c?st.sales.filter(x=>x.cr===m.id):[];
    const o=m.c||{},multi=st.ans.length>1,lines=[];
    // One line per animal type and item; types other than goat only once they have stock records here.
    anIds().forEach(a=>{
      const g=gs.filter(s=>slAn(s)===a),op=a===AN0?o:{};
      const so=it=>ss.filter(x=>x.item===it&&recAn(x)===a).reduce((t,x)=>t+num(x.qty),0),ad=it=>m.c?saQty(m.id,a,it):0;
      [['Carcass','Carcass (kg)',g.reduce((t,x)=>t+num(x.carcassKg),0)+num(op.obC)],['Tripe','Tripe (Matumbo) (kg)',g.reduce((t,x)=>t+num(x.tripeKg),0)+num(op.obT)],['Head','Heads (pcs)',g.length+num(op.obH)],['Skin','Skins (pcs)',g.filter(hasSkin).length+num(op.obS)]].forEach(([it,lab,stored])=>{
        const sold=so(it),adj=ad(it);
        if(a!==AN0&&!stored&&!sold&&!adj)return;
        lines.push({a,it,lab,stored,adj,sold,bal:stored+adj-sold});
      });
    });
    const tot=it=>lines.filter(x=>x.it===it).reduce((t,x)=>t+x.bal,0);
    const reps=m.c?st.reps.filter(x=>x.cr===m.id).map(x=>x.name).sort():[];
    const d=document.createElement('details');d.style.cssText='border-bottom:1px solid var(--ln);padding:8px 0';
    const sm=document.createElement('summary');sm.style.cssText='cursor:pointer;display:flex;gap:10px;align-items:center;flex-wrap:wrap';
    sm.innerHTML='<b style="flex:1;min-width:140px">'+esc(m.name)+'</b><span>'+__(':kg kg carcass',{kg:fm(tot('Carcass'))})+'</span><span>'+__(':kg kg tripe (Matumbo)',{kg:fm(tot('Tripe'))})+'</span><span>'+__(':n heads',{n:fm(tot('Head'))})+'</span><span>'+__(':n skins',{n:fm(tot('Skin'))})+'</span>';
    d.append(sm);
    if(m.c){const n=document.createElement('div');n.className='msg';n.textContent=__('Sales reps selling from this room: :reps. Opening stock cost: :cost.',{reps:reps.length?reps.join(', '):__('none yet'),cost:fm(num(o.obCc)+num(o.obTc)+num(o.obHc)+num(o.obSc))});d.append(n)}
    if(m.c){const rb=document.createElement('div');rb.style.cssText='display:flex;gap:6px;margin:8px 0';rb.append(btn('Adjust stock',e=>{e.preventDefault();openSA(m.c)}),btn('Transfer stock',e=>{e.preventDefault();openTR(m.c)}));d.append(rb)}
    if(m.c&&st.edit){
      const rw=document.createElement('div');rw.style.cssText='display:flex;gap:6px;margin:8px 0';
      rw.append(btn('Edit',e=>{e.preventDefault();openCr(m.c)}),btn('Remove',e=>{if(gs.length||reps.length)return say('This cold room is still used by slaughtered animals or sales reps, so it cannot be removed.',1);del('coldrooms/'+m.id)(e)}));
      d.append(rw);
    }
    const t=document.createElement('table');
    t.innerHTML='<thead><tr>'+(multi?'<th>Animal</th>':'')+'<th>Item</th><th>Stored</th><th>Adjusted</th><th>Sold</th><th>In stock</th></tr></thead><tbody>'+lines.map(x=>'<tr>'+(multi?'<td>'+esc(anName(x.a))+'</td>':'')+'<td>'+x.lab+'</td><td>'+fm(x.stored)+'</td><td>'+(x.adj?fs(x.adj):'–')+'</td><td>'+fm(x.sold)+'</td><td><b>'+fm(x.bal)+'</b></td></tr>').join('')+'</tbody>';
    d.append(t);
    el.append(d);
  });
}
function openSA(c){
  st.saCr=c.id;
  $('#sainfo').textContent=__('Cold room: :room. Use this to correct what the system shows against what is really in the room.',{room:c.name});
  $('#sastat').textContent='';anSel($('#saan'));$('#saitem').value='Carcass';$('#satype').value='out';saReasons();$('#saqty').value='';$('#sacost').value='';$('#sawhy').value='';$('#sadate').value=$('#date').value;$('#sadtxt').textContent=__('Date: :date',{date:$('#date').value});
  saAfter();$('#sadlg').showModal();$('#saqty').focus();
}
/** Reasons for stock adjustments, as set on the Adjustment reasons page, in list order. */
const rsnList=()=>st.rsns.slice().sort((a,b)=>num(a.pos)-num(b.pos)||String(a.name).localeCompare(String(b.name)));
/** The reasons offered for removing ("out") or adding ("in") stock. Its name is what is saved on the adjustment. */
function saReasons(){
  const s=$('#sareason'),keep=s.value,dir=$('#satype').value,list=rsnList().filter(r=>(r.dir||'both')==='both'||r.dir===dir);
  s.innerHTML=list.length?list.map(r=>`<option value="${esc(r.name)}">${esc(__(r.name))}</option>`).join(''):'<option value="">No reasons set up. Ask an administrator.</option>';
  if(list.some(r=>r.name===keep))s.value=keep;
  saDetail();
}
/** Marks the details box as required when the chosen reason needs details. */
function saDetail(){
  const r=st.rsns.find(x=>x.name===$('#sareason').value);
  $('#sadetl').firstChild.textContent=r&&r.detail?__('Details *'):__('Details');
}
$('#sareason').onchange=saDetail;
function saAfter(){
  const an=$('#saan').value,it=$('#saitem').value,out=$('#satype').value==='out',q=num($('#saqty').value),u=inPcs(it)?'pcs':'kg',e=$('#saafter');
  $('#sacl').hidden=out;
  if(!st.saCr)return;
  const s=stockOf(an,it,st.saCr),r=s+(out?-q:q);
  e.className='msg'+(r<-1e-9?' warn':'');
  let txt=__('In stock now: :qty :unit.',{qty:fm(s),unit:u})+(q?' '+__('After this adjustment: :qty :unit.',{qty:fm(r),unit:u}):'');
  if(out&&q){const M=costModel(),v=q*M.avg(st.saCr,an,it);txt+=' '+__('Estimated cost written off in profit and loss: :cost.',{cost:fm(v)})}
  e.textContent=txt;
}
$('#saan').onchange=$('#saitem').onchange=$('#saqty').oninput=saAfter;
$('#satype').onchange=()=>{saReasons();saAfter()};
$('#closeSA').onclick=()=>$('#sadlg').close();
$('#saveSA').onclick=async e=>{
  const cr=st.saCr,an=$('#saan').value,it=$('#saitem').value,out=$('#satype').value==='out',q=num($('#saqty').value),reason=$('#sareason').value,detail=$('#sawhy').value.trim();
  if(!st.ans.some(a=>a.id===an))return say('Choose the animal type.',1);
  const sd=$('#sadate').value;
  if(!sd)return say('Pick the date of the adjustment.',1);
  if(sd>today())return say('The date cannot be in the future.',1);
  if(q<=0)return say('Enter the quantity.',1);
  if(inPcs(it)&&Math.abs(q-Math.round(q))>1e-9)return say(it==='Head'?'Heads must be a whole number.':'Skins must be a whole number.',1);
  if(!reason)return say('Choose the reason for the adjustment.',1);
  if(st.rsns.find(x=>x.name===reason)?.detail&&!detail)return say('Describe the reason for the adjustment.',1);
  const why=detail?reason+' – '+detail:reason;
  if(out&&q>stockOf(an,it,cr)+1e-9)return say(__('You cannot remove more than is in stock (:qty).',{qty:fm(stockOf(an,it,cr))}),1);
  const cost=out?0:num($('#sacost').value);
  if(cost<0)return say('The cost cannot be less than zero.',1);
  const ok=await save('stockadj',{cr,animal:an,item:it,qty:out?-q:q,cost,date:sd,reason:why},e.target);
  if(ok)$('#sadlg').close();
};
function openCr(c){
  st.crEd=c?c.id:null;
  $('#crttl').textContent=c?'Edit cold room':'Add cold room';
  $('#crstat').textContent='';
  $('#cradd').value=c?c.name:'';
  $('#crob1').value=c&&c.obC!=null?c.obC:'';$('#crob2').value=c&&c.obT!=null?c.obT:'';$('#crob3').value=c&&c.obH!=null?c.obH:'';$('#crob4').value=c&&c.obS!=null?c.obS:'';
  $('#crc1').value=c&&c.obCc!=null?c.obCc:'';$('#crc2').value=c&&c.obTc!=null?c.obTc:'';$('#crc3').value=c&&c.obHc!=null?c.obHc:'';$('#crc4').value=c&&c.obSc!=null?c.obSc:'';
  $('#crdlg').showModal();$('#cradd').focus();
}
$('#openCr').onclick=()=>openCr(null);
$('#closeCr').onclick=()=>$('#crdlg').close();
$('#addCr').onclick=async()=>{
  const n=$('#cradd').value.trim(),ed=st.crEd;
  if(!n)return say('Enter the cold room name.',1);
  if(st.crs.some(x=>x.id!==ed&&x.name.toLowerCase()===n.toLowerCase()))return say('A cold room with that name already exists.',1);
  const v=['crob1','crob2','crob3','crob4','crc1','crc2','crc3','crc4'].map(i=>$('#'+i).value);
  if(v.some(x=>x===''))return say('Enter the opening stock and its cost for carcass, tripe (Matumbo), heads and skins (0 if none).',1);
  if(v.some(x=>num(x)<0))return say('Opening stock cannot be less than zero.',1);
  if(!st.db)return say('Saving is not available here.',1);
  const data={name:n,obC:num(v[0]),obT:num(v[1]),obH:Math.round(num(v[2])),obS:Math.round(num(v[3])),obCc:num(v[4]),obTc:num(v[5]),obHc:num(v[6]),obSc:num(v[7])};
  try{
    if(ed)await st.db.doc('coldrooms/'+ed).update(data);else await st.db.collection('coldrooms').add({...data,at:Date.now()});
    $('#crdlg').close();say(ed?'Cold room updated.':'Cold room added.');
  }catch(e){say('Could not save. Try again.',1)}
};

// ---- users and roles ----
const SECS=[['sum','Summary'],['recv','Receiving'],['slau','Slaughter'],['cold','Cold rooms'],['sups','Suppliers'],['reg','Stock register'],['chk','Checklist'],['sales','Sales'],['paysec','Payments'],['custsec','Customers'],['repsec','Sales reps'],['prices','Prices'],['exps','Expenses'],['expcat','Expense categories'],['pnl','Profit and loss']];
const allP=l=>Object.fromEntries(SECS.map(s=>[s[0],l]));
const BUILT=[
 {id:'b-contributor',name:'Contributor',perms:allP('add'),manage:false,built:1},
 {id:'b-manager',name:'Manager',perms:allP('add'),manage:true,built:1},
 {id:'b-viewer',name:'Viewer',perms:allP('view'),manage:false,built:1},
 {id:'b-none',name:'No access (default)',perms:allP('none'),manage:false,built:1}];
const DEFROLE='b-none';
// Until the owner has opened the page once (and the move below has run), keep the old default.
const curDefRole=()=>st.settings.some(x=>x.id==='roledefault')?DEFROLE:'b-contributor';
const allRoles=()=>BUILT.concat(st.roles.slice().sort((a,b)=>(a.name||'').localeCompare(b.name||'')));
const roleById=id=>allRoles().find(r=>r.id===id);
function myRole(){
  if(st.admin)return {perms:allP('add'),manage:true};
  const rec=st.staff.find(x=>x.id===st.meId);
  if(!st.staffGot)return BUILT[3];
  return (rec&&roleById(rec.role))||roleById(curDefRole());
}
// One-time move to "No access" as the default: people who already used the app
// without an assigned role keep the Contributor access they had.
async function migrateDefaultRole(){
  if(!st.admin||st.migrating||!st.staffGot||!st.seenGot||!st.settingsGot)return;
  if(st.settings.some(x=>x.id==='roledefault'))return;
  st.migrating=1;
  try{
    for(const p of st.seen)if(p.id&&!st.staff.some(x=>x.id===p.id))await st.raw.doc('staff/'+p.id).set({role:'b-contributor',at:Date.now()});
    await st.raw.doc('settings/roledefault').set({role:DEFROLE,at:Date.now()});
  }catch(e){st.migrating=0}
}
const perm=s=>{const r=myRole();return st.admin?'add':((r.perms||{})[s]||'none')};
const COLMAP={providers:'exps',lots:'recv',slaughters:'slau',suppliers:'sups',customers:'custsec',sales:'sales',adjustments:'sales',payments:'paysec',pricelists:'prices',settings:'pnl',reps:'repsec',coldrooms:'cold',stockadj:'cold',transfers:'cold',expcats:'expcat',expenses:'exps',checkitems:'chk'};
function guardDb(db){
  const deny=m=>{st.denyAt=Date.now();st.denyMsg=m;return Promise.reject(new Error('perm'))};
  const chk=(col,edit)=>{const s=COLMAP[col];if(!s)return null;if(perm(s)!=='add')return 'Your role cannot add or change records on this page.';if(edit&&!(st.admin||myRole().manage))return 'Your role cannot edit or remove records.';return null};
  return {
    collection:c=>{const r=db.collection(c);return {add:d=>{const m=chk(c,false);return m?deny(m):r.add(d)},onSnapshot:(...a)=>r.onSnapshot(...a)}},
    doc:path=>{const c=path.split('/')[0],r=db.doc(path);return {update:d=>{const m=chk(c,true);return m?deny(m):r.update(d)},set:d=>{const m=chk(c,true);return m?deny(m):r.set(d)},delete:()=>{const m=chk(c,true)||delBlock(path)||null;return m?deny(m):r.delete()}}}
  };
}
function applyRole(){
  const r=myRole();st.edit=!!(st.admin||r.manage);
  $('#navUsr').hidden=!st.admin;$('#navRol').hidden=!st.admin;$('#navAnim').hidden=!st.admin;$('#navSet').hidden=!st.admin;$('#navRsn').hidden=!st.admin;$('#navTx').hidden=!st.admin;$('#grpAdm').hidden=!st.admin;
  let first=null,cur=null;
  document.querySelectorAll('nav button').forEach(b=>{
    const s=b.dataset.t;if(s==='usr'||s==='rol'||s==='anim'||s==='appset'||s==='rsn'||s==='texts'){if(b.getAttribute('aria-selected')==='true')cur=b;return}
    const lv=perm(s==='fees'?'exps':s==='mpesa'?'paysec':s);b.hidden=lv==='none';
    if(!b.hidden&&!first)first=b;
    if(b.getAttribute('aria-selected')==='true')cur=b;
    const sec=$('#'+s);if(sec)sec.classList.toggle('ro',lv==='view');
  });
  // A menu heading shows only when at least one page under it does.
  document.querySelectorAll('nav .grp').forEach(g=>{let n=g.nextElementSibling,any=false;while(n&&!n.classList.contains('grp')){if(!n.hidden)any=true;n=n.nextElementSibling}g.hidden=!any});
  const cp=$('#custprof');if(cp)cp.classList.toggle('ro',perm('custsec')==='view');
  st.noAccess=!first&&!st.admin&&st.staffGot&&st.settingsGot;
  // Hide every page (Summary is visible by default) for people with no access, and for everyone until their role is known.
  if(!first&&!st.admin)document.querySelectorAll('main section').forEach(s=>s.hidden=true);
  if(st.noAccess){$('#status').textContent='Your account has no access to any page. Ask an administrator for a role.';$('#status').className='msg warn'}
  if(cur&&cur.hidden&&first)first.click();
  else if(!cur&&first)first.click();
  else if(cur&&!cur.hidden&&$('#custprof').hidden&&$('#'+cur.dataset.t).hidden)cur.click();
  if(!$('#usr').hidden||!$('#rol').hidden)usrTab();
}
async function usrTab(){
  if(!st.admin||($('#usr').hidden&&$('#rol').hidden))return;
  const ids=[...new Set(st.seen.map(x=>x.id).concat(st.staff.map(x=>x.id)).filter(Boolean))];
  let ps={};try{ps=st.user?await st.user.profiles(ids):{}}catch(e){}
  const roles=allRoles(),el=$('#uslist');el.innerHTML='';
  if(!ids.length){el.innerHTML='<div class="msg">Nobody has opened this page yet. Use the search above to add people.</div>'}
  else{
    const tb=document.createElement('table');tb.innerHTML='<tr><th>Person</th><th>Role</th><th>Last seen</th></tr>';
    ids.sort((a,b)=>((ps[a]&&ps[a].name)||'~').localeCompare((ps[b]&&ps[b].name)||'~')).forEach(id=>{
      const tr=document.createElement('tr'),a=document.createElement('td'),b=document.createElement('td'),c=document.createElement('td');
      a.textContent=id===st.meId?__(':name (you)',{name:(ps[id]&&ps[id].name)||__('Someone')}):((ps[id]&&ps[id].name)||__('Someone'));
      const rec=st.staff.find(x=>x.id===id),sel=document.createElement('select');sel.style.margin='0';
      sel.innerHTML=roles.map(r=>'<option value="'+esc(r.id)+'">'+esc(r.name)+'</option>').join('');
      sel.value=rec&&roleById(rec.role)?rec.role:curDefRole();
      sel.onchange=async()=>{try{await st.raw.doc('staff/'+id).set({role:sel.value,at:Date.now()});say('Role saved.')}catch(e){say('Could not save the role. Try again.',1)}};
      b.append(sel);
      const sn=st.seen.find(x=>x.id===id);c.textContent=sn&&sn.at?new Date(sn.at).toLocaleDateString():'Not yet';
      tr.append(a,b,c);tb.append(tr);
    });
    el.append(tb);
  }
  // roles list
  const rl=$('#rllist');rl.innerHTML='';
  const btn=(tx,f)=>{const b=document.createElement('button');b.className='x';b.textContent=tx;b.onclick=f;return b};
  roles.forEach(r=>{
    const row=document.createElement('div');row.style.cssText='display:flex;gap:8px;align-items:center;flex-wrap:wrap;padding:8px 0;border-bottom:1px solid var(--ln)';
    const n=document.createElement('b');n.style.cssText='flex:1;min-width:140px';n.textContent=r.name;
    const sm=document.createElement('span');sm.className='msg';sm.style.margin='0';
    const v=SECS.filter(s=>(r.perms||{})[s[0]]==='add').length,w=SECS.filter(s=>(r.perms||{})[s[0]]==='view').length;
    const npl=(r.pls||[]).filter(id=>st.pls.some(p=>p.id===id)).length;
    sm.textContent=__(':add pages can add · :view view only',{add:v,view:w})+(r.manage?' · '+__('can edit and remove'):'')+' · '+__(npl===1?':n price list':':n price lists',{n:npl});
    const used=st.staff.filter(x=>x.role===r.id).length;
    const u=document.createElement('span');u.className='msg';u.style.margin='0';u.textContent=__(used===1?':n person':':n people',{n:used});
    row.append(n,sm,u);
    if(!r.built){row.append(btn('Edit',()=>openRl(r)),btn('Remove',e=>{if(used)return say('This role is assigned to people, so it cannot be removed.',1);del('roles/'+r.id)(e)}))}
    rl.append(row);
  });
}
$('#openUs').onclick=()=>{
  st.usPick=null;$('#usq').value='';$('#usres').innerHTML='';$('#usstat').textContent='';$('#uspick').textContent='No one chosen yet.';
  $('#usrole').innerHTML=allRoles().map(r=>'<option value="'+esc(r.id)+'">'+esc(r.name)+'</option>').join('');$('#usrole').value='b-contributor';
  $('#usdlg').showModal();$('#usq').focus();
};
$('#closeUs').onclick=()=>$('#usdlg').close();
$('#usq').oninput=async()=>{
  const q=$('#usq').value.trim(),el=$('#usres');el.innerHTML='';
  if(!q||!st.user)return;
  let hits=[];try{hits=await st.user.search(q)}catch(e){}
  if(!hits.length){el.innerHTML='<div class="msg">No one found.</div>';return}
  hits.forEach(h=>{const b=document.createElement('button');b.className='x';b.style.margin='4px 6px 4px 0';b.textContent=h.name;
    b.onclick=()=>{st.usPick=h.id;$('#uspick').textContent=__('Chosen: :name',{name:h.name});el.innerHTML=''};el.append(b)});
};
$('#saveUs').onclick=async()=>{
  if(!st.usPick)return say('Search for a person and choose them.',1);
  try{await st.raw.doc('staff/'+st.usPick).set({role:$('#usrole').value,at:Date.now()});$('#usdlg').close();say('User added.')}catch(e){say('Could not add. Try again.',1)}
};
function openRl(r){
  st.rlEd=r?r.id:null;$('#rlttl').textContent=r?'Edit role':'Add role';$('#rlstat').textContent='';$('#rlname').value=r?r.name:'';
  $('#rlmanage').checked=!!(r&&r.manage);
  $('#rlgrid').innerHTML='<div class="rg">'+SECS.map(s=>'<span>'+s[1]+'</span><select id="rlp-'+s[0]+'"><option value="none">No access</option><option value="view">View only</option><option value="add">View and add</option></select>').join('')+'</div>';
  SECS.forEach(s=>$('#rlp-'+s[0]).value=(r&&r.perms&&r.perms[s[0]])||(r?'none':'view'));
  const has=new Set((r&&r.pls)||[]),pls=st.pls.slice().sort((a,b)=>a.name.localeCompare(b.name));
  $('#rlpls').innerHTML=pls.length?pls.map(p=>'<label class="chk"><input type="checkbox" value="'+esc(p.id)+'"'+(has.has(p.id)?' checked':'')+'> '+esc(p.name)+'</label>').join(''):'<div class="msg">'+esc(__('No price lists yet. Add them in the Prices tab.'))+'</div>';
  $('#rldlg').showModal();$('#rlname').focus();
}
$('#openRl').onclick=()=>openRl(null);$('#closeRl').onclick=()=>$('#rldlg').close();
$('#saveRl').onclick=async()=>{
  const n=$('#rlname').value.trim();
  if(!n)return say('Enter the role name.',1);
  if(allRoles().some(r=>r.id!==st.rlEd&&r.name.toLowerCase()===n.toLowerCase()))return say('A role with that name already exists.',1);
  const perms=Object.fromEntries(SECS.map(s=>[s[0],$('#rlp-'+s[0]).value])),pls=[...$('#rlpls').querySelectorAll('input:checked')].map(x=>x.value),data={name:n,perms,manage:$('#rlmanage').checked,pls};
  try{
    if(st.rlEd)await st.raw.doc('roles/'+st.rlEd).update(data);else await st.raw.collection('roles').add({...data,at:Date.now()});
    $('#rldlg').close();say('Role saved.');
  }catch(e){say('Could not save. Try again.',1)}
};

// ---- checklist ----
const CKW=['Morning','During the day','Closing','Anytime'];
const ckKey=(d,i)=>d+'_'+i;
function chkTab(){
  const dEl=$('#ckdate');if(!dEl)return;
  if(!dEl.value)dEl.value=$('#date')?$('#date').value:new Date().toISOString().slice(0,10);
  const d=dEl.value,items=st.chi.slice().sort((a,b)=>(CKW.indexOf(a.when)-CKW.indexOf(b.when))||num(a.at)-num(b.at));
  const done=new Map(st.chd.filter(x=>x.date===d).map(x=>[x.item,x]));
  const nd=items.filter(i=>done.has(i.id)).length;
  $('#openCk').hidden=!(st.edit&&perm('chk')==='add');
  $('#ckstats').innerHTML=[[nd,'Done','#2a78d6'],[items.length-nd,'Still to do','#eb6834'],[items.length?Math.round(nd*100/items.length)+'%':'–','Complete','#7c5cd6']].map(x=>`<div class="ct" style="--c:${x[2]}"><b>${x[0]}</b><span>${x[1]}</span></div>`).join('');
  const el=$('#cklist');el.innerHTML='';
  if(!items.length){el.innerHTML='<div class="msg">'+esc(__('No checklist items yet.')+' '+(st.edit?__('Use Add checklist item.'):__('Ask an administrator to add some.')))+'</div>';return}
  let cur=null;
  items.forEach(it=>{
    if(it.when!==cur){cur=it.when;const h=document.createElement('div');h.className='ckh';h.textContent=cur||'Anytime';el.append(h)}
    const dn=done.get(it.id),row=document.createElement('div');row.className='ckrow'+(dn?' done':'');
    const cb=document.createElement('input');cb.type='checkbox';cb.checked=!!dn;cb.setAttribute('aria-label',it.name);
    cb.onchange=async()=>{
      if(perm('chk')!=='add'){cb.checked=!!dn;return say('Your role cannot tick checklist items.',1)}
      cb.disabled=true;
      try{
        const ref=st.raw.doc('checkdone/'+ckKey(d,it.id));
        if(cb.checked)await ref.set({date:d,item:it.id,by:st.me||'Staff',at:Date.now()});else await ref.delete();
      }catch(e){cb.checked=!cb.checked;say('Could not save. Try again.',1)}
      cb.disabled=false;
    };
    const tx=document.createElement('div');tx.className='ckt';
    const n=document.createElement('span');n.className='ckn';n.textContent=it.name;tx.append(n);
    if(dn){const s=document.createElement('span');s.className='cks';s.textContent=__('Done by :name',{name:dn.by||__('Staff')})+(dn.at?' '+__('at :time',{time:new Date(dn.at).toLocaleTimeString([], {hour:'2-digit',minute:'2-digit'})}):'');tx.append(s)}
    row.append(cb,tx);
    if(st.edit){
      const mk=(l,f)=>{const b=document.createElement('button');b.className='x';b.textContent=l;b.onclick=f;return b};
      row.append(mk('Edit',()=>openCk(it)),mk('Remove',e=>del('checkitems/'+it.id)(e)));
    }
    el.append(row);
  });
}
function openCk(it){
  st.ckEd=it?it.id:null;$('#ckttl').textContent=it?'Edit checklist item':'Add checklist item';$('#ckstat').textContent='';
  $('#ckname').value=it?it.name:'';$('#ckwhen').value=it?(it.when||'Anytime'):'Morning';$('#ckdlg').showModal();$('#ckname').focus();
}
$('#ckdate').onchange=chkTab;
$('#openCk').onclick=()=>openCk(null);$('#closeCk').onclick=()=>$('#ckdlg').close();
$('#saveCk').onclick=async e=>{
  const n=$('#ckname').value.trim();
  if(!n)return say('Enter the task.',1);
  const data={name:n,when:$('#ckwhen').value};
  e.target.disabled=true;
  try{
    if(st.ckEd)await st.db.doc('checkitems/'+st.ckEd).update(data);else await st.db.collection('checkitems').add({...data,at:Date.now()});
    $('#ckdlg').close();say('Checklist item saved.');
  }catch(err){say('Could not save. Try again.',1)}
  e.target.disabled=false;
};

// ---- stock register ----
function regTab(){
  const sel=$('#rgcr');if(!sel)return;
  const k=sel.value;
  sel.innerHTML='<option value="">All cold rooms</option>'+st.crs.slice().sort((a,b)=>a.name.localeCompare(b.name)).map(c=>'<option value="'+c.id+'">'+esc(c.name)+'</option>').join('');
  if(k&&st.crs.some(c=>c.id===k))sel.value=k;
  const rooms=sel.value?[sel.value]:st.crs.map(c=>c.id);
  const f=$('#rgfrom').value,t=$('#rgto').value,showAll=$('#rgall').checked,an=$('#rgan').value;
  regOne({item:'Carcass',kg:'carcassKg',ob:'obC',stats:'#rgstats',tab:'#rgtab',word:'carcass'},rooms,f,t,showAll,an);
  regOne({item:'Tripe',kg:'tripeKg',ob:'obT',stats:'#rgstatsT',tab:'#rgtabT',word:'tripe (Matumbo)'},rooms,f,t,showAll,an);
  regOne({item:'Head',kg:null,ob:'obH',stats:'#rgstatsH',tab:'#rgtabH',word:'heads',unit:'pcs'},rooms,f,t,showAll,an);
  regOne({item:'Skin',kg:null,ob:'obS',stats:'#rgstatsS',tab:'#rgtabS',word:'skins',unit:'pcs',from:SKINS_FROM},rooms,f,t,showAll,an);
}
// an: one animal type, or '' for all of them together.
function regOne(c,rooms,f,t,showAll,an){
  const inS=id=>rooms.includes(id),inA=x=>!an||recAn(x)===an,u=c.unit||'kg',nf=c.unit?fm:f1;
  const ev={};const add=(d,key,v)=>{if(!d)return;(ev[d]=ev[d]||{nw:0,sold:0,adj:0})[key]+=v};
  st.sl.filter(s=>!s.condemned&&inS(s.cr)&&(!an||slAn(s)===an)&&(!c.from||(s.date||'')>=c.from)).forEach(s=>add(s.date,'nw',c.kg?num(s[c.kg]):1));
  st.sales.filter(s=>s.item===c.item&&inS(s.cr)&&inA(s)).forEach(s=>add(s.date,'sold',num(s.qty)));
  st.sadj.filter(a=>a.item===c.item&&inS(a.cr)&&inA(a)).forEach(a=>add(a.date,'adj',num(a.qty)));
  st.trs.filter(x=>x.item===c.item&&inA(x)).forEach(x=>{const i=inS(x.to),o=inS(x.from);if(i&&!o)add(x.date,'adj',num(x.qty));if(o&&!i)add(x.date,'adj',-num(x.qty))});
  const opening=!an||an===AN0?rooms.reduce((s,id)=>s+num((crOf(id)||{})[c.ob]),0):0;
  const days=Object.keys(ev).sort(),today=localDay();
  const stEl=$(c.stats),tb=$(c.tab);
  if(!days.length&&!opening){stEl.innerHTML='';tb.innerHTML='<div class="msg">'+esc(__('No :item stock movement yet.',{item:__(c.word)}))+'</div>';return}
  const first=[days[0],f].filter(Boolean).sort()[0]||today,last=t||[days[days.length-1],today].sort().pop();
  const rows=[];let bal=opening,openR=null,nwT=0,soldT=0,adjT=0,guard=0;
  for(let d=new Date(first+'T00:00:00Z');guard<4000;d=new Date(d.getTime()+864e5),guard++){
    const ds=d.toISOString().slice(0,10);if(ds>last)break;
    const e=ev[ds]||{nw:0,sold:0,adj:0},bf=bal,total=bf+e.nw;bal=total-e.sold+e.adj;
    if(f&&ds<f)continue;
    if(openR===null)openR=bf;
    nwT+=e.nw;soldT+=e.sold;adjT+=e.adj;
    if(showAll||e.nw||e.sold||e.adj)rows.push([ds,bf,e.nw,total,bal,e.sold,e.adj]);
  }
  stEl.innerHTML=[[openR===null?bal:openR,'Balance b/f at start','#2a78d6'],[nwT,'New stock','#7c5cd6'],[soldT,'Sold','#eb6834'],[adjT,'Adjustments','#5f7089'],[bal,'Balance at end','#1f9e98']].map(x=>`<div class="ct" style="--c:${x[2]}"><b>${x[1]==='Adjustments'?fs(x[0]):nf(x[0])+' '+u}</b><span>${x[1]}</span></div>`).join('');
  rows.reverse();
  fill(tb,['Date','Balance b/f','New stock',__('Total :item',{item:__(c.word)}),'Balance after sales',__('Sold :item',{item:__(c.word)}),'Adjustments'],rows.map(r=>[esc(r[0]),nf(r[1]),r[2]?nf(r[2]):'–',nf(r[3]),'<b>'+nf(r[4])+'</b>',r[5]?nf(r[5]):'–',r[6]?fs(r[6]):'–']));
}
$('#rgcr').onchange=$('#rgan').onchange=$('#rgall').onchange=()=>{st.pg={};regTab()};
$('#rgfrom').onchange=$('#rgto').onchange=regTab;
const SV='http://www.w3.org/2000/svg';
function svgEl(n,a,txt){const e=document.createElementNS(SV,n);for(const k in a)e.setAttribute(k,a[k]);if(txt!=null)e.textContent=txt;return e}
function niceMax(v){if(v<=0)return 1;const e=Math.pow(10,Math.floor(Math.log10(v))),m=v/e;return (m<=1?1:m<=2?2:m<=5?5:10)*e}
const tipEl=()=>{let t=$('#vtip');if(!t){t=document.createElement('div');t.id='vtip';t.className='vtip';t.hidden=true;document.body.append(t)}return t};
function showTip(ev,title,rows){
  const t=tipEl(),host=(ev.target&&ev.target.closest&&ev.target.closest('dialog[open]'))||document.body;if(t.parentNode!==host)host.append(t);t.innerHTML='';
  const h=document.createElement('div');h.style.color='var(--mu)';h.textContent=title;t.append(h);
  rows.forEach(r=>{const d=document.createElement('div');if(r.c){const k=document.createElement('span');k.className='k';k.style.borderColor=r.c;d.append(k)}const b=document.createElement('b');b.textContent=r.v;d.append(b);if(r.n){const n=document.createElement('span');n.style.color='var(--mu)';n.textContent=' '+r.n;d.append(n)}t.append(d)});
  t.hidden=false;
  const w=t.offsetWidth,x=Math.min(ev.clientX+14,innerWidth-w-8);t.style.left=Math.max(8,x)+'px';t.style.top=Math.max(8,ev.clientY-t.offsetHeight-10)+'px';
}
const hideTip=()=>{const t=$('#vtip');if(t)t.hidden=true};
function vcard(title,sub,legend){
  const c=document.createElement('div');c.className='viz';
  const h=document.createElement('h3');h.textContent=title;const s=document.createElement('div');s.className='vs';s.textContent=sub;c.append(h,s);
  if(legend){const l=document.createElement('div');l.className='lg';legend.forEach(x=>{const sp=document.createElement('span'),i=document.createElement('i');i.style.borderColor=x[1];sp.append(i,document.createTextNode(x[0]));l.append(sp)});c.append(l)}
  return c;
}
function vtable(c,head,rows){
  const d=document.createElement('details'),sm=document.createElement('summary');sm.textContent='Show as table';d.append(sm);
  const t=document.createElement('table'),tr=document.createElement('tr');head.forEach(x=>{const th=document.createElement('th');th.textContent=x;tr.append(th)});t.append(tr);
  rows.forEach(r=>{const tr=document.createElement('tr');r.forEach(x=>{const td=document.createElement('td');td.textContent=x;tr.append(td)});t.append(tr)});
  d.append(t);c.append(d);
}
function buckets(from,to,dates){
  const ds=dates.slice().sort();if(!ds.length)return null;
  const a=from||ds[0],b=to||ds[ds.length-1],D=x=>new Date(x+'T00:00:00'),iso=d=>d.getFullYear()+'-'+String(d.getMonth()+1).padStart(2,'0')+'-'+String(d.getDate()).padStart(2,'0');
  const span=Math.round((D(b)-D(a))/864e5)+1,weekly=span>45,keys=[];
  const keyOf=x=>{if(!weekly)return x;const d=D(x);d.setDate(d.getDate()-((d.getDay()+6)%7));return iso(d)};
  const cur=D(keyOf(a)),end=D(b);
  while(cur<=end){keys.push(iso(cur));cur.setDate(cur.getDate()+(weekly?7:1))}
  return {keys,keyOf,weekly,lab:k=>weekly?__('Week of :date',{date:k}):k};
}
const showLab=(i,n)=>{if(n<=12)return true;const st=Math.ceil(n/8);return i===n-1||(i%st===0&&n-1-i>=st*0.7)};
function colChart(c,keys,vals,lab,unit,tick=k=>k.slice(5)){
  const W=600,H=190,L=34,R=8,T=10,B=24,mx=niceMax(Math.max(...vals,1)),pw=W-L-R,ph=H-T-B;
  const sv=svgEl('svg',{viewBox:'0 0 '+W+' '+H,role:'img','aria-label':'Column chart'});
  for(let i=0;i<=4;i++){const y=T+ph-ph*i/4;sv.append(svgEl('line',{x1:L,x2:W-R,y1:y,y2:y,stroke:i?'var(--gr)':'var(--ln)','stroke-width':1}));sv.append(svgEl('text',{x:L-6,y:y+4,'text-anchor':'end',fill:'var(--tx)'},fm(mx*i/4)))}
  const n=keys.length,band=pw/n,bw=Math.min(24,band-2),mi=vals.indexOf(Math.max(...vals));
  keys.forEach((k,i)=>{
    const h=vals[i]/mx*ph,x=L+band*i+(band-bw)/2,y=T+ph-h;
    if(vals[i]>0){const r=Math.min(4,h,bw/2);sv.append(svgEl('path',{d:`M${x},${T+ph}V${y+r}Q${x},${y} ${x+r},${y}H${x+bw-r}Q${x+bw},${y} ${x+bw},${y+r}V${T+ph}Z`,fill:'var(--v1)',class:'bar'}))}
    if(i===mi&&vals[i]>0)sv.append(svgEl('text',{x:x+bw/2,y:y-5,'text-anchor':'middle',fill:'var(--ink)','font-weight':600},fm(vals[i])));
    if(showLab(i,n))sv.append(svgEl('text',{x:x+bw/2,y:H-6,'text-anchor':'middle',fill:'var(--tx)'},tick(k)));
    const hit=svgEl('rect',{x:L+band*i,y:T,width:band,height:ph,fill:'transparent',tabindex:0,'aria-label':lab(k)+': '+vals[i]+' '+unit});
    hit.onpointermove=ev=>showTip(ev,lab(k),[{v:fm(vals[i]),n:unit,c:'var(--v1)'}]);hit.onpointerleave=hideTip;hit.onfocus=()=>{};
    sv.append(hit);
  });
  c.append(sv);
}
/**
 * With opts.peak, each line's highest point gets a ring and its value instead of the end dot.
 * A value of null is a gap (nothing to show that day): the line breaks there, a point standing alone gets a dot,
 * and a line with gaps has no shaded area. Values below zero bring the axis down below zero.
 */
/** Bottom and top of a 4-step axis from lo (0 or below) to hi, on round steps; [0, niceMax(hi)] when nothing is below zero. */
function axisRange(lo,hi){
  if(lo>=0)return [0,niceMax(hi)];
  let step=niceMax((hi-lo)/4),mn=Math.floor(lo/step)*step;
  if(mn+4*step<hi){step=niceMax(step*1.01);mn=Math.floor(lo/step)*step}
  return [mn,mn+4*step];
}
function lineChart(c,keys,series,lab,opts={}){
  const ok=v=>v!=null&&isFinite(v),all=series.flatMap(x=>x.v).filter(ok),lo=Math.min(0,...all);
  const W=600,H=190,L=44,R=12,T=10,B=24,[mn,mx]=axisRange(lo,Math.max(...all,1)),pw=W-L-R,ph=H-T-B,n=keys.length;
  const X=i=>L+(n>1?pw*i/(n-1):pw/2),Y=v=>T+ph-(v-mn)/(mx-mn)*ph,Y0=Y(0);
  const sv=svgEl('svg',{viewBox:'0 0 '+W+' '+H,role:'img','aria-label':'Line chart'});
  for(let i=0;i<=4;i++){const y=T+ph-ph*i/4,v=mn+(mx-mn)*i/4;sv.append(svgEl('line',{x1:L,x2:W-R,y1:y,y2:y,stroke:Math.abs(y-Y0)<.5?'var(--ln)':'var(--gr)','stroke-width':1}));sv.append(svgEl('text',{x:L-6,y:y+4,'text-anchor':'end',fill:'var(--tx)'},Math.max(mx,-mn)>=10000?(v/1000)+'K':fm(v)))}
  if(mn<0&&![0,1,2,3,4].some(i=>Math.abs(T+ph-ph*i/4-Y0)<.5))sv.append(svgEl('line',{x1:L,x2:W-R,y1:Y0,y2:Y0,stroke:'var(--ln)','stroke-width':1}));
  keys.forEach((k,i)=>{if(showLab(i,n))sv.append(svgEl('text',{x:X(i),y:H-6,'text-anchor':n>1&&i===n-1?'end':'middle',fill:'var(--tx)'},k.slice(5)))});
  series.forEach(se=>{
    const gaps=se.v.some(v=>!ok(v));
    const d=se.v.map((v,i)=>ok(v)?(i&&ok(se.v[i-1])?'L':'M')+X(i)+','+Y(v):'').join('');
    if(!d)return;
    if(!gaps)sv.append(svgEl('path',{d:d+'L'+X(n-1)+','+Y0+'L'+X(0)+','+Y0+'Z',fill:se.c,'fill-opacity':.1}));
    sv.append(svgEl('path',{d,fill:'none',stroke:se.c,'stroke-width':2,'stroke-linejoin':'round','stroke-linecap':'round'}));
    if(gaps)se.v.forEach((v,i)=>{if(ok(v)&&!ok(se.v[i-1])&&!ok(se.v[i+1]))sv.append(svgEl('circle',{cx:X(i),cy:Y(v),r:3,fill:se.c}))});
    if(opts.peak){
      const top=Math.max(...se.v.filter(ok)),p=se.v.indexOf(top),px=X(p),an=px-L<40?'start':W-R-px<40?'end':'middle';
      sv.append(svgEl('circle',{cx:px,cy:Y(top),r:5,fill:'var(--sf)',stroke:se.c,'stroke-width':2.5}));
      sv.append(svgEl('text',{x:an==='start'?px-4:an==='end'?px+4:px,y:Y(top)-10,'text-anchor':an,fill:'var(--ink)','font-weight':600},fm(top)));
      return;
    }
    let e=se.v.length-1;while(e>0&&!ok(se.v[e]))e--;
    sv.append(svgEl('circle',{cx:X(e),cy:Y(se.v[e]),r:4,fill:se.c,stroke:'var(--sf)','stroke-width':2}));
  });
  const cross=svgEl('line',{y1:T,y2:T+ph,stroke:'var(--tx)','stroke-width':1,visibility:'hidden'}),dots=series.map(se=>svgEl('circle',{r:4,fill:se.c,stroke:'var(--sf)','stroke-width':2,visibility:'hidden'}));
  sv.append(cross,...dots);
  const ov=svgEl('rect',{x:L,y:T,width:pw,height:ph,fill:'transparent'});
  ov.onpointermove=ev=>{
    const bb=sv.getBoundingClientRect(),px=(ev.clientX-bb.left)/bb.width*W,i=Math.max(0,Math.min(n-1,Math.round(n>1?(px-L)/pw*(n-1):0)));
    cross.setAttribute('x1',X(i));cross.setAttribute('x2',X(i));cross.setAttribute('visibility','visible');
    dots.forEach((d,j)=>{const v=series[j].v[i];d.setAttribute('cx',X(i));if(ok(v))d.setAttribute('cy',Y(v));d.setAttribute('visibility',ok(v)?'visible':'hidden')});
    showTip(ev,lab(keys[i]),series.map(se=>({v:ok(se.v[i])?fm(se.v[i]):'–',n:se.n,c:se.c})));
  };
  ov.onpointerleave=()=>{cross.setAttribute('visibility','hidden');dots.forEach(d=>d.setAttribute('visibility','hidden'));hideTip()};
  sv.append(ov);c.append(sv);
}
/** opts.labelWidth: room for the names on the left (default 130), for longer names. */
function hbarChart(c,items,unit,opts={}){
  const rowH=30,W=600,L=opts.labelWidth||130,cut=Math.floor(L/7.2),R=60,T=4,H=T+items.length*rowH+4,mx=Math.max(...items.map(x=>x.v),1);
  const sv=svgEl('svg',{viewBox:'0 0 '+W+' '+H,role:'img','aria-label':'Bar chart'});
  items.forEach((it,i)=>{
    const y=T+i*rowH,w=Math.max(0,it.v)/mx*(W-L-R),bh=18,by=y+(rowH-bh)/2;
    sv.append(svgEl('text',{x:L-8,y:y+rowH/2+4,'text-anchor':'end',fill:'var(--ink)'},it.n.length>cut?it.n.slice(0,cut-1)+'…':it.n));
    if(w>0){const r=Math.min(4,w);sv.append(svgEl('path',{d:`M${L},${by}H${L+w-r}Q${L+w},${by} ${L+w},${by+r}V${by+bh-r}Q${L+w},${by+bh} ${L+w-r},${by+bh}H${L}Z`,fill:'var(--v1)'}))}
    sv.append(svgEl('text',{x:L+w+6,y:y+rowH/2+4,fill:'var(--ink)','font-weight':600},fm(it.v)));
    const hit=svgEl('rect',{x:0,y,width:W,height:rowH,fill:'transparent'});
    hit.onpointermove=ev=>showTip(ev,it.n,[{v:fm(it.v),n:unit,c:'var(--v1)'}]);hit.onpointerleave=hideTip;sv.append(hit);
  });
  c.append(sv);
}
/** Pie of the items' shares, with a legend giving each item's value and percentage; the two are centred together. */
function pieChart(c,items){
  const W=600,H=190,r=80,cy=95,tot=items.reduce((a,x)=>a+x.v,0),lab=it=>fm(it.v)+'  ·  '+(tot?Math.round(it.v/tot*100):0)+'%';
  const lw=20+8*Math.max(...items.map(it=>Math.max(it.n.length,lab(it).length))),ox=Math.max(0,(W-(2*r+35+lw))/2),cx=ox+r,lx=ox+2*r+35,pt=t=>(cx+r*Math.sin(t))+','+(cy-r*Math.cos(t));
  const sv=svgEl('svg',{viewBox:'0 0 '+W+' '+H,role:'img','aria-label':'Pie chart'});
  let t0=0;
  items.forEach((it,i)=>{
    if(it.v<=0)return;
    const t1=t0+it.v/tot*2*Math.PI,pc=Math.round(it.v/tot*100)+'%';
    const sl=it.v>=tot?svgEl('circle',{cx,cy,r,fill:it.c}):svgEl('path',{d:'M'+cx+','+cy+'L'+pt(t0)+'A'+r+','+r+' 0 '+(t1-t0>Math.PI?1:0)+' 1 '+pt(t1)+'Z',fill:it.c,stroke:'var(--sf)','stroke-width':2});
    sl.onpointermove=ev=>showTip(ev,it.n,[{v:fm(it.v),n:pc,c:it.c}]);sl.onpointerleave=hideTip;sv.append(sl);
    t0=t1;
  });
  items.forEach((it,i)=>{
    const y=60+i*44;
    sv.append(svgEl('rect',{x:lx,y:y-11,width:12,height:12,rx:2,fill:it.c}));
    sv.append(svgEl('text',{x:lx+20,y,fill:'var(--ink)'},it.n));
    sv.append(svgEl('text',{x:lx+20,y:y+20,fill:'var(--ink)','font-weight':600},lab(it)));
  });
  c.append(sv);
}
const TILEC=['#2a78d6','#eb6834','#7c5cd6','#1f9e98','#d6447f','#d49a10','#5f7089','#2493c9','#a0703f'];
/**
 * The M-Pesa money received each day, as a line, on the Summary and M-Pesa pages. Each page keeps its own
 * copy (D), loaded once a minute or when its dates change; redraw() draws the page again once it arrives.
 */
st.mpDaily={key:null,at:0,rows:null,busy:false};
st.mpDailyPage={key:null,at:0,rows:null,busy:false};
function mpDailyCard(f,t,D=st.mpDaily,redraw=()=>{if(!$('#sum').hidden)chartsTab()}){
  const key=f+'|'+t,per=(f||t)?__(':from to :to',{from:f||__('start'),to:t||__('today')}):__('All records');
  if((D.key!==key||Date.now()-D.at>60000)&&!D.busy){
    D.busy=true;const wanted=key;
    window.butcheryApi('GET','/api/mpesa/daily?'+new URLSearchParams(Object.fromEntries([['from',f],['to',t]].filter(x=>x[1]))))
      .then(rows=>{D.rows=rows||[];D.err=null},x=>{D.rows=null;D.err=x.message})
      .finally(()=>{D.busy=false;D.key=wanted;D.at=Date.now();redraw()});
  }
  const c=vcard('M-Pesa payments received',__(':period · by day',{period:per}));
  const empty=m=>c.append(Object.assign(document.createElement('div'),{className:'empty',textContent:__(m)}));
  if(D.key!==key&&D.busy||D.rows===null&&!D.err){empty('Loading…');return c}
  if(D.err){empty(D.err);return c}
  const rows=D.rows;
  if(!rows.some(r=>r.amount>0)){empty('No M-Pesa payments in this period. Upload statements on the M-Pesa page.');return c}
  const total=rows.reduce((a,r)=>a+num(r.amount),0),days=rows.filter(r=>r.amount>0).length;
  const note=document.createElement('div');note.className='vs';note.textContent=__('Total :total · :days days with payments · :avg a day on those days',{total:fm(total),days,avg:fm(total/Math.max(1,days))});c.append(note);
  lineChart(c,rows.map(r=>r.date),[{n:__('received'),v:rows.map(r=>num(r.amount)),c:'var(--v3)'}],k=>k,{peak:true});
  vtable(c,['Date','Received','Payments'],rows.slice().reverse().map(r=>[r.date,fm(r.amount),r.payments]));
  return c;
}
/**
 * Profit per kg of carcass for each day (or week, for long periods): (sales value − cost of the carcass sold) ÷ kg
 * sold, one line for sales priced from wholesale price lists and one for retail. Sales with no price list are left out.
 */
function kgProfitCard(sa,M,bk,per){
  const kindOf={};st.pls.forEach(p=>kindOf[p.id]=p.kind==='wholesale'?'wholesale':'retail');
  const cs=sa.filter(x=>x.item==='Carcass'&&kindOf[x.pl]&&num(x.qty)>0);
  const c=vcard('Profit per kg of carcass',__(bk&&bk.weekly?':period · by week':':period · by day',{period:per}),[['Wholesale','var(--v1)'],['Retail','var(--v2)']]);
  if(!bk||!cs.length){c.append(Object.assign(document.createElement('div'),{className:'empty',textContent:__('No carcass sales from a price list in this period.')}));return c}
  const sum=(k,kind)=>{const r=cs.filter(x=>kindOf[x.pl]===kind&&bk.keyOf(x.date)===k);let kg=0,made=0;r.forEach(x=>{kg+=num(x.qty);made+=num(x.total)-(M.saleCost[x.id]||0)});return {kg,made}};
  const rows=bk.keys.map(k=>{const w=sum(k,'wholesale'),r=sum(k,'retail');return {k,w,r}});
  const per1=x=>x.kg>0?Math.round(x.made/x.kg*100)/100:null;
  const wv=rows.map(x=>per1(x.w)),rv=rows.map(x=>per1(x.r));
  const tot=kind=>rows.reduce((a,x)=>({kg:a.kg+x[kind].kg,made:a.made+x[kind].made}),{kg:0,made:0}),tw=tot('w'),tr=tot('r');
  const note=document.createElement('div');note.className='vs';
  note.textContent=__('Over the period: wholesale :w a kg on :wkg kg · retail :r a kg on :rkg kg',{w:tw.kg?fm(tw.made/tw.kg):'–',wkg:fm(tw.kg),r:tr.kg?fm(tr.made/tr.kg):'–',rkg:fm(tr.kg)});
  c.append(note);
  lineChart(c,bk.keys,[{n:__('wholesale'),v:wv,c:'var(--v1)'},{n:__('retail'),v:rv,c:'var(--v2)'}],bk.lab);
  vtable(c,[bk.weekly?'Week of':'Date','Wholesale profit per kg','Wholesale kg','Retail profit per kg','Retail kg'],rows.map((x,i)=>[x.k,wv[i]==null?'–':fm(wv[i]),fm(x.w.kg),rv[i]==null?'–':fm(rv[i]),fm(x.r.kg)]).reverse());
  return c;
}
function chartsTab(){
  const el=$('#charts');if(!el)return;
  el.innerHTML='';
  const f=$('#mfrom').value,t=$('#mto').value,inM=x=>x&&(!f||x>=f)&&(!t||x<=t);
  const sl=st.sl.filter(x=>inM(x.date)),sa=st.sales.filter(x=>inM(x.date)),pa=st.pays.filter(x=>inM(x.date));
  const per=(f||t)?__(':from to :to',{from:f||__('start'),to:t||__('today')}):__('All records');
  const bk=buckets(f,t,[...sl,...sa,...pa].map(x=>x.date));
  // 1 heads slaughtered
  let c=vcard('Heads slaughtered',__(bk&&bk.weekly?':period · by week':':period · by day',{period:per}));
  if(!bk||!sl.length)c.append(Object.assign(document.createElement('div'),{className:'empty',textContent:'No slaughter records in this period.'}));
  else{
    const v=bk.keys.map(k=>sl.filter(x=>bk.keyOf(x.date)===k).length);
    colChart(c,bk.keys,v,bk.lab,'heads');
    vtable(c,[bk.weekly?'Week of':'Date','Heads'],bk.keys.map((k,i)=>[k,v[i]]));
  }
  el.append(c);
  // 2 sales vs received
  c=vcard('Sales and money received',__(bk&&bk.weekly?':period · by week':':period · by day',{period:per}),[['Sales','var(--v1)'],['Money received','var(--v2)']]);
  if(!bk||(!sa.length&&!pa.length))c.append(Object.assign(document.createElement('div'),{className:'empty',textContent:'No sales or payments in this period.'}));
  else{
    const sv=bk.keys.map(k=>sa.filter(x=>bk.keyOf(x.date)===k).reduce((a,x)=>a+num(x.total),0));
    const rv=bk.keys.map(k=>sa.filter(x=>bk.keyOf(x.date)===k).reduce((a,x)=>a+num(x.paid),0)+pa.filter(x=>bk.keyOf(x.date)===k).reduce((a,x)=>a+num(x.amount),0));
    lineChart(c,bk.keys,[{n:'sales',v:sv,c:'var(--v1)'},{n:'received',v:rv,c:'var(--v2)'}],bk.lab);
    vtable(c,[bk.weekly?'Week of':'Date','Sales','Received'],bk.keys.map((k,i)=>[k,fm(sv[i]),fm(rv[i])]));
  }
  el.append(c);
  // Profit per kg of carcass, on sales priced from wholesale and from retail price lists
  const P=pnlCalc(f,t);
  el.append(kgProfitCard(sa,P.M,bk,per));
  // 3 M-Pesa payments received each day (loaded from the server; redrawn when they arrive)
  if(perm('paysec')!=='none')el.append(mpDailyCard(f,t));
  // 3 stock by cold room
  c=vcard('Carcass stock by cold room','kg in stock now, all animal types');
  if(!st.crs.length)c.append(Object.assign(document.createElement('div'),{className:'empty',textContent:'No cold rooms yet.'}));
  else{
    const it=st.crs.slice().sort((a,b)=>a.name.localeCompare(b.name)).map(r=>({n:r.name,v:Math.round(stockAll('Carcass',r.id)*10)/10}));
    hbarChart(c,it,'kg');
    vtable(c,['Cold room','Carcass kg','Tripe (Matumbo) kg','Heads','Skins'],st.crs.slice().sort((a,b)=>a.name.localeCompare(b.name)).map(r=>[r.name,fm(stockAll('Carcass',r.id)),fm(stockAll('Tripe',r.id)),fm(stockAll('Head',r.id)),fm(stockAll('Skin',r.id))]));
  }
  el.append(c);
  // 4 sales by item
  c=vcard('Sales by item',per+' · '+__('value sold'));
  if(!sa.length)c.append(Object.assign(document.createElement('div'),{className:'empty',textContent:'No sales in this period.'}));
  else{
    const m={};sa.forEach(x=>m[pil(x)]=(m[pil(x)]||0)+num(x.total));
    const it=Object.keys(m).map(k=>({n:k,v:Math.round(m[k]*100)/100})).sort((a,b)=>b.v-a.v);
    hbarChart(c,it,'sold');
    vtable(c,['Item','Value sold'],it.map(x=>[x.n,fm(x.v)]));
  }
  el.append(c);
  const empty=(c,m)=>c.append(Object.assign(document.createElement('div'),{className:'empty',textContent:m}));
  // 5 where the money went (profit and loss)
  c=vcard('Sales, costs and profit',per+' · '+__('net profit :amount',{amount:fm(P.net)}));
  if(!P.revT&&!P.expT&&!P.cogsT)empty(c,'No sales or expenses in this period.');
  else{
    const it=[{n:__('Sales'),v:P.revT},{n:__('Cost of animals sold'),v:P.cogsT},{n:__('Written off'),v:P.condCost+P.woT},{n:__('Expenses'),v:P.expT}].map(x=>({n:x.n,v:Math.round(x.v*100)/100}));
    hbarChart(c,it,'amount');
    vtable(c,['Line','Amount'],it.map(x=>[x.n,fm(x.v)]).concat([['Gross profit',fm(P.gp)],['Net profit',fm(P.net)]]));
  }
  el.append(c);
  // 6 expenses by category
  c=vcard('Expenses by category',per);
  const ex=st.exs.filter(x=>inM(x.date));
  if(!ex.length)empty(c,'No expenses in this period.');
  else{
    const m={};ex.forEach(x=>{const k=ecPath(x.cat);m[k]=(m[k]||0)+num(x.amount)});
    const it=Object.keys(m).map(k=>({n:k,v:Math.round(m[k]*100)/100})).sort((a,b)=>b.v-a.v).slice(0,10);
    hbarChart(c,it,'spent');
    vtable(c,['Category','Spent'],it.map(x=>[x.n,fm(x.v)]));
  }
  el.append(c);
  // 7 sales by sales rep
  c=vcard('Sales by sales rep',per+' · '+__('value sold'));
  if(!sa.length)empty(c,'No sales in this period.');
  else{
    const m={};sa.forEach(x=>{const k=repName(x.rep)||__('No sales rep');m[k]=(m[k]||0)+num(x.total)});
    const it=Object.keys(m).map(k=>({n:k,v:Math.round(m[k]*100)/100})).sort((a,b)=>b.v-a.v).slice(0,10);
    hbarChart(c,it,'sold');
    vtable(c,['Sales rep','Value sold'],it.map(x=>[x.n,fm(x.v)]));
  }
  el.append(c);
  // 8 customers owing most
  c=vcard('Customers owing most','balance owed now');
  const ow=balances().map(b=>({n:b.name,v:Math.round((b.sold-b.paid)*100)/100})).filter(x=>x.v>0).sort((a,b)=>b.v-a.v).slice(0,10);
  if(!ow.length)empty(c,'No customer owes money.');
  else{hbarChart(c,ow,'owed');vtable(c,['Customer','Owed'],ow.map(x=>[x.n,fm(x.v)]))}
  el.append(c);
}
const ecById=id=>st.ecs.find(c=>c.id===id);
function ecPath(id){const out=[];let c=ecById(id),n=0;while(c&&n++<10){out.unshift(c.name);c=c.parent?ecById(c.parent):null}return out.length?out.join(' › '):'Unknown'}
const ecKids=id=>st.ecs.filter(c=>(c.parent||'')===(id||''));
function ecDesc(id){const out=[id],q=[id];while(q.length){const x=q.pop();ecKids(x).forEach(k=>{if(!out.includes(k.id)){out.push(k.id);q.push(k.id)}})}return out}
function ecTree(){const out=[];const walk=(pid,d)=>ecKids(pid).sort((a,b)=>a.name.localeCompare(b.name)).forEach(c=>{out.push({c,d});walk(c.id,d+1)});walk('',0);
  st.ecs.filter(c=>c.parent&&!ecById(c.parent)).forEach(c=>out.push({c,d:0}));return out}
const ecName=ecPath;
function expTab(){
  const sel=$('#excat'),k1=sel.value,fs=$('#exfcat'),k2=fs.value,tr=ecTree();
  sel.innerHTML='<option value="">Choose a category</option>'+tr.filter(x=>!x.c.group).map(x=>'<option value="'+x.c.id+'">'+esc(ecPath(x.c.id))+'</option>').join('');
  if(tr.some(x=>x.c.id===k1&&!x.c.group))sel.value=k1;
  fs.innerHTML='<option value="">All categories</option>'+tr.map(x=>'<option value="'+x.c.id+'">'+'\u00a0\u00a0'.repeat(x.d)+esc(x.c.name)+'</option>').join('');
  if(tr.some(x=>x.c.id===k2))fs.value=k2;
  const f=$('#exfrom').value,t=$('#exto').value,fc=fs.value,fids=fc?ecDesc(fc):null;
  const xs=st.exs.filter(x=>(!f||x.date>=f)&&(!t||x.date<=t)&&(!fids||fids.includes(x.cat))).sort(byNew);
  const tot=xs.reduce((a,x)=>a+num(x.amount),0),m={};xs.forEach(x=>m[x.cat]=(m[x.cat]||0)+num(x.amount));
  const top=Object.keys(m).sort((a,b)=>m[b]-m[a])[0];
  $('#exstats').innerHTML=[[fm(tot),'Total expenses'],[xs.length,'Expenses'],[top?ecName(top):'–','Biggest category']].map(x=>`<div><b>${esc(String(x[0]))}</b><span>${x[1]}</span></div>`).join('');
  const el=$('#excharts');el.innerHTML='';
  const c=vcard('Expenses by category',(f||t)?__(':from to :to',{from:f||__('start'),to:t||__('today')}):__('All records'));
  if(!xs.length)c.append(Object.assign(document.createElement('div'),{className:'empty',textContent:'No expenses in this selection.'}));
  else{
    const it=Object.keys(m).map(k=>({n:ecName(k),v:Math.round(m[k]*100)/100})).sort((a,b)=>b.v-a.v);
    hbarChart(c,it,'spent');vtable(c,['Category','Spent'],it.map(x=>[x.n,fm(x.v)]));
  }
  el.append(c);
  fill($('#listEx'),['Date','Category','Description','Amount'],xs.map(x=>[esc(x.date),esc(ecName(x.cat)),esc(x.note||'–'),fm(x.amount)]),xs.map(x=>'expenses/'+x.id),null,st.edit?i=>{const b=document.createElement('button');b.className='x';b.textContent='Edit';b.onclick=()=>openEx(xs[i]);return b}:null);
  ecList();
}
function ecList(){
  const el=$('#eclist');el.innerHTML='';
  const tr=ecTree();
  if(!tr.length){el.innerHTML='<div class="msg">No categories yet. Add one, for example Feed, Transport or Wages. Mark a category as a placeholder to group others under it.</div>';return}
  const btn=(t,f)=>{const b=document.createElement('button');b.className='x';b.textContent=t;b.onclick=f;return b};
  tr.forEach(({c,d})=>{
    const r=document.createElement('div');r.style.cssText='display:flex;gap:6px;align-items:center;padding:8px 0;border-bottom:1px solid var(--ln);padding-left:'+(d*20)+'px';
    const ids=ecDesc(c.id),used=st.exs.filter(x=>x.cat===c.id),all=st.exs.filter(x=>ids.includes(x.cat)),tot=all.reduce((a,x)=>a+num(x.amount),0),kids=ecKids(c.id);
    const n=document.createElement('span');n.style.flex='1';n.textContent=c.name+(c.group?' (placeholder)':'');if(c.group)n.style.fontWeight='700';
    const m=document.createElement('span');m.style.cssText='color:var(--mu);font-size:.85rem';m.textContent=__(':n expenses · :amount',{n:all.length,amount:fm(tot)});
    r.append(n,m);
    if(st.edit)r.append(btn('Edit',()=>openEc(c)),btn('Remove',e=>{if(used.length)return say('This category has expenses, so it cannot be removed.',1);if(kids.length)return say('This category has sub-categories, so it cannot be removed.',1);del('expcats/'+c.id)(e)}));
    el.append(r);
  });
}
function openEc(c){
  st.ecEd=c?c.id:null;
  const bad=c?ecDesc(c.id):[],opts=ecTree().filter(x=>x.c.group&&!bad.includes(x.c.id));
  $('#ecpar').innerHTML='<option value="">No parent</option>'+opts.map(x=>'<option value="'+x.c.id+'">'+esc(ecPath(x.c.id))+'</option>').join('');
  $('#ecpar').value=c&&c.parent&&opts.some(x=>x.c.id===c.parent)?c.parent:'';
  $('#ecgrp').checked=!!(c&&c.group);
$('#ecttl').textContent=c?'Edit category':'Add category';$('#ecstat').textContent='';$('#ecname').value=c?c.name:'';$('#ecdlg').showModal();$('#ecname').focus()}
['exfcat','exfrom','exto'].forEach(i=>$('#'+i).onchange=expTab);
function openEx(x){
  st.exEd=x||null;
  $('#exttl').textContent=x?'Edit expense':'Add expense';$('#saveEx').textContent=x?'Save changes':'Save expense';
  $('#exstat').textContent='';$('#exdt').value=x?x.date:$('#date').value;
  $('#exdl').hidden=!x;$('#exdtxt').hidden=!!x;$('#exdtxt').textContent=__('Date: :date',{date:$('#date').value});
  $('#excat').value=x?x.cat:$('#excat').value;$('#examt').value=x?x.amount:'';$('#exnote').value=x?(x.note||''):'';
  $('#exdlg').showModal();$('#examt').focus();
}
$('#openEx').onclick=()=>openEx(null);
$('#closeEx').onclick=()=>$('#exdlg').close();
$('#openEc').onclick=()=>openEc(null);
$('#closeEc').onclick=()=>$('#ecdlg').close();
$('#saveEx').onclick=async e=>{
  const cat=$('#excat').value,a=num($('#examt').value);
  if(!cat)return say(st.ecs.length?'Choose the category.':'Add a category first on the Expense categories page.',1);
  if(!$('#exdt').value)return say('Choose the date.',1);
  if(a<=0)return say('Enter the amount.',1);
  if(st.exEd){
    if(!st.db)return say('Saving is not available here.',1);
    e.target.disabled=true;
    try{await st.db.doc('expenses/'+st.exEd.id).update({date:$('#exdt').value,cat,amount:a,note:$('#exnote').value.trim()});$('#exdlg').close();say('Expense updated.')}
    catch(x){say('Could not save. Check your connection and try again.',1)}
    e.target.disabled=false;return;
  }
  const ok=await save('expenses',{date:$('#exdt').value,cat,amount:a,note:$('#exnote').value.trim()},e.target);
  if(!ok)return;
  $('#examt').value='';$('#exnote').value='';$('#exdlg').close();
};
$('#saveEc').onclick=async()=>{
  const n=$('#ecname').value.trim(),ed=st.ecEd,par=$('#ecpar').value,grp=$('#ecgrp').checked;
  if(!n)return say('Enter the category name.',1);
  if(st.ecs.some(x=>x.id!==ed&&(x.parent||'')===par&&x.name.toLowerCase()===n.toLowerCase()))return say('That category already exists under the same parent.',1);
  if(grp&&ed&&st.exs.some(x=>x.cat===ed))return say('This category already has expenses, so it cannot be a placeholder.',1);
  if(!st.db)return say('Saving is not available here.',1);
  const data={name:n,parent:par,group:grp};
  try{
    if(ed)await st.db.doc('expcats/'+ed).update(data);else await st.db.collection('expcats').add({...data,at:Date.now()});
    $('#ecdlg').close();say(ed?'Category updated.':'Category added.');
  }catch(e){say('Could not save. Try again.',1)}
};
// How an animal type's purchase cost is split between carcass, tripe, head and skin (percent).
function allocOf(an){const a=anOf(an);if(a&&a.allocC!=null)return {c:num(a.allocC),t:num(a.allocT),h:num(a.allocH),s:num(a.allocS)};const o=st.settings.find(x=>x.id==='costalloc');return o&&o.c!=null?{c:num(o.c),t:num(o.t),h:num(o.h),s:num(o.s)}:{c:100,t:0,h:0,s:0}}
// Moving weighted-average cost, worked through every stock movement in date order.
// Each sale, write-off and transfer is charged at the average cost in its cold room
// on the day it happened, so later deliveries never change the cost of earlier sales.
function costModel(){
  const L={};
  // Stock is costed per cold room, animal type and item.
  const lay=(cr,an,it)=>{const k=(cr||'')+'|'+an+'|'+it;return L[k]||(L[k]={qty:0,cost:0,last:0})};
  const avgNow=l=>l.qty>1e-9?l.cost/l.qty:l.last;
  const put=(cr,an,it,q,c)=>{const l=lay(cr,an,it);l.qty+=q;l.cost+=c;if(l.qty>1e-9)l.last=l.cost/l.qty};
  const take=(cr,an,it,q)=>{const l=lay(cr,an,it),a=avgNow(l),v=q*a;l.last=a;l.qty-=q;l.cost-=v;if(l.qty<=1e-9)l.cost=Math.min(0,l.qty)*a;return v};
  const gc=s=>{const l=lotOf(s.lot);return l&&num(l.count)?num(l.cost)/num(l.count):0};
  let noCost=0;
  // k: 0 = stock coming in, 1 = transfers, 2 = stock going out (same-day order)
  const ev=[];
  st.crs.forEach(c=>ev.push({d:'',k:0,at:0,f:()=>{put(c.id,AN0,'Carcass',num(c.obC),num(c.obCc));put(c.id,AN0,'Tripe',num(c.obT),num(c.obTc));put(c.id,AN0,'Head',num(c.obH),num(c.obHc));put(c.id,AN0,'Skin',num(c.obS),num(c.obSc))}}));
  st.sl.filter(s=>!s.condemned).forEach(s=>{
    const g=gc(s),an=slAn(s),al=allocOf(an);if(!g)noCost++;
    ev.push({d:s.date||'',k:0,at:num(s.at),f:()=>{put(s.cr,an,'Carcass',num(s.carcassKg),g*al.c/100);put(s.cr,an,'Tripe',num(s.tripeKg),g*al.t/100);put(s.cr,an,'Head',1,g*al.h/100);if(hasSkin(s))put(s.cr,an,'Skin',1,g*al.s/100)}});
  });
  const wo=[],saleCost={};
  st.sadj.forEach(a=>{const q=num(a.qty);
    if(q>0)ev.push({d:a.date||'',k:0,at:num(a.at),f:()=>put(a.cr,recAn(a),a.item,q,num(a.cost))});
    else if(q<0)ev.push({d:a.date||'',k:2,at:num(a.at),f:()=>wo.push({a,v:take(a.cr,recAn(a),a.item,-q)})});
  });
  st.trs.forEach(r=>ev.push({d:r.date||'',k:1,at:num(r.at),f:()=>{const q=num(r.qty),an=recAn(r);put(r.to,an,r.item,q,take(r.from,an,r.item,q))}}));
  st.sales.filter(x=>STOCKED.includes(x.item)).forEach(x=>ev.push({d:x.date||'',k:2,at:num(x.at),f:()=>{saleCost[x.id]=take(x.cr,recAn(x),x.item,num(x.qty))}}));
  ev.sort((a,b)=>a.d<b.d?-1:a.d>b.d?1:a.k-b.k||a.at-b.at).forEach(e=>e.f());
  const avg=(cr,an,it)=>{const x=L[(cr||'')+'|'+an+'|'+it];return x?avgNow(x):0};
  let stockVal=0;Object.keys(L).forEach(k=>{const x=L[k];if(x.qty>1e-9)stockVal+=x.cost});
  return {L,avg,gc,noCost,lay,wo,saleCost,stockVal};
}
function pnlCalc(f,t){
  const M=costModel(),inR=d=>d&&(!f||d>=f)&&(!t||d<=t);
  const rev={},cogs={};let revT=0,cogsT=0,cash=0,adjC=0,adjD=0;
  const sa=st.sales.filter(x=>inR(x.date));
  sa.forEach(x=>{
    const k=recAn(x)+'|'+x.item;
    rev[k]=(rev[k]||0)+num(x.total);revT+=num(x.total);cash+=num(x.paid);
    if(STOCKED.includes(x.item)){const c=M.saleCost[x.id]||0;cogs[k]=(cogs[k]||0)+c;cogsT+=c}
    // Animals sold alive cost what was paid for them (delivery total ÷ animals in the delivery).
    if(x.item==='Live'){const c=M.gc({lot:x.lot})*(x.idxs||[]).length;cogs[k]=(cogs[k]||0)+c;cogsT+=c}
  });
  st.pays.filter(x=>inR(x.date)).forEach(x=>cash+=num(x.amount));
  adjsOk().filter(a=>inR(a.date)).forEach(a=>{if(a.type==='debit')adjD+=num(a.amount);else adjC+=num(a.amount)});
  revT+=adjD-adjC;
  const cond=st.sl.filter(s=>s.condemned&&inR(s.date)),condCost=cond.reduce((a,s)=>a+M.gc(s),0);
  const woL=M.wo.filter(w=>inR(w.a.date)),woT=woL.reduce((s,w)=>s+w.v,0);
  const exp={};let expT=0;
  st.exs.filter(x=>inR(x.date)).forEach(x=>{const k=ecPath(x.cat);exp[k]=(exp[k]||0)+num(x.amount);expT+=num(x.amount)});
  st.fees.filter(x=>inR(x.date)).forEach(x=>{const k=__('Slaughter fees')+' › '+feeLab(x.kind);exp[k]=(exp[k]||0)+num(x.amount);expT+=num(x.amount)});
  // stock on hand value (all time)
  const stockVal=M.stockVal;
  const bought=st.lots.filter(l=>inR(l.date)).reduce((a,l)=>a+num(l.cost),0);
  return {adjC,adjD,M,rev,revT,cogs,cogsT,gp:revT-cogsT,cond:cond.length,condCost,exp,expT,woT,woN:woL.length,net:revT-cogsT-condCost-woT-expT,cash,stockVal,bought};
}
function pnlTab(){
  if($('#pnl').hidden)return;
  $('#alinfo').innerHTML='<table><tr><th>Animal type</th><th>Carcass</th><th>Tripe (Matumbo)</th><th>Head</th><th>Skin</th></tr>'+anList().map(a=>{const x=allocOf(a.id);return '<tr><td>'+esc(a.name)+'</td><td>'+fm(x.c)+'%</td><td>'+fm(x.t)+'%</td><td>'+fm(x.h)+'%</td><td>'+fm(x.s)+'%</td></tr>'}).join('')+'</table>';
  // "goat|Carcass" → "Goat carcass"
  const pk=k=>{const i=k.indexOf('|');return pil({animal:k.slice(0,i),item:k.slice(i+1)})},byLab=(a,b)=>pk(a).localeCompare(pk(b));
  const f=$('#pnfrom').value,t=$('#pnto').value,P=pnlCalc(f,t);
  // Animals slaughtered in the period and not condemned, and animals sold alive in the period.
  const inP=d=>(!f||d>=f)&&(!t||d<=t);
  const nOk=st.sl.filter(s=>!s.condemned&&inP(s.date)).length+st.sales.filter(x=>x.item==='Live'&&inP(x.date)).reduce((a,x)=>a+(x.idxs||[]).length,0);
  $('#pnstats').innerHTML=[[fm(P.revT),'Sales'],[fm(P.gp),'Gross profit'],[nOk?fm(P.gp/nOk):'–','Gross profit per animal'],[fm(P.net),'Net profit'],[P.revT?Math.round(P.net/P.revT*1000)/10+'%':'–','Net margin']].map(x=>`<div><b>${x[0]}</b><span>${x[1]}</span></div>`).join('');
  const tb=$('#pntab');tb.innerHTML='';
  const row=(label,val,o)=>{o=o||{};const tr=document.createElement('tr'),a=document.createElement('td'),b=document.createElement('td');a.textContent=label;b.textContent=val===''?'':fm(val);b.style.textAlign='right';
    a.style.paddingLeft=(o.ind||0)*18+8+'px';if(o.b){a.style.fontWeight=b.style.fontWeight='700';tr.style.borderTop='1px solid var(--ln)'}if(o.h){a.style.cssText+=';font-weight:700;color:var(--mu);font-size:.8rem;text-transform:uppercase;padding-top:14px'}
    tr.append(a,b);tb.append(tr)};
  row('Sales','',{h:1});
  Object.keys(P.rev).sort(byLab).forEach(k=>row(pk(k),P.rev[k],{ind:1}));
  if(P.adjD)row('Debit adjustments',P.adjD,{ind:1});
  if(P.adjC)row('Credit adjustments',-P.adjC,{ind:1});
  row('Total sales',P.revT,{b:1});
  row('Cost of sales (animal cost charged to products sold)','',{h:1});
  Object.keys(P.cogs).sort(byLab).forEach(k=>row(pk(k),-P.cogs[k],{ind:1}));
  row('Total cost of sales',-P.cogsT,{b:1});
  row('Gross profit',P.gp,{b:1});
  row('Other costs','',{h:1});
  row(__('Condemned animals written off (:n)',{n:P.cond}),-P.condCost,{ind:1});
  if(P.woN)row(__('Cold room stock written off (:n adjustments)',{n:P.woN}),-P.woT,{ind:1});
  row('Expenses','',{h:1});
  Object.keys(P.exp).sort().forEach(k=>row(k,-P.exp[k],{ind:1}));
  row('Total expenses',-P.expT,{b:1});
  row('Net profit',P.net,{b:1});
  $('#pnnote').textContent=__('Cash received in this period: :cash. Animals bought in this period (not charged until sold): :bought. Value of stock on hand now: :stock.',{cash:fm(P.cash),bought:fm(P.bought),stock:fm(P.stockVal)});
  const ck=[];
  if(P.M.noCost)ck.push(__(':n slaughtered animal(s) belong to deliveries with no cost recorded, so their cost is 0.',{n:P.M.noCost}));
  st.crs.forEach(c=>{if((num(c.obC)||num(c.obT)||num(c.obH)||num(c.obS))&&!(num(c.obCc)||num(c.obTc)||num(c.obHc)||num(c.obSc)))ck.push(__('Cold room :room has opening stock but no opening cost.',{room:c.name}));if(c.obCc==null)ck.push(__('Cold room :room has no opening cost entered yet (edit it).',{room:c.name}))});
  if(st.sales.some(x=>STOCKED.includes(x.item)&&!crOfId(x.cr)))ck.push('Some sales are not linked to a cold room, so no cost is charged for them.');
  anList().forEach(a=>{const x=allocOf(a.id);if(Math.abs(x.c+x.t+x.h+x.s-100)>0.01)ck.push(__('The cost split for :animal does not add up to 100%.',{animal:anName(a.id)}))});
  const sk=st.sales.filter(x=>x.item==='Other').length;if(sk)ck.push(__(':n sale(s) of Other have no cost charged (no stock is tracked for them).',{n:sk}));
  const el=$('#pnchk');el.innerHTML='';
  if(!ck.length)el.innerHTML='<div class="msg">No problems found.</div>';
  ck.forEach(x=>{const d=document.createElement('div');d.className='msg warn';d.textContent=x;el.append(d)});
}
const crOfId=id=>st.crs.find(c=>c.id===id);
// ---- translations (administrators) ----
// Each row: key (English text), original (built-in translation, or the English for English), value (an administrator's change).
st.tx={lang:null,rows:[],cur:null};
// Text in this list is shown as it is: the page translator must not translate it.
const raw=t=>'<span data-no-i18n>'+esc(t)+'</span>';
const txShown=r=>r.value!=null?r.value:r.original;
function txTab(){
  const s=$('#txlang');
  if(!s.options.length){const L=(window.BUTCHERY||{}).locales||{};s.innerHTML=Object.entries(L).map(([c,n])=>'<option value="'+c+'">'+esc(n)+'</option>').join('');s.value=Object.keys(L).find(c=>c!=='en')||'en'}
  txLoad();
}
async function txLoad(){
  const l=$('#txlang').value;st.tx.lang=l;st.tx.rows=[];$('#txlist').innerHTML='';$('#txstats').textContent=__('Loading…');
  try{st.tx.rows=await window.butcheryApi('GET','/api/translations/'+l)}catch(x){$('#txstats').textContent=x.message;return}
  if(st.tx.lang===l)txDraw();
}
function txDraw(){
  const q=$('#txq').value.trim().toLowerCase(),show=$('#txshow').value,en=st.tx.lang==='en';
  const rows=st.tx.rows.filter(r=>(!q||r.key.toLowerCase().includes(q)||String(txShown(r)||'').toLowerCase().includes(q))
    &&(!show||(show==='changed'?r.value!=null:r.original==null&&r.value==null)));
  $('#txstats').textContent=__(':n texts shown · :c changed in this language',{n:rows.length,c:st.tx.rows.filter(r=>r.value!=null).length});
  fill($('#txlist'),[en?'Original English':'English',en?'Shown as':'Translation','Status'],
    rows.map(r=>[raw(r.key),txShown(r)!=null?raw(txShown(r)):'<i>–</i>',r.value!=null?__('Changed'):r.original!=null?__('Original'):'<b>'+esc(__('Not translated'))+'</b>']),
    null,null,i=>mkb(__('Edit'),()=>txOpen(rows[i])));
}
$('#txlang').onchange=()=>{st.pg={};txLoad()};
$('#txshow').onchange=$('#txq').oninput=()=>{st.pg={};txDraw()};
function txOpen(r){
  st.tx.cur=r;$('#txstat').textContent='';
  $('#txen').textContent=r.key;$('#txorig').textContent=r.original!=null?r.original:__('Not translated');
  $('#txval').value=txShown(r)||'';
  const ph=[...new Set(r.key.match(/:[a-z]+/g)||[])];
  $('#txph').textContent=ph.length?__('Keep these exactly as they are, they are filled in by the app: :list',{list:ph.join(' ')}):'';
  $('#resetTx').hidden=r.value==null;
  $('#txdlg').showModal();$('#txval').focus();
}
$('#closeTx').onclick=()=>$('#txdlg').close();
$('#saveTx').onclick=async e=>{
  const r=st.tx.cur,v=$('#txval').value.trim();if(!r)return;
  if(!v)return say('Enter the new wording.',1);
  e.target.disabled=true;
  try{await window.butcheryApi('PUT','/api/translations/'+st.tx.lang,{key:r.key,value:v});r.value=v;$('#txdlg').close();txDraw();say('Translation saved. It shows when a page is opened again.')}
  catch(x){say(x.message||'Could not save. Try again.',1)}
  e.target.disabled=false;
};
$('#resetTx').onclick=async e=>{
  const r=st.tx.cur;if(!r)return;
  e.target.disabled=true;
  try{await window.butcheryApi('POST','/api/translations/'+st.tx.lang+'/reset',{key:r.key});r.value=null;$('#txdlg').close();txDraw();say('Back to the original wording.')}
  catch(x){say(x.message||'Could not save. Try again.',1)}
  e.target.disabled=false;
};
// ---- settings: name, description and logo (administrators) ----
function setMsg(t,w){const e=$('#setstat');e.textContent=__(t);e.className='msg'+(w?' warn':'')}
function setPrev(src){const p=$('#setprev');p.textContent='';if(src){const i=document.createElement('img');i.src=src;i.alt='';p.append(i)}else p.textContent='🐐'}
const RSN_DIRS={out:'Removing stock',in:'Adding stock',both:'Removing or adding stock'};
/** The Adjustment reasons page: the reasons, narrowed by the search and filters. */
function rsnTab(){
  const el=$('#rsnlist');if(!el)return;
  const q=$('#rsnq').value.trim().toLowerCase(),dir=$('#rsnfdir').value,det=$('#rsnfdet').value;
  const all=rsnList(),rows=all.filter(r=>(!q||String(r.name).toLowerCase().includes(q)||String(__(r.name)).toLowerCase().includes(q))
    &&(!dir||(r.dir||'both')===dir)&&(!det||(det==='req')===!!r.detail));
  $('#rsnstats').textContent=__(':n of :total reasons shown.',{n:rows.length,total:all.length});
  fill(el,['Reason','Offered when','Details','Position'],
    rows.map(r=>[esc(__(r.name)),__(RSN_DIRS[r.dir]||RSN_DIRS.both),r.detail?__('Must be entered'):__('Optional'),num(r.pos)]),
    rows.map(r=>'adjreasons/'+r.id),null,i=>mkb('Edit',()=>openRsn(rows[i])));
}
function openRsn(r){
  st.rsnEd=r?r.id:null;
  $('#rsnttl').textContent=r?'Edit reason':'Add reason';$('#rsnstat').textContent='';$('#rsnstat').className='msg';
  $('#rsnname').value=r?r.name:'';$('#rsndir').value=r?(r.dir||'both'):'out';$('#rsndetail').checked=!!(r&&r.detail);
  $('#rsnpos').value=r?num(r.pos):st.rsns.reduce((m,x)=>Math.max(m,num(x.pos)),0)+1;
  $('#rsndlg').showModal();$('#rsnname').focus();
}
$('#openRsn').onclick=()=>openRsn(null);
$('#rsnq').oninput=$('#rsnfdir').onchange=$('#rsnfdet').onchange=()=>{st.pg={};rsnTab()};
$('#closeRsn').onclick=()=>$('#rsndlg').close();
$('#saveRsn').onclick=async e=>{
  const m=t=>{$('#rsnstat').textContent=__(t);$('#rsnstat').className='msg warn'};
  const name=$('#rsnname').value.trim(),ed=st.rsnEd;
  if(!name)return m('Enter the reason.');
  if(st.rsns.some(x=>x.id!==ed&&String(x.name).toLowerCase()===name.toLowerCase()))return m('That reason is already in the list.');
  if(!st.db)return m('Saving is not available here.');
  const data={name,dir:$('#rsndir').value,detail:$('#rsndetail').checked,pos:Math.max(0,Math.round(num($('#rsnpos').value)))};
  e.target.disabled=true;
  try{
    if(ed)await st.db.doc('adjreasons/'+ed).update(data);else await st.db.collection('adjreasons').add({...data,at:Date.now()});
    $('#rsndlg').close();say(ed?'Reason updated.':'Reason added.');
  }catch(x){m('Could not save. Try again.')}
  e.target.disabled=false;
};
function setTab(){
  const b=(window.BUTCHERY||{}).brand||{},c=b.custom||{};
  $('#setname').value=c.name||'';$('#setdesc').value=c.description||'';$('#setfile').value='';$('#setnologo').checked=false;
  $('#setnologo').parentElement.hidden=!b.hasLogo;
  $('#settarget').value=profitTarget()||'';$('#tgstat').textContent='';
  $('#setrestock').value=restockWarnDays();$('#rwstat').textContent='';
  setPrev(b.hasLogo?'/brand/logo?v='+b.version:null);setMsg('');
}
$('#saveTarget').onclick=async e=>{
  const v=$('#settarget').value.trim(),amount=num(v),m=(t,w)=>{$('#tgstat').textContent=__(t);$('#tgstat').className='msg'+(w?' warn':'')};
  if(v!==''&&!(Number(v)>=0))return m('Enter 0 or more.',1);
  if(!st.db)return m('Saving is not available. Check your connection and sign in again.',1);
  e.target.disabled=true;
  try{await st.db.doc('settings/profittarget').set({amount,at:Date.now()});m(amount?'Target saved.':'Target removed.')}
  catch(x){m('Could not save. Try again.',1)}
  e.target.disabled=false;
};
/** The password that last opened an M-Pesa statement (kept by the server when an upload works), or the usual one. */
const mpesaPassword=()=>{const s=st.settings.find(x=>x.id==='mpesa');return s&&s.password?String(s.password):'690571'};
$('#saveRestock').onclick=async e=>{
  const v=$('#setrestock').value.trim(),m=(t,w)=>{$('#rwstat').textContent=__(t);$('#rwstat').className='msg'+(w?' warn':'')};
  if(!/^\d+$/.test(v))return m('Enter a whole number of days, 0 or more.',1);
  if(!st.db)return m('Saving is not available. Check your connection and sign in again.',1);
  e.target.disabled=true;
  try{await st.db.doc('settings/restockwarn').set({days:Number(v),at:Date.now()});m(Number(v)?'Restock warning saved.':'Restock warning turned off.')}
  catch(x){m('Could not save. Try again.',1)}
  e.target.disabled=false;
};
$('#setfile').onchange=()=>{const f=$('#setfile').files[0];if(!f)return setTab();
  if(f.size>512*1024){$('#setfile').value='';return setMsg('The logo must be 512 KB or smaller.',1)}
  $('#setnologo').checked=false;setPrev(URL.createObjectURL(f));setMsg('')};
$('#setnologo').onchange=()=>{const b=(window.BUTCHERY||{}).brand||{};$('#setfile').value='';setPrev($('#setnologo').checked||!b.hasLogo?null:'/brand/logo?v='+b.version)};
$('#saveSet').onclick=async e=>{
  const fd=new FormData();fd.append('name',$('#setname').value.trim());fd.append('description',$('#setdesc').value.trim());
  const f=$('#setfile').files[0];if(f)fd.append('logo',f);if($('#setnologo').checked)fd.append('removeLogo','1');
  e.target.disabled=true;setMsg('Saving…');
  try{
    const r=await fetch('/api/branding',{method:'POST',credentials:'same-origin',headers:{'Accept':'application/json','X-CSRF-TOKEN':(window.BUTCHERY||{}).csrf||''},body:fd});
    const j=await r.json().catch(()=>({}));
    if(!r.ok){setMsg((j.errors&&Object.values(j.errors)[0][0])||j.message||'Could not save. Try again.',1);e.target.disabled=false;return}
    setMsg('Settings saved.');location.reload();
  }catch(x){setMsg('Could not save. Check your connection and try again.',1);e.target.disabled=false}
};
// ---- M-Pesa: transactions uploaded from M-Pesa statements (Payments page rights) ----
st.mp={rows:[],key:null,payer:null,ins:null,view:'ins'};
/** The day six months before today: where the M-Pesa page's dates start. */
function mpSixMonthsAgo(){const n=new Date(),d=new Date(n.getFullYear(),n.getMonth()-6,1);d.setDate(Math.min(n.getDate(),new Date(d.getFullYear(),d.getMonth()+1,0).getDate()));return d.getFullYear()+'-'+String(d.getMonth()+1).padStart(2,'0')+'-'+String(d.getDate()).padStart(2,'0')}
function mpTab(){
  if(!$('#mpfrom').value&&!$('#mpto').value){$('#mpfrom').value=mpSixMonthsAgo();$('#mpto').value=today()}
  $('#mpup').hidden=perm('paysec')!=='add';
  if(!$('#mppass').value)$('#mppass').value=mpesaPassword();
  $('#crSub').textContent=$('#mpview').selectedOptions[0].textContent;
  mpLoad();
}
async function mpLoad(){
  if($('#mpview').value==='ins')return mpInsLoad();
  const f=$('#mpfrom').value,t=$('#mpto').value,key=f+'|'+t;st.mp.key=key;
  $('#mplist').innerHTML='<div class="msg">'+esc(__('Loading…'))+'</div>';
  let rows;
  try{rows=await window.butcheryApi('GET','/api/mpesa?'+new URLSearchParams({from:f,to:t}))}
  catch(x){if(st.mp.key===key)$('#mplist').innerHTML='<div class="msg warn">'+esc(x.message||__('Could not load records.'))+'</div>';return}
  if(st.mp.key!==key)return;
  st.mp.rows=rows||[];mpDraw();
}
const mpHas=(vals,q)=>!q||vals.some(v=>String(v||'').toLowerCase().includes(q));
/** Payments received (paid in), totalled for each person who paid: their phone (partly hidden by M-Pesa) and name. */
function mpPayers(){
  const m=new Map();
  st.mp.rows.forEach(r=>{if(!(num(r.paidIn)>0))return;const p=r.payer||{},k=p.key||'';
    if(!m.has(k))m.set(k,{key:k,name:p.name||'',phone:p.phone||'',n:0,total:0,last:'',rows:[]});
    const g=m.get(k);g.n++;g.total+=num(r.paidIn);g.rows.push(r);if(String(r.completionTime||'')>g.last)g.last=String(r.completionTime||'')});
  return [...m.values()].sort((a,b)=>b.total-a.total||a.name.localeCompare(b.name));
}
/** The daily M-Pesa line on the M-Pesa page, for the page's dates: just below the figures of the view shown. */
function mpLine(){
  const old=$('#mpline');if(old)old.remove();
  if($('#mpesa').hidden)return;
  const after=$('#mpview').value==='ins'?$('#mpinstop'):$('#mpstats');if(!after)return;
  const box=document.createElement('div');box.className='charts mpline';box.id='mpline';
  box.append(mpDailyCard($('#mpfrom').value,$('#mpto').value,st.mpDailyPage,mpLine));
  after.after(box);
}
function mpDraw(){mpDrawView();mpLine()}
function mpDrawView(){
  const q=$('#mpq').value.trim().toLowerCase(),view=$('#mpview').value;
  $('#mpins').hidden=view!=='ins';$('#mplist').hidden=view==='ins';$('#mpstats').hidden=view==='ins';$('#mpql').hidden=view==='ins';
  if(view==='ins'){$('#mppayer').hidden=true;return mpInsDraw()}
  if(view==='payer'&&!st.mp.payer){
    $('#mppayer').hidden=true;
    const ps=mpPayers().filter(g=>mpHas([g.name,g.phone],q)),tot=ps.reduce((a,g)=>a+g.total,0),cnt=ps.reduce((a,g)=>a+g.n,0);
    $('#mpstats').innerHTML=[[ps.length,__('Payers')],[cnt,__('Payments')],[fm(tot),__('Paid in')],[fm(ps.length?tot/ps.length:0),__('Average per payer')]]
      .map(x=>`<div><b>${x[0]}</b><span>${esc(x[1])}</span></div>`).join('');
    fill($('#mplist'),['Payer','Phone or till','Payments','Total paid in','Last payment'],
      ps.map(g=>[esc(g.name||'–'),esc(g.phone||'–'),g.n,'<b>'+fm(g.total)+'</b>',esc(g.last||'–')]),
      null,null,i=>mkb(__('Payments'),()=>{st.mp.payer=ps[i].key;st.pg={};mpDraw();window.scrollTo(0,0)}));
    return;
  }
  const one=view==='payer'?mpPayers().find(g=>g.key===st.mp.payer):null;
  if(view==='payer'&&!one){st.mp.payer=null;return mpDraw()}
  $('#mppayer').hidden=!one;if(one)$('#mppname').textContent=(one.name||'–')+(one.phone?' · '+one.phone:'');
  const rows=(one?one.rows:st.mp.rows).filter(r=>mpHas([r.receiptNo,r.details,r.transactionStatus,r.transactionType,(r.payer||{}).name,(r.payer||{}).phone],q));
  const inn=rows.reduce((a,r)=>a+num(r.paidIn),0),out=rows.reduce((a,r)=>a+num(r.withdrawn),0);
  $('#mpstats').innerHTML=[[rows.length,__('Transactions')],[fm(inn),__('Paid in')],[fm(out),__('Withdrawn')],[fm(inn-out),__('Paid in less withdrawn')]]
    .map(x=>`<div><b>${x[0]}</b><span>${esc(x[1])}</span></div>`).join('');
  fill($('#mplist'),['Receipt No.','Completion Time','Details','Transaction Status','Paid In','Withdrawn','Transaction Type'],
    rows.map(r=>[esc(r.receiptNo),esc(r.completionTime||'–'),esc(r.details||'–'),esc(r.transactionStatus||'–'),r.paidIn?fm(r.paidIn):'–',r.withdrawn?fm(r.withdrawn):'–',esc(r.transactionType||'–')]));
}
$('#mpfrom').onchange=$('#mpto').onchange=()=>{st.pg={};mpLine();mpLoad()};
$('#mpq').oninput=()=>{st.pg={};mpDraw()};
$('#mpview').onchange=()=>{const w=st.mp.view,v=$('#mpview').value;st.mp.view=v;$('#crSub').textContent=$('#mpview').selectedOptions[0].textContent;st.mp.payer=null;st.pg={};if(v==='ins'||w==='ins')mpLoad();else mpDraw()};
$('#mpback').onclick=()=>{st.mp.payer=null;st.pg={};mpDraw()};
// ---- M-Pesa customer insights: who buys, how often, when and how much ----
async function mpInsLoad(){
  const f=$('#mpfrom').value,t=$('#mpto').value,key='ins|'+f+'|'+t;st.mp.key=key;
  $('#mpins').hidden=false;$('#mplist').hidden=true;$('#mpstats').hidden=true;$('#mpql').hidden=true;$('#mppayer').hidden=true;
  $('#mpins').innerHTML='<div class="msg">'+esc(__('Loading…'))+'</div>';
  let d;
  try{d=await window.butcheryApi('GET','/api/mpesa/insights?'+new URLSearchParams(Object.fromEntries([['from',f],['to',t]].filter(x=>x[1]))))}
  catch(x){if(st.mp.key===key)$('#mpins').innerHTML='<div class="msg warn">'+esc(x.message||__('Could not load records.'))+'</div>';return}
  if(st.mp.key!==key)return;
  st.mp.ins=d;mpInsDraw();mpLine();
}
const pct=v=>Math.round(num(v)*100)+'%';
const f0=v=>num(v).toLocaleString(undefined,{maximumFractionDigits:0});
function mpInsDraw(){
  const d=st.mp.ins,el=$('#mpins');if(!d)return;
  const S=d.summary,per=__(':from to :to',{from:d.from,to:d.to});
  el.innerHTML='';
  if(!S.payments){el.innerHTML='<div class="msg">'+esc(__('No M-Pesa payments in this period. Upload statements or choose other dates.'))+'</div>';return}
  const tiles=document.createElement('div');tiles.className='stats';
  tiles.innerHTML=[
    [S.customers,__('Customers who paid')],[S.newCustomers,__('New customers (first payment ever)')],
    [S.visits,__('Customer visits (days a customer paid)')],[num(S.visitsPerCustomer).toFixed(1),__('Visits per customer')],
    [fm(S.takings),__('Received by M-Pesa')],[f0(S.averagePayment)+' · '+f0(S.medianPayment),__('Average · typical (median) payment')],
    [f0(S.spendPerVisit),__('Spent per customer visit')],[pct(S.customers?S.returningCustomers/S.customers:0),__('Customers who came back (2 or more visits)')],
    [S.regulars,__('Regulars (3 or more visits)')],[f0(S.regularSpendPerVisit),__('Regulars spend per visit')],
    [pct(S.regularShareOfTakings),__('Share of customer takings from regulars')],
  ].map(x=>`<div><b>${esc(x[0])}</b><span>${esc(x[1])}</span></div>`).join('');
  el.append(tiles);
  tiles.id='mpinstop';
  if(S.otherPayments){const m=document.createElement('div');m.className='msg';m.id='mpinstop';tiles.removeAttribute('id');m.textContent=__('Payments with no customer phone, such as Bonga points: :n (:amount). They count in the takings but not as customers.',{n:S.otherPayments,amount:fm(S.otherTakings)});el.append(m)}
  const g=document.createElement('div');g.className='charts';el.append(g);
  // Customer visits over time: new customers and all visits.
  const bk=buckets(d.from,d.to,d.daily.map(x=>x.date)),agg=f=>bk.keys.map(k=>d.daily.filter(x=>bk.keyOf(x.date)===k).reduce((a,x)=>a+num(x[f]),0));
  const visits=agg('customers'),fresh=agg('new'),pays=agg('payments'),amt=agg('amount');
  let c=vcard('Customers coming in',__(bk.weekly?':period · by week':':period · by day',{period:per}),[['Customer visits','var(--v1)'],['New customers','var(--v2)']]);
  lineChart(c,bk.keys,[{n:__('visits'),v:visits,c:'var(--v1)'},{n:__('new'),v:fresh,c:'var(--v2)'}],bk.lab);
  vtable(c,[bk.weekly?'Week of':'Date','Customer visits','New customers','Payments','Received'],bk.keys.map((k,i)=>[k,visits[i],fresh[i],pays[i],fm(amt[i])]));
  g.append(c);
  c=vcard('Money received by M-Pesa',__(bk.weekly?':period · by week':':period · by day',{period:per}));
  colChart(c,bk.keys,amt,bk.lab,__('received'));
  vtable(c,[bk.weekly?'Week of':'Date','Received','Payments','Average payment'],bk.keys.map((k,i)=>[k,fm(amt[i]),pays[i],pays[i]?f0(amt[i]/pays[i]):'–']));
  g.append(c);
  // Busy hours and days.
  const hrs=d.hours.filter(h=>h.payments>0||(h.hour>=6&&h.hour<=21)),hk=hrs.map(h=>String(h.hour).padStart(2,'0'));
  const hl=k=>__(':from:00 to :to:00',{from:k,to:String(Number(k)+1).padStart(2,'0')});
  c=vcard('Busiest hours',per+' · '+__('payments in each hour of the day'));
  colChart(c,hk,hrs.map(h=>h.payments),hl,__('payments'),k=>k);
  vtable(c,['Hour','Payments','Received','Average payment'],hrs.map((h,i)=>[hl(hk[i]),h.payments,fm(h.amount),h.payments?f0(h.amount/h.payments):'–']));
  g.append(c);
  const wd=d.weekdays,wk=wd.map(w=>__(w.day));
  c=vcard('Busiest days of the week',per+' · '+__('average payments on one such day'));
  colChart(c,wk,wd.map(w=>Math.round(w.paymentsPerDay*10)/10),k=>k,__('payments a day'),k=>k);
  vtable(c,['Day','Days in period','Payments a day','Received a day','Average payment'],wd.map((w,i)=>[wk[i],w.days,num(w.paymentsPerDay).toFixed(1),fm(w.amountPerDay),w.payments?f0(w.amount/w.payments):'–']));
  g.append(c);
  // How often customers come, and what they spend.
  c=vcard('How often customers come',per+' · '+__('customers by number of visits'));
  hbarChart(c,d.frequency.map(b=>({n:__(b.band),v:b.customers})),__('customers'));
  vtable(c,['Visits','Customers','Share of customers','Received','Share of takings','Spent per visit','Spent per customer'],d.frequency.map(b=>[__(b.band),b.customers,pct(b.shareOfCustomers),fm(b.takings),pct(b.shareOfTakings),b.customers?f0(b.spendPerVisit):'–',b.customers?f0(b.spendPerCustomer):'–']));
  g.append(c);
  c=vcard('Spent per visit by how often customers come',per+' · '+__('average amount for one visit'));
  hbarChart(c,d.frequency.map(b=>({n:__(b.band),v:Math.round(num(b.spendPerVisit))})),__('a visit'));
  vtable(c,['Visits','Spent per visit','Spent per customer'],d.frequency.map(b=>[__(b.band),b.customers?f0(b.spendPerVisit):'–',b.customers?f0(b.spendPerCustomer):'–']));
  g.append(c);
  // Payment sizes and how customers pay.
  c=vcard('Payment sizes',per+' · '+__('number of payments of each size'));
  hbarChart(c,d.sizes.map(b=>({n:__(b.band),v:b.payments})),__('payments'));
  vtable(c,['Amount','Payments','Received'],d.sizes.map(b=>[__(b.band),b.payments,fm(b.amount)]));
  g.append(c);
  c=vcard('How customers pay',per+' · '+__('M-Pesa transaction type, amount received'));
  hbarChart(c,d.channels.map(x=>({n:x.type,v:Math.round(num(x.amount))})),__('received'),{labelWidth:230});
  vtable(c,['Transaction type','Payments','Received','Average payment'],d.channels.map(x=>[x.type,x.payments,fm(x.amount),f0(x.amount/Math.max(1,x.payments))]));
  g.append(c);
  // Regular customers and those who stopped coming.
  const gap=v=>v==null?'–':__(':n days',{n:num(v).toFixed(1)});
  const h1=document.createElement('h2');h1.textContent=__('Customers who come most often');el.append(h1);
  const m1=document.createElement('div');m1.className='msg';m1.textContent=__('Ranked by visits in this period. The usual gap is the average number of days between their visits, over all statements uploaded.');el.append(m1);
  const r1=document.createElement('div');r1.className='wrap';r1.id='mpreg';el.append(r1);
  fill(r1,['Customer','Phone or till','Visits','Payments','Total spent','Spent per visit','Usual gap','First seen','Last visit'],
    d.regulars.map(r=>[esc(r.name),esc(r.phone),r.visits,r.payments,'<b>'+fm(r.total)+'</b>',f0(r.spendPerVisit),gap(r.usualGap),esc(r.firstVisit),esc(r.lastVisit)]));
  const h2=document.createElement('h2');h2.textContent=__('Regulars who have stopped coming');el.append(h2);
  const m2=document.createElement('div');m2.className='msg';m2.textContent=__('Customers with 3 or more visits who have now been away for at least a week and more than twice their usual gap.');el.append(m2);
  const r2=document.createElement('div');r2.className='wrap';r2.id='mplapse';el.append(r2);
  fill(r2,['Customer','Phone or till','Visits','Usual gap','Last visit','Days away'],
    d.lapsed.map(r=>[esc(r.name),esc(r.phone),r.visits,gap(r.usualGap),esc(r.lastVisit),'<b>'+r.daysSinceLast+'</b>']));
}
$('#mpsend').onclick=async e=>{
  const m=(t,w)=>{$('#mpstat').textContent=t;$('#mpstat').className='msg'+(w?' warn':'')};
  const f=$('#mpfile').files[0];
  if(!f)return m(__('Choose the M-Pesa statement first.'),1);
  const fd=new FormData();fd.append('file',f);fd.append('password',$('#mppass').value.trim());
  e.target.disabled=true;m(__('Uploading…'));
  try{
    const r=await fetch('/api/mpesa/upload',{method:'POST',credentials:'same-origin',headers:{'Accept':'application/json','X-CSRF-TOKEN':(window.BUTCHERY||{}).csrf||''},body:fd});
    if(r.status===401||r.status===419){location.href='/login';return}
    const j=await r.json().catch(()=>({}));
    if(!r.ok)m((j.errors&&Object.values(j.errors)[0][0])||j.message||__('Could not upload. Try again.'),1);
    else{m(__(':found transactions found: :added added, :skipped already saved.',{found:j.found,added:j.added,skipped:j.skipped}));st.mpDaily.at=0;st.mpDailyPage.at=0;$('#mpfile').value='';st.pg={};mpLoad()}
  }catch(x){m(__('Could not upload. Check your connection and try again.'),1)}
  e.target.disabled=false;
};
// ---- slaughter fees ----
const slOf=id=>st.sl.find(s=>s.id===id);
function feeTab(){
  const el=$('#pvlist');if(!el)return;
  const can=perm('exps')==='add';
  $('#openPv').hidden=!can;
  const owed={},paid={};st.fees.forEach(f=>{if(!f.provider)return;(f.payment?paid:owed)[f.provider]=((f.payment?paid:owed)[f.provider]||0)+num(f.amount)});
  const tot=Object.values(owed).reduce((a,b)=>a+b,0),unassigned=st.fees.filter(f=>!f.provider&&!f.payment);
  const f0=$('#ffrom').value,t0=$('#fto').value,inR=d=>(!f0||d>=f0)&&(!t0||d<=t0);
  $('#fstats').innerHTML=[[fm(tot),__('Owed to providers')],[st.fees.filter(f=>!f.payment).length,__('Unpaid fees')],[fm(st.fps.filter(p=>inR(p.date)).reduce((a,p)=>a+num(p.amount),0)),__('Paid in this period')]]
    .map(x=>`<div><b>${x[0]}</b><span>${esc(x[1])}</span></div>`).join('');
  const pvs=st.pvs.slice().sort((a,b)=>(FEEK.findIndex(k=>k[0]===a.role)-FEEK.findIndex(k=>k[0]===b.role))||a.name.localeCompare(b.name));
  fill(el,['Name','Paid as','Phone','Owed','Paid so far','Status'],pvs.map(p=>[esc(p.name),esc(feeLab(p.role)),esc(p.phone||'–'),'<b>'+fm(owed[p.id]||0)+'</b>',fm(paid[p.id]||0),p.active?__('Active'):__('Switched off')]),
    pvs.map(p=>'providers/'+p.id),null,i=>{const p=pvs[i],w=document.createElement('span');w.style.cssText='display:inline-flex;gap:6px';if(can&&owed[p.id])w.append(mkb(__('Pay'),()=>openFp(p)));if(st.edit)w.append(mkb(__('Edit'),()=>openPv(p)));return w});
  if(unassigned.length){const m=document.createElement('div');m.className='msg warn';m.textContent=__(':n unpaid fees have no provider. Choose the providers by editing those slaughter entries.',{n:unassigned.length});el.append(m)}
  const ps=$('#fprov'),kp=ps.value;ps.innerHTML='<option value="">'+esc(__('All providers'))+'</option>'+pvs.map(p=>'<option value="'+p.id+'">'+esc(p.name)+'</option>').join('');if(pvs.some(p=>p.id===kp))ps.value=kp;
  const fs=$('#fstatus').value,pv=ps.value;
  const rows=st.fees.filter(f=>inR(f.date)&&(!pv||f.provider===pv)&&(!fs||(fs==='paid')===!!f.payment)).sort(byNew);
  const payOf=id=>st.fps.find(p=>p.id===id);
  fill($('#flist'),['Date','Animal','Fee','Provider','Amount','Status'],rows.map(f=>{const s=slOf(f.slaughter),py=payOf(f.payment);
    return [esc(f.date),esc(anName(f.animal)+' '+(s?s.tag:'')),esc(feeLab(f.kind)),esc(pvName(f.provider)),fm(f.amount),f.payment?esc(__('Paid :date',{date:py?py.date:''})):'<b>'+esc(__('Unpaid'))+'</b>']}));
  const pays=st.fps.filter(p=>inR(p.date)&&(!pv||p.provider===pv)).sort(byNew);
  fill($('#fplistAll'),['Date','Provider','Amount','Method','Note','By'],pays.map(p=>[esc(p.date),esc(pvName(p.provider)),fm(p.amount),esc(__(p.method||'')),esc(p.note||'–'),esc(p.by)]),null,null,
    st.edit?i=>mkb(__('Undo'),e=>undoFp(e,pays[i])):null);
}
['ffrom','fto','fprov','fstatus'].forEach(i=>$('#'+i).onchange=()=>{st.pg={};feeTab()});
function openPv(p){
  st.pvEd=p?p.id:null;
  $('#pvttl').textContent=__(p?'Edit provider':'Add provider');$('#pvstat').textContent='';
  $('#pvname').value=p?p.name:'';$('#pvrole').value=p?p.role:'owner';$('#pvphone').value=p?(p.phone||''):'';$('#pvactive').checked=p?!!p.active:true;
  $('#pvrole').disabled=!!(p&&st.fees.some(f=>f.provider===p.id));
  $('#pvdlg').showModal();$('#pvname').focus();
}
$('#openPv').onclick=()=>openPv(null);
$('#closePv').onclick=()=>$('#pvdlg').close();
$('#savePv').onclick=async e=>{
  const n=$('#pvname').value.trim(),ed=st.pvEd,role=$('#pvrole').value;
  if(!n)return say('Enter the provider name.',1);
  if(st.pvs.some(x=>x.id!==ed&&x.role===role&&x.name.toLowerCase()===n.toLowerCase()))return say('That provider is already in the list.',1);
  if(!st.db)return say('Saving is not available here.',1);
  const data={name:n,role,phone:$('#pvphone').value.trim(),active:$('#pvactive').checked};
  e.target.disabled=true;
  try{
    if(ed)await st.db.doc('providers/'+ed).update(data);else await st.db.collection('providers').add({...data,at:Date.now()});
    $('#pvdlg').close();say(ed?'Provider updated.':'Provider added.');
  }catch(x){say('Could not save. Try again.',1)}
  e.target.disabled=false;
};
function fpTotal(){const ids=[...document.querySelectorAll('#fplist input:checked')].map(c=>c.value),sum=st.fees.filter(f=>ids.includes(f.id)).reduce((a,f)=>a+num(f.amount),0);$('#fptot').textContent=__('Paying :amount for :n fees.',{amount:fm(sum),n:ids.length});return ids}
function openFp(p){
  st.fpFor=p.id;
  $('#fpttl').textContent=__('Pay :name',{name:p.name});$('#fpstat').textContent='';
  $('#fpdate').value=$('#date').value||today();$('#fpdtxt').textContent=__('Payment date: :date',{date:$('#fpdate').value});$('#fpnote').value='';
  const rows=st.fees.filter(f=>f.provider===p.id&&!f.payment).sort((a,b)=>a.date<b.date?-1:a.date>b.date?1:num(a.at)-num(b.at));
  const t=document.createElement('table');
  t.innerHTML='<tr><th></th><th>'+esc(__('Date'))+'</th><th>'+esc(__('Animal'))+'</th><th>'+esc(__('Fee'))+'</th><th>'+esc(__('Amount'))+'</th></tr>'+rows.map(f=>{const s=slOf(f.slaughter);
    return '<tr><td><input type="checkbox" value="'+f.id+'" checked style="width:auto;margin:0"></td><td>'+esc(f.date)+'</td><td>'+esc(anName(f.animal)+' '+(s?s.tag:''))+'</td><td>'+esc(feeLab(f.kind))+'</td><td>'+fm(f.amount)+'</td></tr>'}).join('');
  t.onchange=fpTotal;
  const box=$('#fplist');box.innerHTML='';box.append(t);fpTotal();
  $('#fpdlg').showModal();
}
$('#closeFp').onclick=()=>$('#fpdlg').close();
$('#saveFp').onclick=async e=>{
  const ids=fpTotal(),d=$('#fpdate').value;
  if(!ids.length)return say('Tick at least one fee to pay.',1);
  if(!d)return say('Choose the payment date.',1);
  if(d>today())return say('The payment date cannot be in the future.',1);
  e.target.disabled=true;
  try{await window.butcheryApi('POST','/api/fees/pay',{provider:st.fpFor,fees:ids,date:d,method:$('#fpmeth').value,note:$('#fpnote').value.trim()});$('#fpdlg').close();say('Payment saved.')}
  catch(x){say(x.message||'Could not save. Try again.',1)}
  e.target.disabled=false;
};
async function undoFp(e,p){
  const b=e.target;
  if(!b.dataset.a){b.dataset.a=1;b.textContent=__('Tap again');setTimeout(()=>{delete b.dataset.a;b.textContent=__('Undo')},3000);return}
  try{await window.butcheryApi('DELETE','/api/fees/payments/'+p.id);say('Payment undone. Its fees are unpaid again.')}
  catch(x){say(x.message||'Could not update. Try again.',1)}
}
function anTab(){
  const el=$('#anlist');if(!el)return;
  $('#openAn').hidden=!st.admin;
  const rows=anList(),got=id=>st.lots.filter(l=>lotAn(l)===id).reduce((a,l)=>a+num(l.count),0);
  fill(el,['Animal type','Lightest live weight to slaughter','Carcass at most','Tripe (Matumbo) at most','Usual yield','Cost split (carcass / tripe / head / skin)','Fees (owner / slaughter guy / vet)','Animals received'],
    rows.map(a=>{const L=lim(a.id),x=allocOf(a.id);return [esc(a.name),L.minLive!=null?fm(L.minLive)+' kg':__('No minimum'),__(':pct% of live weight',{pct:fm(L.pct)}),L.tmax!=null?fm(L.tmax)+' kg':'No limit',__(':from% to :to%',{from:fm(L.lo),to:fm(L.hi)}),fm(x.c)+' / '+fm(x.t)+' / '+fm(x.h)+' / '+fm(x.s)+' %',fm(a.feeOwner)+' / '+fm(a.feeSlaughter)+' / '+fm(a.feeVet),got(a.id)]}),
    st.admin?rows.map(a=>'animals/'+a.id):null,null,st.admin?i=>mkb('Edit',()=>openAn(rows[i])):null);
}
function openAn(a){
  st.anEd=a?a.id:null;
  $('#anttl').textContent=a?'Edit animal type':'Add animal type';$('#anstat').textContent='';
  const L=a?lim(a.id):{pct:60,tmax:null,lo:45,hi:60,minLive:null},x=allocOf(a?a.id:AN0);
  $('#anname').value=a?a.name:'';$('#anpct').value=L.pct;$('#antmax').value=L.tmax!=null?L.tmax:'';$('#anylo').value=L.lo;$('#anyhi').value=L.hi;$('#anmin').value=L.minLive!=null?L.minLive:'';
  $('#anac').value=x.c;$('#anat').value=x.t;$('#anah').value=x.h;$('#anas').value=x.s;
  $('#anfo').value=a?num(a.feeOwner):0;$('#anfs').value=a?num(a.feeSlaughter):0;$('#anfv').value=a?num(a.feeVet):0;
  $('#andlg').showModal();$('#anname').focus();
}
$('#openAn').onclick=()=>openAn(null);
$('#closeAn').onclick=()=>$('#andlg').close();
$('#saveAn').onclick=async e=>{
  const n=$('#anname').value.trim(),ed=st.anEd,pct=num($('#anpct').value),tv=$('#antmax').value,lo=num($('#anylo').value),hi=num($('#anyhi').value);
  const c=num($('#anac').value),t=num($('#anat').value),h=num($('#anah').value),sk=num($('#anas').value);
  if(!n)return say('Enter the name of the animal type.',1);
  if(st.ans.some(x=>x.id!==ed&&x.name.toLowerCase()===n.toLowerCase()))return say('That animal type already exists.',1);
  if(pct<=0||pct>100)return say('The carcass limit must be more than 0% and at most 100% of the live weight.',1);
  if(tv!==''&&num(tv)<0)return say('The tripe (Matumbo) limit cannot be less than zero.',1);
  const mv=$('#anmin').value;
  if(mv!==''&&!(Number(mv)>=0))return say('The lightest live weight to slaughter cannot be less than zero.',1);
  if(lo<0||hi>100||lo>hi)return say('The usual yield must run from a lower to a higher percentage, between 0 and 100.',1);
  if(c<0||t<0||h<0||sk<0||Math.abs(c+t+h+sk-100)>0.01)return say('The four cost shares must be zero or more and add up to 100.',1);
  const fo=num($('#anfo').value),fsl=num($('#anfs').value),fv=num($('#anfv').value);
  if(fo<0||fsl<0||fv<0)return say('Fees cannot be less than zero.',1);
  if(!st.raw)return say('Saving is not available here.',1);
  const data={name:n,carcassPct:pct,tripeMax:tv===''?null:num(tv),minLive:num(mv)>0?num(mv):null,yieldLo:lo,yieldHi:hi,allocC:c,allocT:t,allocH:h,allocS:sk,feeOwner:fo,feeSlaughter:fsl,feeVet:fv};
  e.target.disabled=true;
  try{
    if(ed)await st.raw.doc('animals/'+ed).update(data);else await st.raw.collection('animals').add({...data,at:Date.now()});
    $('#andlg').close();say(ed?'Animal type updated.':'Animal type added.');
  }catch(x){say('Could not save. Try again.',1)}
  e.target.disabled=false;
};
$('#pnfrom').onchange=$('#pnto').onchange=pnlTab;
function supTab(){
  const el=$('#suplist');el.innerHTML='';
  if(!st.sups.length){el.innerHTML='<div class="msg">No suppliers yet.</div>';return}
  const btn=(t,f)=>{const b=document.createElement('button');b.className='x';b.textContent=t;b.onclick=f;return b};
  const sl=st.sups.slice().sort((a,b)=>a.name.localeCompare(b.name)),sp=pageOf('suplist',sl.length);
  sl.slice((sp-1)*PS,sp*PS).forEach(s=>{
    const r=document.createElement('div');
    r.style.cssText='display:flex;gap:6px;align-items:center;padding:8px 0;border-bottom:1px solid var(--ln)';
    if(st.ren===s.id){
      const i=document.createElement('input');i.value=s.name;i.style.margin='0';
      r.append(i,btn('Save',()=>renameSup(s,i.value)),btn('Cancel',()=>{st.ren=null;supTab()}));
    }else{
      const n=document.createElement('span');n.style.flex='1';n.textContent=s.name;r.append(n);
      if(st.edit)r.append(btn('Rename',()=>{st.ren=s.id;supTab()}),btn('Remove',e=>removeSup(e,s)));
    }
    el.append(r);
  });
  pager(el,'suplist',sl.length,live);
}
async function renameSup(s,val){
  const nn=val.trim();
  if(!nn||nn===s.name){st.ren=null;return supTab()}
  if(st.sups.some(x=>x.id!==s.id&&x.name.toLowerCase()===nn.toLowerCase()))return say('That supplier is already in the list.',1);
  try{
    // Deliveries first, the supplier last: if the connection drops, the supplier keeps its old
    // name and trying again renames only the deliveries that were missed.
    for(const l of st.lots.filter(l=>l.supplier===s.name))await st.db.doc('lots/'+l.id).update({supplier:nn});
    await st.db.doc('suppliers/'+s.id).update({name:nn});
    say('Supplier renamed, including past deliveries.');
  }catch(e){say('Could not finish renaming. Try again: deliveries already renamed are kept.',1)}
  st.ren=null;supTab();
}
function removeSup(e,s){
  const b=e.target;
  if(!b.dataset.a){b.dataset.a=1;b.textContent='Tap again';setTimeout(()=>{delete b.dataset.a;b.textContent='Remove'},3000);return}
  st.db.doc('suppliers/'+s.id).delete().catch(()=>say('Could not remove. Try again.',1));
}
$('#listR').onchange=async e=>{
  const s=e.target;
  if(!s.dataset||!s.dataset.lot)return;
  const l=lotOf(s.dataset.lot);
  if(!l||!st.db)return;
  const arr=(l.weights||[]).map((w,i)=>cnd(l,i));
  arr[Number(s.dataset.i)]=s.value;
  try{await st.db.doc('lots/'+l.id).update({conds:arr});say('Condition updated.')}
  catch(err){say('Could not update. Try again.',1)}
};
$('#openSup').onclick=()=>{$('#spstat').textContent='';$('#spdlg').showModal();$('#supadd').focus()};
$('#closeSup').onclick=()=>$('#spdlg').close();
$('#addSup').onclick=async()=>{
  const n=$('#supadd').value.trim();
  if(!n)return say('Enter the supplier name.',1);
  if(st.sups.some(x=>x.name.toLowerCase()===n.toLowerCase()))return say('That supplier is already in the list.',1);
  if(!st.db)return say('Saving is not available here.',1);
  try{await st.db.collection('suppliers').add({name:n,at:Date.now()});$('#supadd').value='';$('#spdlg').close();say('Supplier added.')}
  catch(e){say('Could not save. Try again.',1)}
};
function supplierList(){
  const s=$('#sup'),keep=s.value;
  const names=[...new Set(st.sups.map(x=>x.name).filter(Boolean))].sort((a,b)=>a.localeCompare(b));
  s.innerHTML='<option value="">Choose supplier</option>'+names.map(n=>`<option>${esc(n)}</option>`).join('')+'<option value="__new">+ Add new supplier</option>';
  if([...s.options].some(o=>o.value===keep))s.value=keep;
  $('#supnl').hidden=s.value!=='__new';
}
$('#sup').onchange=()=>{$('#supnl').hidden=$('#sup').value!=='__new'};
$('#addG').onclick=addG;
$('#openR').onclick=()=>{anSel($('#ran'));$('#dstat').textContent='';$('#ddate').textContent=__('Delivery date: :date',{date:$('#date').value});$('#rdlg').showModal()};
$('#closeR').onclick=()=>$('#rdlg').close();
$('#openS').onclick=()=>{[['#slow','owner','owner'],['#slsg','slaughter','slaughterer'],['#slvet','vet','vet']].forEach(([s,k,f])=>pvSel($(s),k,$(s).value||lastPv(f)));slFeeTxt();$('#sstat').textContent='';$('#sdate').textContent=__('Slaughter date: :date',{date:$('#date').value});$('#sdlg').showModal();$('#tagq').focus()};
$('#closeS').onclick=()=>$('#sdlg').close();
$('#gw').onkeydown=e=>{if(e.key==='Enter'){e.preventDefault();addG()}};
function fillLive(){
  const l=lotOf($('#lotsel').value),i=$('#goatsel').value;
  const key=l&&i!==''?l.id+':'+i:'';
  if(key===st.lwk)return;
  st.lwk=key;
  const w=l&&i!==''?(l.weights||[])[i]:null;
  $('#slk').value=w!=null?w:'';
}
function whyNot(h){
  const s=st.sl.find(z=>z.lot===h.l.id&&z.idx===h.i),c=cnd(h.l,h.i);
  return s?(s.condemned?__('condemned'):__('already slaughtered')):soldLive(h.l.id).has(h.i)?__('sold live'):c!=='fit'?lc(cn(c)):'';
}
function pick(l,i){
  $('#lotsel').value=l.id;goats();$('#goatsel').value=String(i);fillLive();
  $('#tagres').textContent=__('Selected :tag. Enter the carcass weight.',{tag:(l.tags||[])[i]||l.code+'-'+(i+1)});
  $('#ckg').focus();
}
function findTag(){
  const q=$('#tagq').value.trim().toLowerCase(),res=$('#tagres');
  res.textContent='';
  if(!q)return;
  const hits=[];
  st.lots.forEach(l=>(l.tags||[]).forEach((t,i)=>{if(String(t).toLowerCase().includes(q))hits.push({l,i,t})}));
  if(!hits.length){res.textContent='No animal found with that tag.';return}
  const exact=hits.filter(h=>String(h.t).toLowerCase()===q);
  const list=(exact.length?exact:hits).slice(0,6);
  const ok=list.filter(h=>!whyNot(h));
  if(list.length===1&&ok.length===1)return pick(ok[0].l,ok[0].i);
  list.forEach(h=>{
    const why=whyNot(h),b=document.createElement('button');
    b.className='x';b.type='button';b.style.margin='0 6px 6px 0';
    b.textContent=h.t+' · '+anName(lotAn(h.l))+' · '+gtxt(h.l,h.i)+' · '+f1(h.l.weights[h.i])+' kg'+(why?' · '+why:'');
    if(why)b.disabled=true;else b.onclick=()=>pick(h.l,h.i);
    res.append(b);
  });
}
$('#tagq').oninput=findTag;
$('#lotsel').onchange=goats;
$('#goatsel').onchange=fillLive;
$('#saveR').onclick=async e=>{
  const isNew=$('#sup').value==='__new',sup=(isNew?$('#supnew').value:$('#sup').value).trim(),cnt=st.gws.length;
  const an=$('#ran').value;
  if(!st.ans.some(a=>a.id===an))return say('Choose the animal type.',1);
  if(!sup||cnt<1)return say('Enter the supplier and add at least one animal.',1);
  const dup=st.gts.find(tagUsed);
  if(dup)return say(__('Tag :tag was just used in another delivery. Remove the animals and enter them again with a new tag.',{tag:dup}),1);
  if(isNew&&st.db&&!st.sups.some(x=>x.name.toLowerCase()===sup.toLowerCase())){try{await st.db.collection('suppliers').add({name:sup,at:Date.now()})}catch(e){}}
  const d=$('#date').value,k=st.lots.filter(l=>l.date===d).reduce((m,l)=>Math.max(m,parseInt(String(l.code||'').split('-').pop(),10)||0),0)+1;
  const okS=await save('lots',{animal:an,date:d,supplier:sup,count:cnt,weights:st.gws.slice(),tags:st.gts.slice(),genders:st.ggs.slice(),conds:st.gcs.slice(),liveKg:st.gws.reduce((a,b)=>a+b,0),cost:num($('#cost').value),code:'L'+d.slice(5).replace('-','')+'-'+k},e.target);
  if(!okS)return;
  ['supnew','cost','gw','gt'].forEach(i=>$('#'+i).value='');$('#sup').value='';$('#supnl').hidden=true;st.gws=[];st.gts=[];st.ggs=[];st.gcs=[];chips();$('#rdlg').close();
};
// Editing a delivery. The server keeps slaughtered animals as recorded and moves slaughter records
// when animals before them are removed (see DeliveryController::update).
function openLotEdit(l){
  const done=new Map(st.sl.filter(s=>s.lot===l.id).map(s=>[s.idx,s])),sold=soldLive(l.id);
  // done: the slaughter record, or for an animal sold alive {sold:true, date of the sale}.
  st.lotEd={lot:l,rows:(l.weights||[]).map((w,i)=>({idx:i,tag:String((l.tags||[])[i]||l.code+'-'+(i+1)),weight:w,gender:(l.genders||[])[i]||'M',condition:cnd(l,i),done:done.get(i)||(sold.has(i)?{sold:true,date:sold.get(i).date}:null)}))};
  $('#reinfo').textContent=__('delivery :code',{code:l.code})+' · '+anName(lotAn(l));
  $('#restat').textContent='';$('#restat').className='msg';
  $('#redate').value=l.date||today();$('#redate').max=today();$('#resup').value=l.supplier||'';$('#recost').value=l.cost??'';
  $('#resups').innerHTML=[...new Set(st.sups.map(x=>x.name).filter(Boolean))].sort((a,b)=>a.localeCompare(b)).map(n=>'<option value="'+esc(n)+'">').join('');
  lotEdRows();$('#redlg').showModal();
}
function lotEdRows(){
  const el=$('#relist'),rows=st.lotEd.rows,t=document.createElement('table');
  t.innerHTML='<tr><th>'+__('Tag')+'</th><th>'+__('Live weight (kg)')+'</th><th>'+__('Gender')+'</th><th>'+__('Condition')+'</th><th></th></tr>';
  const opt=(list,v)=>list.map(([k,lab])=>'<option value="'+k+'"'+(k===v?' selected':'')+'>'+__(lab)+'</option>').join('');
  rows.forEach((r,n)=>{
    const tr=document.createElement('tr');
    if(r.done){
      tr.innerHTML='<td>'+esc(r.tag)+'</td><td>'+f1(r.weight)+'</td><td>'+__(r.gender==='F'?'Female':'Male')+'</td><td colspan="2">'+(r.done.sold?esc(__('Sold live :date',{date:r.done.date})):r.done.condemned?__('Condemned'):__('Slaughtered :date',{date:esc(r.done.date)}))+'</td>';
    }else{
      tr.innerHTML='<td><input data-k="tag" autocomplete="off" style="margin:0;min-width:90px" value="'+esc(r.tag)+'"></td>'
        +'<td><input data-k="weight" type="number" inputmode="decimal" min="0" step="0.1" style="margin:0;width:90px" value="'+esc(r.weight)+'"></td>'
        +'<td><select data-k="gender" style="margin:0;padding:4px;width:auto">'+opt([['M','Male'],['F','Female']],r.gender)+'</select></td>'
        +'<td><select data-k="condition" style="margin:0;padding:4px;width:auto">'+opt([['fit','Fit to slaughter'],['recovering','Recovering'],['sick','Sick']],r.condition)+'</select></td><td></td>';
      tr.querySelectorAll('[data-k]').forEach(x=>x.oninput=x.onchange=()=>{r[x.dataset.k]=x.value});
      const b=document.createElement('button');b.className='x';b.type='button';b.textContent=__('Remove');b.onclick=()=>{rows.splice(n,1);lotEdRows()};tr.lastElementChild.append(b);
    }
    t.append(tr);
  });
  el.innerHTML='';el.append(t);
  const tot=rows.reduce((a,r)=>a+num(r.weight),0);
  const m=document.createElement('div');m.className='msg';m.textContent=__(':n animals · :kg kg total',{n:rows.length,kg:f1(tot)});el.append(m);
}
$('#addRE').onclick=()=>{st.lotEd.rows.push({idx:null,tag:'',weight:'',gender:'M',condition:'fit',done:null});lotEdRows();const ins=$('#relist').querySelectorAll('input[data-k="tag"]');if(ins.length)ins[ins.length-1].focus()};
$('#closeRE').onclick=()=>$('#redlg').close();
$('#saveRE').onclick=async e=>{
  const E=st.lotEd;if(!E)return;
  const m=(t,w)=>{const x=$('#restat');x.textContent=__(t);x.className='msg'+(w?' warn':'')},l=E.lot;
  const d=$('#redate').value,sup=$('#resup').value.trim(),rows=E.rows;
  if(!d)return m('Pick the delivery date.',1);
  if(d>today())return m('The date cannot be in the future.',1);
  const first=rows.filter(r=>r.done&&!r.done.sold).map(r=>r.done.date).sort()[0];
  if(first&&d>first)return m(__('The delivery date cannot be after :date, when an animal from it was slaughtered.',{date:first}),1);
  const firstSale=rows.filter(r=>r.done&&r.done.sold).map(r=>r.done.date).sort()[0];
  if(firstSale&&d>firstSale)return m(__('The delivery date cannot be after :date, when an animal from it was sold alive.',{date:firstSale}),1);
  if(!sup)return m('Enter the supplier.',1);
  if(!rows.length)return m('A delivery needs at least one animal. Remove the delivery instead.',1);
  const own=new Set((l.tags||[]).map(x=>String(x).toLowerCase())),seen=new Set();
  for(const r of rows){
    const t=String(r.tag).trim(),k=t.toLowerCase();
    if(!t)return m('Enter a tag for every animal.',1);
    if(seen.has(k))return m(__('Tag :tag is entered twice in this delivery.',{tag:t}),1);
    seen.add(k);
    if(!own.has(k)&&tagUsed(t))return m(__('Tag :tag is already used by another animal. Tags must be unique.',{tag:t}),1);
    if(!r.done&&!(num(r.weight)>0))return m(__('Enter the live weight of :tag.',{tag:t}),1);
  }
  e.target.disabled=true;
  try{
    await window.butcheryApi('PUT','/api/deliveries/'+l.id,{date:d,supplier:sup,cost:num($('#recost').value),
      animals:rows.map(r=>({...(r.idx!=null?{idx:r.idx}:{}),tag:String(r.tag).trim(),weight:num(r.weight),gender:r.gender,condition:r.condition}))});
    $('#redlg').close();say('Delivery updated.');
  }catch(x){m(x.message||'Could not save. Check your connection and try again.',1)}
  e.target.disabled=false;
};
// Stops two devices recording the same animal at the same moment: each animal gets one claim document
// (the collection is still called goatclaims from before there were animal types).
const claimPath=(lot,i)=>'goatclaims/'+lot+'_'+i;
const TAB=Math.random().toString(36).slice(2);
async function claimGoat(lot,i){
  if(!st.raw||perm('slau')!=='add')return 'ok';
  try{
    const ref=st.raw.doc(claimPath(lot,i));
    const r=await ref.acquire({holder:(st.meId||'staff')+'-'+TAB,ttlMs:15000});
    if(!r.acquired)return 'Someone else is recording this animal right now. Check the slaughter list in a moment.';
    const g=await ref.get(),d=g.exists?g.data()||{}:{};
    // A claim older than a minute with no slaughter record behind it is left over from a failed save.
    if(d.claimed&&Date.now()-num(d.at)<60000)return 'This animal has just been recorded on another device.';
    if(d.claimed&&st.sl.some(z=>z.lot===lot&&z.idx===i))return 'This animal has already been recorded as slaughtered.';
    await ref.set({claimed:true,by:st.me,at:Date.now()});
  }catch(e){}
  return 'ok';
}
async function saveSl(e,more){
  const lot=$('#lotsel').value,gi=$('#goatsel').value,c=num($('#ckg').value);
  if(!lot||gi==='')return say('Choose a delivery and an animal first.',1);
  const lw=num($('#slk').value),tw=num($('#tkg').value);
  if(lw<=0)return say('Enter the live weight.',1);
  const L=lim(lotAn(lotOf(lot)));
  if(L.minLive!=null&&lw<L.minLive)return say(__(':animal must weigh at least :min kg live to be slaughtered (this one is :kg kg).',{animal:anName(lotAn(lotOf(lot))),min:fm(L.minLive),kg:fm(lw)}),1);
  if(!$('#cond').checked){
    if(c<0)return say('Carcass weight cannot be less than zero.',1);
    if($('#ckg').value===''||c===0)return say('Enter the carcass weight.',1);
    if(c>lw*L.pct/100)return say(__('Carcass weight cannot be more than :pct% of the live weight (:kg kg).',{pct:L.pct,kg:f1(lw*L.pct/100)}),1);
    if($('#tkg').value==='')return say('Enter the tripe (Matumbo) weight.',1);
    if(!$('#crsel').value)return say('Choose the cold room.',1);
    if(tw<0||(L.tmax!=null&&tw>L.tmax))return say(L.tmax!=null?__('Tripe (Matumbo) weight must be between 0 and :kg kg.',{kg:L.tmax}):'Tripe (Matumbo) weight cannot be less than zero.',1);
  }
  const l=lotOf(lot),i=Number(gi);
  if(cnd(l,i)!=='fit')return say(__('This animal is not cleared for slaughter.'),1);
  const who={owner:$('#slow').value,slaughterer:$('#slsg').value,vet:$('#slvet').value};
  for(const [k,,f,lab] of FEEK)if(feeRate(lotAn(l),k)>0&&!who[f])return say(st.pvs.some(p=>p.role===k&&p.active)?__('Choose the :role.',{role:lc(__(lab))}):__('Add a :role on the Slaughter fees page first: this animal type has a fee for them.',{role:lc(__(lab))}),1);
  if(st.sl.some(z=>z.lot===lot&&z.idx===i))return say('This animal has already been recorded as slaughtered.',1);
  if(soldLive(lot).has(i))return say('This animal was sold alive, so it cannot be slaughtered.',1);
  const claim=await claimGoat(lot,i);
  if(claim!=='ok')return say(claim,1);
  const okS=await save('slaughters',{...who,animal:lotAn(l),date:$('#date').value,lot,idx:i,tag:(l.tags||[])[i]||l.code+'-'+(i+1),liveKg:num($('#slk').value)||num((l.weights||[])[i]),carcassKg:c,tripeKg:num($('#tkg').value),condemned:$('#cond').checked,cr:$('#cond').checked?'':$('#crsel').value},e.target);
  if(!okS){if(st.raw)st.raw.doc(claimPath(lot,i)).delete().catch(()=>{});return}
  ['ckg','tkg','slk','tagq'].forEach(i=>$('#'+i).value='');st.lwk='';$('#tagres').textContent='';$('#cond').checked=false;
  if(more){$('#tagq').focus();say('Saved. Enter the next animal.')}else $('#sdlg').close();
}

function openSlEdit(r){
  st.slEd=r;
  const l=lotOf(r.lot);
  $('#seinfo').textContent=anName(slAn(r))+' '+r.tag+' · '+__('delivery :code',{code:l?l.code:'?'})+(l&&l.supplier?' · '+l.supplier:'');
  $('#sestat').textContent='';
  $('#sedate').value=r.date||today();$('#sek').value=r.liveKg||'';$('#sec').value=r.condemned?'':(r.carcassKg??'');$('#set').value=r.condemned?'':(r.tripeKg??'');
  $('#secr').innerHTML='<option value="">Choose a cold room</option>'+st.crs.slice().sort((x,y)=>x.name.localeCompare(y.name)).map(c=>'<option value="'+c.id+'">'+esc(c.name)+'</option>').join('');
  $('#secr').value=r.cr||'';$('#second').checked=!!r.condemned;
  pvSel($('#seow'),'owner',r.owner||'');pvSel($('#sesg'),'slaughter',r.slaughterer||'');pvSel($('#sevet'),'vet',r.vet||'');
  $('#sedlg').showModal();$('#sek').focus();
}
$('#closeSE').onclick=()=>$('#sedlg').close();
$('#saveSE').onclick=async e=>{
  const r=st.slEd;if(!r)return;
  const m=(t,w)=>{const x=$('#sestat');x.textContent=t;x.className='msg'+(w?' warn':'')};
  const d=$('#sedate').value,lw=num($('#sek').value),c=num($('#sec').value),tw=num($('#set').value),cond=$('#second').checked,cr=$('#secr').value;
  if(!d)return m('Pick the slaughter date.',1);
  if(d>today())return m('The date cannot be in the future.',1);
  if(lw<=0)return m('Enter the live weight.',1);
  const an=slAn(r),L=lim(an);
  if(!cond){
    if($('#sec').value===''||c<=0)return m('Enter the carcass weight.',1);
    if(c>lw*L.pct/100)return m(__('Carcass weight cannot be more than :pct% of the live weight (:kg kg).',{pct:L.pct,kg:f1(lw*L.pct/100)}),1);
    if($('#set').value==='')return m('Enter the tripe (Matumbo) weight.',1);
    if(tw<0||(L.tmax!=null&&tw>L.tmax))return m(L.tmax!=null?__('Tripe (Matumbo) weight must be between 0 and :kg kg.',{kg:L.tmax}):'Tripe (Matumbo) weight cannot be less than zero.',1);
    if(!cr)return m('Choose the cold room.',1);
    const oc=r.condemned?0:num(r.carcassKg),ot=r.condemned?0:num(r.tripeKg),orr=r.condemned?'':r.cr;
    for(const [it,nv,ov] of [['Carcass',c,oc],['Tripe',tw,ot]]){
      const here=stockOf(an,it,cr);
      if(here!==null&&here-(orr===cr?ov:0)+nv<-1e-9)return m(__('That would leave the cold room with less than zero :item in stock.',{item:lc(__(il(it)))}),1);
      if(orr&&orr!==cr){const old=stockOf(an,it,orr);if(old!==null&&old-ov<-1e-9)return m('The old cold room has already sold some of this stock, so it cannot be moved.',1)}
    }
  }else if(!r.condemned&&r.cr){
    for(const [it,ov] of [['Carcass',num(r.carcassKg)],['Tripe',num(r.tripeKg)]]){const old=stockOf(an,it,r.cr);if(old!==null&&old-ov<-1e-9)return m('Some of this stock has already been sold, so it cannot be marked condemned.',1)}
  }
  if(!st.db)return m('Saving is not available here.',1);
  e.target.disabled=true;
  try{await st.db.doc('slaughters/'+r.id).update({date:d,liveKg:lw,carcassKg:cond?0:c,tripeKg:cond?0:tw,condemned:cond,cr:cond?'':cr,owner:$('#seow').value,slaughterer:$('#sesg').value,vet:$('#sevet').value});$('#sedlg').close();say('Slaughter entry updated.')}
  catch(x){m('Could not save. Check your connection and try again.',1)}
  e.target.disabled=false;
};
$('#saveS').onclick=e=>saveSl(e,false);
$('#saveS2').onclick=e=>saveSl(e,true);
const custName=id=>id?((st.cust.find(c=>c.id===id)||{}).name||__('Unknown')):__('Walk-in');
const isActive=c=>!!c&&c.active!==false;
function custList(){
  const names=st.cust.slice().sort((a,b)=>a.name.localeCompare(b.name));
  const opt=c=>'<option value="'+c.id+'">'+esc(c.name)+'</option>',opts=names.map(opt).join('');
  // Sales go only to active customers; a sale being edited keeps its own customer. Switched-off customers can still pay.
  const es=st.editSale,buyers=names.filter(c=>isActive(c)||(es&&es.cust===c.id)).map(opt).join('');
  const a=$('#lcust'),ka=a.value,p=$('#pcust'),kp=p.value;
  a.innerHTML='<option value="__none">Choose a customer</option><option value="">Walk-in customer (pays now)</option>'+buyers+'<option value="__new">+ Add new customer</option>';
  p.innerHTML=names.length?opts:'<option value="">No customers yet</option>';
  a.value=[...a.options].some(o=>o.value===ka)?ka:'__none';
  if([...p.options].some(o=>o.value===kp))p.value=kp;
  $('#lnewl').hidden=a.value!=='__new';
}
function balances(){
  const m={};
  st.cust.forEach(c=>m[c.id]={id:c.id,name:c.name,sold:num(c.ob),paid:0});
  st.sales.forEach(s=>{if(s.cust&&m[s.cust]){m[s.cust].sold+=num(s.total);m[s.cust].paid+=num(s.paid)}});
  st.pays.forEach(p=>{if(m[p.cust])m[p.cust].paid+=num(p.amount)});
  adjsOk().forEach(a=>{if(m[a.cust])m[a.cust].sold+=a.type==='debit'?num(a.amount):-num(a.amount)});
  return Object.values(m);
}
function salesTab(){
  custList();repList();syncRep();lstockInfo();creditInfo();
  const f=$('#lfrom').value,t=$('#lto').value,inR=d=>(!f||d>=f)&&(!t||d<=t);
  const cq=$('#lcq').value.trim().toLowerCase();
  const ls=st.sales.filter(s=>inR(s.date)&&(!cq||custName(s.cust).toLowerCase().includes(cq))).sort(byNew),ps=st.pays.filter(p=>inR(p.date)&&(!cq||custName(p.cust).toLowerCase().includes(cq))).sort(byNew);
  const sold=ls.reduce((a,s)=>a+num(s.total),0);
  const got=ls.reduce((a,s)=>a+num(s.paid),0)+ps.reduce((a,p)=>a+num(p.amount),0);
  const bal=balances(),owed=bal.reduce((a,b)=>a+Math.max(0,b.sold-b.paid),0);
  $('#lstats').innerHTML=[[fm(sold),'Sales'],[fm(got),'Money received'],[fm(owed),'Owed by customers'],[fm(ls.filter(s=>s.item==='Carcass').reduce((a,s)=>a+num(s.qty),0))+' kg','Carcass sold'],[fm(ls.filter(s=>s.item==='Tripe').reduce((a,s)=>a+num(s.qty),0))+' kg','Tripe (Matumbo) sold']].map(x=>`<div><b>${x[0]}</b><span>${x[1]}</span></div>`).join('');
  const ab=adjBySale(),btn=(t,f)=>{const b=document.createElement('button');b.className='x';b.textContent=t;b.onclick=f;return b};
  fill($('#listL'),['Date','Customer','Sales rep','Item','Qty','Price','Total','Paid','Adjusted'],ls.map(s=>[esc(s.date),esc(custName(s.cust)),esc(repName(s.rep)),esc(pil(s)+(s.item==='Live'?' ('+liveTags(s)+')':'')),fm(s.qty)+' '+esc(s.unit),fm(s.price),fm(s.total),fm(s.paid),ab[s.id]?fs(ab[s.id]):'–']),ls.map(s=>'sales/'+s.id),null,i=>{const w=document.createElement('span');w.style.cssText='display:inline-flex;gap:6px';w.append(btn('Adjust',()=>openAdj(ls[i])));if(st.edit)w.append(btn('Edit',()=>openSaleEdit(ls[i])));return w});
  const as=st.adjs.filter(a=>inR(a.date)&&(!cq||custName(a.cust).toLowerCase().includes(cq))).sort(byNew);
  fill($('#listAdj'),['Date','Customer','Sales rep','Sale','Type','Amount','Reason'],as.map(a=>{const sl=st.sales.find(x=>x.id===a.sale);return [esc(a.date),esc(custName(a.cust)),esc(repName(a.rep)),sl?esc(sl.date+' '+pil(sl)):'<span class="warn">Sale removed (not counted)</span>',a.type==='debit'?'Debit':'Credit',fm(a.amount),esc(a.reason||'')]}),as.map(a=>'adjustments/'+a.id),null,st.edit?i=>{if(!st.sales.some(x=>x.id===as[i].sale))return null;const b=document.createElement('button');b.className='x';b.textContent='Edit';b.onclick=()=>openAdjEdit(as[i]);return b}:null);
}
function lunits(){
  const it=$('#litem').value,u=inPcs(it)||it==='Live'?'pcs':(it==='Carcass'||it==='Tripe')?'kg':null,s=$('#lunit');
  if(u){s.value=u;s.disabled=true}else{s.disabled=false;s.value='pcs'}
}
const trQty=(cr,an,item)=>st.trs.filter(a=>a.item===item&&recAn(a)===an).reduce((s,a)=>s+(a.to===cr?num(a.qty):0)-(a.from===cr?num(a.qty):0),0);
const saQty=(cr,an,item)=>st.sadj.filter(a=>a.cr===cr&&a.item===item&&recAn(a)===an).reduce((s,a)=>s+num(a.qty),0)+trQty(cr,an,item);
function crFloat(){
  const b=$('#crfbody'),d=$('#crfloat');if(!b)return;
  // Shown on every page to people who can see the Summary or Cold rooms page.
  if(!st.crs.length||st.noAccess||(perm('sum')==='none'&&perm('cold')==='none')){d.hidden=true;return}
  d.hidden=false;
  const cell=v=>'<td'+(v<-1e-9?' class="neg"':'')+'>'+fm(v)+'</td>';
  const rows=st.crs.slice().sort((x,y)=>x.name.localeCompare(y.name)),multi=st.ans.length>1;
  let html='';
  // One row per cold room and animal type; types other than goat only once they have stock.
  rows.forEach(c=>anIds().forEach(a=>{
    const v=STOCKED.map(it=>stockOf(a,it,c.id)||0);
    if(a!==AN0&&!v.some(x=>Math.abs(x)>1e-9))return;
    html+='<tr><td>'+esc(c.name)+(multi?' · '+esc(anName(a)):'')+'</td>'+v.map(cell).join('')+'</tr>';
  }));
  b.innerHTML='<table><tr><th>Room</th><th>Carcass kg</th><th>Tripe (Matumbo) kg</th><th>Heads</th><th>Skins</th></tr>'+html+'</table>';
}
// Stock of one animal type's item in a cold room. Opening stock on cold rooms dates from before animal types, so it is goat.
function stockOf(an,item,cr){
  const ok=st.sl.filter(s=>!s.condemned&&s.cr===cr&&slAn(s)===an),sold=st.sales.filter(s=>s.item===item&&s.cr===cr&&recAn(s)===an).reduce((a,s)=>a+num(s.qty),0);
  const o=an===AN0?(crOf(cr)||{}):{};
  if(item==='Carcass')return ok.reduce((a,s)=>a+num(s.carcassKg),0)+num(o.obC)+saQty(cr,an,item)-sold;
  if(item==='Tripe')return ok.reduce((a,s)=>a+num(s.tripeKg),0)+num(o.obT)+saQty(cr,an,item)-sold;
  if(item==='Head')return ok.length+num(o.obH)+saQty(cr,an,item)-sold;
  if(item==='Skin')return ok.filter(hasSkin).length+num(o.obS)+saQty(cr,an,item)-sold;
  return null;
}
// Stock of an item in a cold room, all animal types together.
const stockAll=(item,cr)=>anIds().reduce((a,an)=>a+(stockOf(an,item,cr)||0),0);
const stockAvail=(an,it,cr)=>{const s=stockOf(an,it,cr);if(s===null)return null;const e=st.editSale;return s+(e&&e.item===it&&e.cr===cr&&recAn(e)===an?num(e.qty):0)};
function custBalEx(id){const e=st.editSale;let b=custBal(id);if(e&&e.cust===id)b-=num(e.total)+(adjBySale()[e.id]||0)-num(e.paid);return b}
function lstockInfo(){
  const an=$('#lan').value,it=$('#litem').value,rp=st.reps.find(x=>x.id===$('#lrep').value),e=$('#lstock');
  // Live animals come from deliveries, not from a cold room.
  if(isLive()){e.className='msg';e.textContent='';return}
  if(!rp){e.className='msg';e.textContent='Choose a sales rep to see the stock in their cold room.';return}
  const rm=crOf(rp.cr);
  if(!rm){e.className='msg warn';e.textContent='This sales rep has no cold room. Set one on the Sales reps page.';return}
  const s=stockAvail(an,it,rp.cr);
  if(s===null){e.textContent=__('Cold room: :room',{room:rm.name});e.className='msg';return}
  const u=inPcs(it)?'pcs':'kg',q=num($('#lqty').value),r=s-q;
  e.className='msg stockbox'+(r<-1e-9?' warn':'');
  const mark='\u0000',parts=__('Cold room :room. :product in stock: :qty :unit',{room:rm.name,product:pil({animal:an,item:it}),qty:mark,unit:u}).split(mark),big=document.createElement('strong');
  big.className='stockqty';big.textContent=fm(s);
  e.replaceChildren(parts[0],big,parts.slice(1).join(''));
  if(q){const after=document.createElement('div');after.className='stockafter';after.textContent=r<-1e-9?__('Not enough stock: short by :qty :unit.',{qty:fm(-r),unit:u}):__('After this sale: :qty :unit remaining.',{qty:fm(r),unit:u});e.append(after)}
}
// Selling animals alive (item Live): the animals are ticked from a delivery and the price is the one agreed with the buyer.
const isLive=()=>$('#litem').value==='Live';
/** Positions of a delivery's animals that may be sold alive: not slaughtered or sold, except those of the sale being edited. */
function liveFree(l){
  const es=st.editSale,mine=new Set(es&&es.item==='Live'&&es.lot===l.id?(es.idxs||[]).map(Number):[]),used=gone(l);
  return (l.weights||[]).map((w,i)=>i).filter(i=>mine.has(i)||!used.has(i));
}
function liveForm(){
  const on=isLive();
  $('#llive').hidden=!on;$('#lqrow').hidden=on;$('#lprl').hidden=on;$('#lpll').hidden=on;
  if(!on)return;
  const an=$('#lan').value,sel=$('#llot'),keep=sel.value,ls=st.lots.filter(l=>lotAn(l)===an&&liveFree(l).length).sort(byNew);
  sel.innerHTML=ls.length?ls.map(l=>'<option value="'+l.id+'">'+esc(l.code+' · '+l.date+' · '+(l.supplier||'')+' · '+__(':n waiting',{n:liveFree(l).length}))+'</option>').join(''):'<option value="">'+esc(__('No animals of this type are waiting'))+'</option>';
  if(ls.some(l=>l.id===keep))sel.value=keep;
  liveAnimals();
}
function liveAnimals(){
  const l=lotOf($('#llot').value),box=$('#lanims'),es=st.editSale;
  const chosen=new Set(l&&es&&es.item==='Live'&&es.lot===l.id?(es.idxs||[]).map(Number):[]);
  box.innerHTML=l?liveFree(l).map(i=>'<label class="chk"><input type="checkbox" value="'+i+'"'+(chosen.has(i)?' checked':'')+'> '+esc(((l.tags||[])[i]||l.code+'-'+(i+1))+' · '+gname(l,i)+__(':kg kg live',{kg:f1((l.weights||[])[i])})+(cnd(l,i)!=='fit'?' · '+lc(cn(cnd(l,i))):''))+'</label>').join(''):'';
  box.querySelectorAll('input').forEach(x=>x.onchange=ltot);
  ltot();
}
const liveChosen=()=>[...$('#lanims').querySelectorAll('input:checked')].map(x=>Number(x.value));
const liveTag=(l,i)=>String((l.tags||[])[i]||l.code+'-'+(i+1));
/** Ticks an animal found by tag, switching to its animal type and delivery (one sale takes animals from one delivery). */
function livePick(l,i){
  const an=lotAn(l),same=$('#llot').value===l.id,other=!same&&liveChosen().length;
  if($('#lan').value!==an){$('#lan').value=an;lunits();liveForm();autoPrice()}
  if(!same){$('#llot').value=l.id;liveAnimals()}
  const box=$('#lanims').querySelector('input[value="'+i+'"]');
  if(box){box.checked=true;box.closest('label').scrollIntoView({block:'nearest'})}
  ltot();
  $('#ltag').value='';
  $('#ltagres').textContent=__('Ticked :tag.',{tag:liveTag(l,i)})+(other?' '+__('Animals of one sale come from one delivery, so the animals ticked in the other delivery were cleared.'):'');
  $('#ltag').focus();
}
/** Animals whose tag contains what was typed, from every delivery; those slaughtered or sold are shown but cannot be picked. */
function findLiveTag(){
  const q=$('#ltag').value.trim().toLowerCase(),res=$('#ltagres');
  res.textContent='';
  if(!q)return;
  const hits=[];
  st.lots.forEach(l=>(l.weights||[]).forEach((w,i)=>{const t=liveTag(l,i);if(t.toLowerCase().includes(q))hits.push({l,i,t})}));
  if(!hits.length){res.textContent=__('No animal found with that tag.');return}
  const exact=hits.filter(h=>h.t.toLowerCase()===q),list=(exact.length?exact:hits).slice(0,6);
  list.forEach(h=>{
    const free=liveFree(h.l).includes(h.i),s=st.sl.find(z=>z.lot===h.l.id&&z.idx===h.i);
    const why=free?'':s?(s.condemned?__('condemned'):__('already slaughtered')):__('sold live');
    const b=document.createElement('button');
    b.className='x';b.type='button';b.style.margin='0 6px 6px 0';
    b.textContent=h.t+' · '+anName(lotAn(h.l))+' · '+h.l.code+' · '+gtxt(h.l,h.i)+' · '+f1(h.l.weights[h.i])+' kg'+(why?' · '+why:'');
    if(why)b.disabled=true;else b.onclick=()=>livePick(h.l,h.i);
    res.append(b);
  });
}
$('#ltag').oninput=findLiveTag;
// Enter picks the animal when the tag typed matches exactly one that can be sold.
$('#ltag').onkeydown=e=>{
  if(e.key!=='Enter')return;
  e.preventDefault();
  const q=$('#ltag').value.trim().toLowerCase(),ok=[];
  st.lots.forEach(l=>(l.weights||[]).forEach((w,i)=>{if(liveTag(l,i).toLowerCase()===q&&liveFree(l).includes(i))ok.push([l,i])}));
  if(ok.length===1)livePick(...ok[0]);
};
const saleTotal=()=>isLive()?num($('#lagreed').value):num($('#lqty').value)*num($('#lprice').value);
/** "T12, T15": the tags of the animals of a live sale. */
function liveTags(x){const l=lotOf(x.lot);return (x.idxs||[]).map(i=>l?(l.tags||[])[i]||l.code+'-'+(Number(i)+1):'?').join(', ')}
$('#lan').onchange=$('#litem').onchange=()=>{lunits();liveForm();lstockInfo();autoPrice()};
$('#llot').onchange=liveAnimals;
function ltot(){const t=saleTotal(),n=isLive()?liveChosen().length:0;$('#ltot').textContent=[n?__('Animals ticked: :n.',{n}):'',t?__('Total: :amount',{amount:fm(t)}):''].filter(Boolean).join(' ');lstockInfo();creditInfo()}
$('#lqty').oninput=$('#lprice').oninput=$('#lagreed').oninput=ltot;
$('#lcust').onchange=()=>{$('#lnewl').hidden=$('#lcust').value!=='__new';syncRep();plSel(defPl($('#lcust').value));lstockInfo();autoPrice()};
$('#lpl').onchange=autoPrice;
$('#lfrom').onchange=$('#lto').onchange=$('#lcq').oninput=salesTab;
$('#openL').onclick=()=>{st.editSale=null;custList();anSel($('#lan'));$('#lttl').textContent='Record sale';$('#saveL').textContent='Save sale';$('#ldl').hidden=true;$('#ldate').hidden=false;$('#lnewl').hidden=true;$('#lstat').textContent='';$('#ldate').textContent=__('Sale date: :date',{date:$('#date').value});$('#lcust').value='__none';$('#lnewl').hidden=true;$('#lagreed').value='';$('#ltag').value='';$('#ltagres').textContent='';st.editPl=null;plSel(defPl('__none'));$('#ldlg').showModal();lunits();liveForm();syncRep();lstockInfo();autoPrice();$('#lqty').focus()};
$('#closeL').onclick=()=>$('#ldlg').close();
function openSaleEdit(s){
  st.editSale=s;custList();
  $('#lttl').textContent='Edit sale';$('#saveL').textContent='Save changes';$('#lstat').textContent='';
  $('#ldate').hidden=true;$('#ldl').hidden=false;$('#ldin').value=s.date;$('#lnewl').hidden=true;
  $('#lcust').value=s.cust||'';
  $('#lrep').disabled=false;$('#lrep').value=s.rep||'';
  anSel($('#lan'),recAn(s));$('#litem').value=s.item;lunits();$('#lunit').value=s.unit;
  syncRep();if(!$('#lrep').disabled)$('#lrep').value=s.rep||'';
  $('#lqty').value=s.qty;$('#lpaid').value=s.paid||s.paid===0?s.paid:'';
  $('#lagreed').value=s.item==='Live'?s.total:'';$('#ltag').value='';$('#ltagres').textContent='';liveForm();
  st.editPl=s.item==='Live'?null:s.pl||'';plSel(st.editPl);
  if(s.item==='Live'&&[...$('#llot').options].some(o=>o.value===s.lot)){$('#llot').value=s.lot;liveAnimals()}
  $('#ldlg').showModal();lstockInfo();autoPrice();
}
document.body.appendChild($('#pdlg'));
$('#openP').onclick=()=>{$('#pcust').disabled=false;$('#pstat').textContent='';$('#pdate').textContent=__('Payment date: :date',{date:$('#date').value});$('#pdlg').showModal();payInfo();$('#pamt').focus()};
$('#closeP').onclick=()=>$('#pdlg').close();
$('#saveL').onclick=async e=>{
  let cid=$('#lcust').value;
  if(cid==='__none')return say('Choose the customer.',1);
  const an=$('#lan').value,isNew=cid==='__new',live=isLive(),lot=live?lotOf($('#llot').value):null,idxs=live?liveChosen():[];
  const plId=live?'':$('#lpl').value,q=live?idxs.length:num($('#lqty').value),pl=live?null:salePrice(cid,an,$('#litem').value);
  if(!st.ans.some(a=>a.id===an))return say('Choose the animal type.',1);
  if(isNew&&!$('#lnew').value.trim())return say('Enter the new customer name.',1);
  const named=isNew?st.cust.find(c=>c.name.toLowerCase()===$('#lnew').value.trim().toLowerCase()):st.cust.find(c=>c.id===cid);
  if(named&&!isActive(named)&&!(st.editSale&&st.editSale.cust===named.id))return say(__(':customer is switched off, so nothing can be sold to them. Switch them back on on the Customers page first.',{customer:named.name}),1);
  const rp0=st.reps.find(x=>x.id===$('#lrep').value);
  if(!rp0)return say('Choose the sales rep.',1);
  if(live){
    if(!lot)return say('Choose the delivery the animals come from.',1);
    if(!q)return say('Tick the animals sold.',1);
    const free=new Set(liveFree(lot));
    if(idxs.some(i=>!free.has(i)))return say('Some of these animals were just slaughtered or sold. Tick them again.',1);
    if(!(num($('#lagreed').value)>0))return say('Enter the price agreed with the buyer.',1);
  }else{
    if(!crOf(rp0.cr))return say('This sales rep has no cold room. Set one on the Sales reps page first.',1);
    if(q<=0)return say('Enter the quantity.',1);
    if(!plId&&!keepOldPrice())return say(myPls().length?'Choose a price list.':'Your role cannot sell with any price list. Ask an administrator.',1);
    if(pl===null)return say(__('No price is set for :product in this price list. Ask an administrator to add it in the Prices tab.',{product:lc(pil({animal:an,item:$('#litem').value}))}),1);
    const sk=stockAvail(an,$('#litem').value,rp0.cr);
    if(sk!==null&&q>sk+1e-9)return say(__('Not enough stock. Only :qty :unit of :product left in :room.',{qty:fm(sk),unit:inPcs($('#litem').value)?'pcs':'kg',product:lc(pil({animal:an,item:$('#litem').value})),room:crOf(rp0.cr).name}),1);
  }
  // A live sale is at the price agreed for all the animals; its price per animal is shown for reference.
  const total=live?Math.round(num($('#lagreed').value)*100)/100:Math.round(q*num(pl)*100)/100,p=live?Math.round(total/q*100)/100:num(pl);
  const what={animal:an,item:$('#litem').value,qty:q,unit:live?'pcs':$('#lunit').value,price:p,pl:plId,total,lot:live?lot.id:'',idxs:live?idxs:[]};
  const paid=$('#lpaid').value===''?(cid===''?total:0):num($('#lpaid').value);
  if(paid<0)return say('Amount paid cannot be less than zero.',1);
  if(cid===''&&paid<total-1e-9)return say('Walk-in customers pay in full at the sale. To sell on credit, choose or add a named customer.',1);
  const sd=st.editSale?$('#ldin').value:$('#date').value;
  if(sd&&sd>today())return say('The sale date cannot be in the future.',1);
  if(paid>total)return say(__('Amount paid cannot be more than the sale total (:total). Record extra money as a payment.',{total:fm(total)}),1);
  const cc=cid&&cid!=='__new'?st.cust.find(x=>x.id===cid):null;
  if(cc&&cc.climit!=null){
    const nb=custBalEx(cid)+(total-paid);
    if(nb>cc.climit+1e-9)return say(__('This sale would take the balance of :customer to :balance, above the credit limit of :limit. Reduce the sale or record a payment first.',{customer:cc.name,balance:fm(nb),limit:fm(cc.climit)}),1);
  }
  if(!st.db)return say('Saving is not available here.',1);
  if(isNew){
    const nm=$('#lnew').value.trim(),ex=st.cust.find(c=>c.name.toLowerCase()===nm.toLowerCase());
    if(ex)cid=ex.id;
    else{try{cid=(await st.db.collection('customers').add({name:nm,at:Date.now()})).id}catch(err){return say('Could not save the customer. Try again.',1)}}
  }
  const rid=rp0.id,es=st.editSale;
  if(es){
    if(isNew)return say('Choose an existing customer.',1);
    const d=$('#ldin').value;
    if(!d)return say('Choose the sale date.',1);
    const net=adjBySale()[es.id]||0;
    if(total+net<-1e-9)return say(__('The sale total cannot be lower than the credits already given on it (:amount).',{amount:fm(-net)}),1);
    e.target.disabled=true;
    try{
      await st.db.doc('sales/'+es.id).update({date:d,cust:cid,rep:rid,cr:rp0.cr||'',...what,paid});
      for(const a of st.adjs.filter(x=>x.sale===es.id&&(x.cust!==cid||(x.rep||'')!==rid)))await st.db.doc('adjustments/'+a.id).update({cust:cid,rep:rid});
      $('#ldlg').close();say('Sale updated.');
    }catch(err){say('Could not update the sale. Try again.',1)}
    e.target.disabled=false;return;
  }
  const ok=await save('sales',{date:$('#date').value,cust:cid,rep:rid,cr:rp0.cr||'',...what,paid},e.target);
  if(!ok)return;
  ['lqty','lprice','lpaid','lnew','lagreed'].forEach(i=>$('#'+i).value='');
  $('#ltot').textContent='';$('#ldlg').close();
};
$('#pdlg').addEventListener('close',()=>{st.editPay=null;$('#pttl').textContent='Record payment';$('#saveP').textContent='Save payment';$('#pdl').hidden=true;$('#pdate').hidden=false});
function openPayEdit(x){
  st.editPay=x;$('#pttl').textContent='Edit payment';$('#saveP').textContent='Save changes';$('#pstat').textContent='';
  $('#pdate').hidden=true;$('#pdl').hidden=false;$('#pdin').value=x.date;
  $('#pcust').disabled=false;$('#pcust').value=x.cust;$('#pamt').value=x.amount;$('#pmeth').value=x.method||'Cash';$('#pnote').value=x.note||'';
  $('#pdlg').showModal();payInfo();$('#pamt').focus();
}
$('#saveP').onclick=async e=>{
  const cid=$('#pcust').value,a=num($('#pamt').value),ep=st.editPay;
  if(!cid)return say('Choose a customer. Add customers when you record a sale.',1);
  if(a<=0)return say('Enter the amount received.',1);
  if(ep){
    const d=$('#pdin').value;if(!d)return say('Choose the payment date.',1);
    if(d>today())return say('The payment date cannot be in the future.',1);
    e.target.disabled=true;
    try{await st.db.doc('payments/'+ep.id).update({date:d,cust:cid,amount:a,method:$('#pmeth').value,note:$('#pnote').value.trim()});$('#pdlg').close();say('Payment updated.')}
    catch(err){say('Could not update the payment. Try again.',1)}
    e.target.disabled=false;return;
  }
  const ok=await save('payments',{date:$('#date').value,cust:cid,amount:a,method:$('#pmeth').value,note:$('#pnote').value.trim()},e.target);
  if(!ok)return;
  ['pamt','pnote'].forEach(i=>$('#'+i).value='');
  $('#pdlg').close();
};
const PI=['Carcass','Head','Skin','Tripe','Other'];
// Price lists hold a price per animal type and item: pl.prices[animal][item].
/** Ids of the price lists this person may sell with: all of them for administrators, else those ticked on their role. */
function myPls(){const ok=st.admin?null:new Set(myRole().pls||[]);return st.pls.filter(p=>!ok||ok.has(p.id)).map(p=>p.id)}
/** The price list a sale starts with: the customer's own (the walk-in list for walk-ins) if the role may use it, or the only list it may use. */
function defPl(cid){
  const c=cid&&cid!=='__new'&&cid!=='__none'?st.cust.find(x=>x.id===cid):null,own=(c&&c.pl)||(st.settings.find(x=>x.id==='walkin')||{}).pl,mine=myPls();
  return own&&mine.includes(own)?own:mine.length===1?mine[0]:'';
}
/** Fills the sale's price list picker; a sale being edited keeps its own list even if the role no longer has it. */
/** Editing a sale recorded before sales kept their price list: it may keep its price without one. */
const keepOldPrice=()=>!!st.editSale&&st.editPl==='';
function plSel(v){
  const ids=myPls();if(st.editPl&&!ids.includes(st.editPl)&&st.pls.some(p=>p.id===st.editPl))ids.push(st.editPl);
  const ls=st.pls.filter(p=>ids.includes(p.id)).sort((a,b)=>a.name.localeCompare(b.name)),s=$('#lpl');
  s.innerHTML='<option value="">'+esc(__(keepOldPrice()?'Keep the price of the sale':ls.length?'Choose a price list':'No price list for your role'))+'</option>'+ls.map(p=>'<option value="'+esc(p.id)+'">'+esc(p.name)+'</option>').join('');
  s.value=ls.some(p=>p.id===v)?v:'';
}
function priceIn(plId,an,item){
  const pl=st.pls.find(x=>x.id===plId),pr=pl&&pl.prices&&pl.prices[an];
  return pr&&pr[item]!=null&&pr[item]!==''?num(pr[item]):null;
}
/** A sale being edited keeps its price while its customer, product and price list are unchanged. */
function salePrice(cid,an,item){
  if(cid==='__none')return null;
  const es=st.editSale,plId=$('#lpl').value;
  return es&&es.cust===cid&&es.item===item&&recAn(es)===an&&plId===st.editPl?num(es.price):priceIn(plId,an,item);
}
function autoPrice(){
  if(isLive()){$('#lpn').textContent=$('#lcust').value==='__none'?'':__('Enter the price agreed with the buyer.');ltot();return}
  const p=salePrice($('#lcust').value,$('#lan').value,$('#litem').value),none=!myPls().length,unset=!$('#lpl').value&&!keepOldPrice();
  $('#lprice').value=p!=null?p:'';
  $('#lpn').className='msg'+(none&&unset?' warn':'');
  $('#lpn').textContent=$('#lcust').value==='__none'?'':none&&unset?'Your role cannot sell with any price list. Ask an administrator.':unset?'Choose a price list.':p!=null?'Price taken from the price list.':'No price is set for this item. Ask an administrator to add it in the Prices tab.';
  ltot();
}
// Price inputs for every animal type and item, filled from a price list (or empty).
function priceGrid(el,pre,pl,ro){
  el.innerHTML=anList().map(a=>'<fieldset style="border:1px solid var(--ln);border-radius:8px;margin:8px 0;padding:4px 10px"><legend>'+esc(a.name)+'</legend><div class="row2">'+PI.map(i=>{const v=pl&&pl.prices&&pl.prices[a.id]?pl.prices[a.id][i]:null;return '<label>'+esc(__(':item (per :unit)',{item:__(il(i)),unit:__(i==='Carcass'||i==='Tripe'?'kg':'piece')}))+'<input id="'+pre+a.id+'-'+i+'" type="number" inputmode="decimal" min="0" value="'+(v!=null?esc(v):'')+'"'+(ro?' disabled':'')+'></label>'}).join('')+'</div></fieldset>').join('');
}
function readGrid(pre){
  const out={};
  for(const a of anList())for(const i of PI){const e=$('#'+pre+a.id+'-'+i);if(!e||e.value==='')continue;const n=num(e.value);if(n<0)return {err:__(':product price cannot be less than zero.',{product:pil({animal:a.id,item:i})})};(out[a.id]=out[a.id]||{})[i]=n}
  return {prices:out};
}
$('#closeC').onclick=()=>$('#cdlg').close();
$('#savePr').onclick=async e=>{
  const id=st.plEdit,p=st.pls.find(x=>x.id===id);
  if(!p)return say('Choose a price list.',1);
  const g=readGrid('pr-');
  if(g.err)return say(g.err,1);
  if(!st.db)return say('Saving is not available here.',1);
  e.target.disabled=true;
  try{await st.db.doc('pricelists/'+id).set({prices:g.prices,name:p.name,kind:$('#prkind').value,at:p.at||Date.now()});say('Prices saved.');$('#cdlg').close()}
  catch(err){say('Could not save prices. Try again.',1)}
  e.target.disabled=false;
};
const repName=id=>id?((st.reps.find(r=>r.id===id)||{}).name||__('Unknown')):'–';
function repList(){
  const a=$('#lrep'),k=a.dataset.pick||a.value;
  a.dataset.pick='';
  a.innerHTML='<option value="">Choose a sales rep</option>'+st.reps.slice().sort((x,y)=>x.name.localeCompare(y.name)).map(r=>'<option value="'+r.id+'">'+esc(r.name)+'</option>').join('');
  if([...a.options].some(o=>o.value===k))a.value=k;
}
$('#lrep').onchange=lstockInfo;
function plTab(){
  $('#plmanage').hidden=!st.edit;
  const byName=(a,b)=>a.name.localeCompare(b.name),pls=st.pls.slice().sort(byName);
  const btn=(t,f)=>{const b=document.createElement('button');b.className='x';b.textContent=t;b.onclick=f;return b};
  const row=()=>{const r=document.createElement('div');r.style.cssText='display:flex;gap:6px;align-items:center;padding:8px 0;border-bottom:1px solid var(--ln)';return r};
  const el=$('#pllist');el.innerHTML='';
  if(!pls.length)el.innerHTML='<div class="msg">No price lists yet.</div>';
  pls.forEach(p=>{
    const r=row();
    if(st.plRen===p.id){
      const i=document.createElement('input');i.value=p.name;i.style.margin='0';
      r.append(i,btn('Save',()=>renamePl(p,i.value)),btn('Cancel',()=>{st.plRen=null;plTab()}));
    }else{
      const n=document.createElement('span');n.style.flex='1';n.textContent=p.name;
      const k=document.createElement('span');k.className='msg';k.style.margin='0';k.textContent=__(plKind(p));r.append(n,k);
      if(st.edit)r.append(btn('Edit prices',()=>openPl(p)),btn('Rename',()=>{st.plRen=p.id;plTab()}));
      else r.append(btn('View prices',()=>openPl(p)));
    }
    el.append(r);
  });
  const opts='<option value="">No price list</option>'+pls.map(p=>'<option value="'+p.id+'">'+esc(p.name)+'</option>').join('');
  const w=$('#plwalk');w.innerHTML=opts;w.value=(st.settings.find(x=>x.id==='walkin')||{}).pl||'';w.disabled=!st.edit;
}
async function renamePl(p,val){
  const nn=val.trim();
  if(!nn||nn===p.name){st.plRen=null;return plTab()}
  if(st.pls.some(x=>x.id!==p.id&&x.name.toLowerCase()===nn.toLowerCase()))return say('A price list with that name already exists.',1);
  try{await st.db.doc('pricelists/'+p.id).update({name:nn});say('Price list renamed.')}
  catch(e){say('Could not rename. Try again.',1)}
  st.plRen=null;plTab();
}
/** Label for whether a price list is for retail or wholesale. */
const plKind=p=>p.kind==='wholesale'?'Wholesale':'Retail';
function openPl(p){
  st.plEdit=p.id;
  $('#prkind').value=p.kind==='wholesale'?'wholesale':'retail';$('#prkind').disabled=!st.edit;
  $('#cname').textContent=__(st.edit?'Edit prices: :name':'Prices: :name',{name:p.name});
  $('#cstat').textContent='';
  priceGrid($('#prgrid'),'pr-',p,!st.edit);
  $('#savePr').hidden=!st.edit;
  $('#cdlg').showModal();
}
$('#addPl').onclick=()=>{$('#npstat').textContent='';$('#plkind').value='retail';priceGrid($('#npgrid'),'np-',null,false);$('#npdlg').showModal();$('#plnew').focus()};
$('#closeNp').onclick=()=>$('#npdlg').close();
$('#saveNp').onclick=async()=>{
  const n=$('#plnew').value.trim();
  if(!n)return say('Enter a name for the price list.',1);
  if(st.pls.some(x=>x.name.toLowerCase()===n.toLowerCase()))return say('A price list with that name already exists.',1);
  if(!st.db)return say('Saving is not available here.',1);
  const g=readGrid('np-');
  if(g.err)return say(g.err,1);
  const data={name:n,kind:$('#plkind').value,prices:g.prices,at:Date.now()};
  try{await st.db.collection('pricelists').add(data);$('#plnew').value='';$('#npdlg').close();say('Price list added.')}
  catch(e){say('Could not save. Try again.',1)}
};
$('#plwalk').onchange=()=>{if(st.db)st.db.doc('settings/walkin').set({pl:$('#plwalk').value}).catch(()=>say('Could not save. Try again.',1))};
const mkb=(t,f)=>{const b=document.createElement('button');b.className='x';b.textContent=t;b.onclick=f;return b};
const adjSigned=a=>a.type==='debit'?num(a.amount):-num(a.amount);
// Adjustments whose sale still exists. Ones left behind by a removed sale no longer count in balances or profit.
function adjsOk(){const ids=new Set(st.sales.map(s=>s.id));return st.adjs.filter(a=>ids.has(a.sale))}
function adjBySale(){const m={};st.adjs.forEach(a=>m[a.sale]=(m[a.sale]||0)+adjSigned(a));return m}
const fs=v=>(v>0?'+':v<0?'−':'')+fm(Math.abs(v));
function openAdjEdit(a){const sale=st.sales.find(x=>x.id===a.sale);if(!sale)return say('The sale for this adjustment no longer exists.',1);openAdj(sale,a)}
function netEx(){const sale=st.sales.find(x=>x.id===st.adjSale);if(!sale)return 0;return (adjBySale()[sale.id]||0)-(st.adjEd?adjSigned(st.adjEd):0)}
function openAdj(sale,ed){
  st.adjSale=sale.id;st.adjEd=ed||null;
  $('#adjdlg').querySelector('h2').textContent=ed?'Edit adjustment':'Adjust sale';$('#saveAdj').textContent=ed?'Save changes':'Save adjustment';
  const net=netEx();
  $('#adjinfo').textContent=__('Sale of :date',{date:sale.date})+' · '+custName(sale.cust)+' · '+pil(sale)+' '+fm(sale.qty)+' '+sale.unit+' · '+__('total :amount',{amount:fm(sale.total)})+(net?' · '+__('adjusted :amount',{amount:fs(net)}):'')+' · '+__('current value :amount',{amount:fm(num(sale.total)+net)});
  $('#adjstat').textContent='';$('#adjtype').value=ed?ed.type:'credit';$('#adjamt').value=ed?ed.amount:'';$('#adjwhy').value=ed?(ed.reason||''):'';$('#adjdate').value=ed?ed.date:$('#date').value;$('#adjafter').textContent='';
  $('#adjdl').hidden=!ed;$('#adjdtxt').hidden=!!ed;$('#adjdtxt').textContent=__('Date: :date',{date:$('#date').value});
  $('#adjdlg').showModal();$('#adjamt').focus();
}
function adjAfter(){
  const sale=st.sales.find(x=>x.id===st.adjSale);if(!sale)return;
  const net=netEx(),a=num($('#adjamt').value),v=num(sale.total)+net+($('#adjtype').value==='debit'?a:-a);
  $('#adjafter').textContent=a>0?__('Sale value after this adjustment: :amount.',{amount:fm(v)}):'';
}
$('#adjtype').onchange=$('#adjamt').oninput=adjAfter;
$('#closeAdj').onclick=()=>$('#adjdlg').close();
$('#saveAdj').onclick=async e=>{
  const sale=st.sales.find(x=>x.id===st.adjSale);if(!sale)return;
  const type=$('#adjtype').value,a=num($('#adjamt').value),why=$('#adjwhy').value.trim(),net=netEx(),dt=$('#adjdate').value;
  if(!dt)return say('Pick the date.',1);
  if(a<=0)return say('Enter the amount.',1);
  if(!why)return say('Enter the reason for the adjustment.',1);
  if(type==='credit'&&a>num(sale.total)+net+1e-9)return say(__('A credit cannot be more than the current value of the sale (:amount).',{amount:fm(num(sale.total)+net)}),1);
  if(st.adjEd){
    if(!st.db)return say('Saving is not available here.',1);
    e.target.disabled=true;
    try{await st.db.doc('adjustments/'+st.adjEd.id).update({date:dt,type,amount:a,reason:why});$('#adjdlg').close();say('Adjustment updated.')}
    catch(x){say('Could not save. Check your connection and try again.',1)}
    e.target.disabled=false;return;
  }
  const ok=await save('adjustments',{sale:sale.id,cust:sale.cust,rep:sale.rep||'',date:dt,type,amount:a,reason:why},e.target);
  if(ok)$('#adjdlg').close();
};
function unpaidBySale(){
  const un={},pool={},adj=adjBySale();
  st.pays.forEach(p=>{pool[p.cust]=(pool[p.cust]||0)+num(p.amount)});
  // A customer's opening balance is their oldest debt, so payments clear it before any sale.
  st.cust.forEach(c=>{if(pool[c.id]>0)pool[c.id]=Math.max(0,pool[c.id]-num(c.ob))});
  st.sales.slice().sort((a,b)=>byNew(b,a)).forEach(s=>{
    let due=Math.max(0,num(s.total)+(adj[s.id]||0)-num(s.paid));
    if(s.cust&&pool[s.cust]>0){const a=Math.min(due,pool[s.cust]);pool[s.cust]-=a;due-=a}
    un[s.id]=due;
  });
  return un;
}
function repTab(){
  const f=$('#rpfrom').value,t=$('#rpto').value,inR=d=>(!f||d>=f)&&(!t||d<=t);
  const sel=$('#rpsel'),keep=sel.value;
  sel.innerHTML='<option value="">All sales reps</option>'+st.reps.slice().sort((a,b)=>a.name.localeCompare(b.name)).map(r=>'<option value="'+r.id+'">'+esc(r.name)+'</option>').join('');
  if([...sel.options].some(o=>o.value===keep))sel.value=keep;
  const pick=sel.value;
  const un=unpaidBySale(),m={};
  st.reps.forEach(r=>m[r.id]={r,list:[],sold:0,bal:0,dr:0,cr:0,adjN:0});
  const ab=adjBySale();
  st.sales.filter(s=>s.rep&&m[s.rep]&&inR(s.date)).forEach(s=>{const x=m[s.rep];x.list.push(s);x.sold+=num(s.total);x.bal+=un[s.id]||0;x.adjN+=ab[s.id]||0});
  adjsOk().filter(a=>a.rep&&m[a.rep]&&inR(a.date)).forEach(a=>{if(a.type==='debit')m[a.rep].dr+=num(a.amount);else m[a.rep].cr+=num(a.amount)});
  const el=$('#replist');el.innerHTML='';
  const rows=Object.values(m).filter(x=>!pick||x.r.id===pick).sort((a,b)=>b.sold-a.sold||a.r.name.localeCompare(b.r.name));
  if(!rows.length){el.innerHTML='<div class="msg">No sales reps yet.</div>';return}
  const tb=document.createElement('table');
  tb.innerHTML='<tr><th>Sales rep</th><th>Sales</th><th>Total sales</th><th>Debits</th><th>Credits</th><th>Received</th><th>Balance</th><th></th></tr>';
  const rp=pageOf('replist',rows.length);
  rows.slice((rp-1)*PS,rp*PS).forEach(x=>{
    const id=x.r.id,open=st.repOpen.has(id)||pick===id,tr=document.createElement('tr');
    {
      tr.innerHTML='<td>'+(open?'▾ ':'▸ ')+esc(x.r.name)+'<br><small>'+esc(__('Cold room: :room',{room:(crOf(x.r.cr)||{}).name||__('not set')}))+'</small></td><td>'+x.list.length+'</td><td>'+fm(x.sold)+'</td><td>'+fm(x.dr)+'</td><td>'+fm(x.cr)+'</td><td>'+fm(x.sold+x.adjN-x.bal)+'</td><td>'+fm(x.bal)+'</td>';
      tr.style.cursor='pointer';
      tr.onclick=e=>{if(e.target.tagName==='BUTTON')return;st.repOpen.has(id)?st.repOpen.delete(id):st.repOpen.add(id);repTab()};
      const a=document.createElement('td');
      if(st.edit){
        a.append(mkb('Edit',()=>openEr(x.r)));
        if(!st.sales.some(s=>s.rep===id))a.append(mkb('Remove',e=>removeRep(e,x.r)));
      }
      tr.append(a);
    }
    tb.append(tr);
    if(open){
      const d=document.createElement('tr'),c=document.createElement('td'),box=document.createElement('div');
      c.colSpan=8;box.className='wrap';box.id='repbox-'+id;
      const ls=x.list.slice().sort(byNew);
      fill(box,['Date','Customer','Item','Qty','Price','Total','Paid','Balance'],ls.map(s=>[esc(s.date),esc(custName(s.cust)),esc(pil(s)),fm(s.qty)+' '+esc(s.unit),fm(s.price),fm(s.total),fm(s.paid),fm(un[s.id]||0)]),ls.map(s=>'sales/'+s.id));
      c.append(box);
      const ra=adjsOk().filter(a=>a.rep===id&&inR(a.date)).sort(byNew);
      if(ra.length){const h=document.createElement('h3');h.textContent='Credits and debits affecting this sales rep';h.style.cssText='font-size:.95rem;margin:12px 0 4px';const b2=document.createElement('div');b2.className='wrap';b2.id='repadj-'+id;c.append(h,b2);
        fill(b2,['Date','Customer','Sale','Type','Amount','Reason'],ra.map(a=>{const sl=st.sales.find(z=>z.id===a.sale);return [esc(a.date),esc(custName(a.cust)),sl?esc(sl.date+' '+pil(sl)):'–',a.type==='debit'?'Debit':'Credit',fm(a.amount),esc(a.reason||'')]}));}
      d.append(c);tb.append(d);
    }
  });
  el.append(tb);
  pager(el,'replist',rows.length,live);
}
async function renameRep(r,val,cr){
  const nn=val.trim();
  if(!nn)return say('Enter the sales rep name.',1);
  if(!cr)return say('Choose the cold room for this sales rep.',1);
  if(nn===r.name&&cr===(r.cr||'')){$('#erdlg').close();return}
  if(st.reps.some(x=>x.id!==r.id&&x.name.toLowerCase()===nn.toLowerCase()))return say('A sales rep with that name already exists.',1);
  try{await st.db.doc('reps/'+r.id).update({name:nn,cr});$('#erdlg').close();say('Sales rep saved.')}
  catch(e){say('Could not save. Try again.',1)}
}
function openEr(r){
  st.repEd=r.id;$('#erstat').textContent='';$('#eradd').value=r.name;$('#ercr').value=r.cr||'';
  $('#erdlg').showModal();$('#eradd').focus();
}
$('#closeEr').onclick=()=>$('#erdlg').close();
$('#saveEr').onclick=async()=>{
  const r=st.reps.find(x=>x.id===st.repEd);if(!r)return $('#erdlg').close();
  await renameRep(r,$('#eradd').value,$('#ercr').value);
};
function removeRep(e,r){
  const b=e.target;
  if(!b.dataset.a){b.dataset.a=1;b.textContent='Tap again';setTimeout(()=>{delete b.dataset.a;b.textContent='Remove'},3000);return}
  st.db.doc('reps/'+r.id).delete().catch(()=>say('Could not remove. Try again.',1));
}
$('#addRep').onclick=async()=>{
  const n=$('#repadd').value.trim();
  if(!n)return say('Enter the sales rep name.',1);
  if(st.reps.some(x=>x.name.toLowerCase()===n.toLowerCase()))return say('That sales rep is already in the list.',1);
  if(!$('#repcr').value)return say('Choose the cold room for this sales rep.',1);
  if(!st.db)return say('Saving is not available here.',1);
  try{await st.db.collection('reps').add({name:n,cr:$('#repcr').value,at:Date.now()});$('#repadd').value='';$('#rpdlg').close();say('Sales rep added.')}
  catch(e){say('Could not save. Try again.',1)}
};
$('#openRep').onclick=()=>{$('#repstat').textContent='';$('#rpdlg').showModal();$('#repadd').focus()};
$('#closeRep').onclick=()=>$('#rpdlg').close();
$('#rpfrom').onchange=$('#rpto').onchange=$('#rpsel').onchange=repTab;
function custTab(){
  const el=$('#culist');el.innerHTML='';
  const bal={};
  balances().forEach(b=>bal[b.id]=b);
  const fillSel=(id,first,items)=>{const s=$('#'+id),k=s.value;s.innerHTML='<option value="">'+first+'</option>'+items.map(i=>'<option value="'+i.id+'">'+esc(i.name)+'</option>').join('');if(items.some(i=>i.id===k))s.value=k};
  fillSel('cfrep','All sales reps',st.reps.slice().sort((a,b)=>a.name.localeCompare(b.name)));
  fillSel('cfpl','All price lists',st.pls.slice().sort((a,b)=>a.name.localeCompare(b.name)));
  const q=$('#cfq').value.trim().toLowerCase(),frep=$('#cfrep').value,fpl=$('#cfpl').value,fb=$('#cfbal').value,fa=$('#cfact').value;
  const keep=c=>{
    const b=bal[c.id]||{sold:0,paid:0},owe=b.sold-b.paid;
    return (!q||c.name.toLowerCase().includes(q)||String(c.phone||'').toLowerCase().includes(q))&&(!frep||c.rep===frep)&&(!fpl||(c.pl||'')===fpl)&&(!fa||(fa==='on')===isActive(c))&&(!fb||(fb==='owing'&&owe>0)||(fb==='over'&&c.climit!=null&&owe>c.climit));
  };
  const wb=st.sales.filter(s=>!s.cust).reduce((a,s)=>a+Math.max(0,num(s.total)-num(s.paid)),0),wpl=(st.settings.find(x=>x.id==='walkin')||{}).pl||'';
  const walkShow=false;
  const tb=document.createElement('table');
  tb.innerHTML='<tr><th>Customer</th><th>Phone</th><th>Sales rep</th><th>Price list</th><th>Balance</th><th>Credit limit</th><th>Status</th><th></th></tr>';
  const wid=(st.settings.find(x=>x.id==='walkin')||{}).pl,wp=st.pls.find(x=>x.id===wid);
  const wtr=document.createElement('tr'),wa=document.createElement('td');
  wtr.innerHTML='<td>Walk-in customer (default)</td><td>–</td><td>–</td><td>'+esc(wp?wp.name:'No price list')+'</td><td>'+fm(st.sales.filter(s=>!s.cust).reduce((a,s)=>a+Math.max(0,num(s.total)-num(s.paid)),0))+'</td><td>No limit</td><td>–</td>';
  if(st.edit)wa.append(mkb('Edit',()=>openCu(null,true)));
  wtr.append(wa);if(walkShow)tb.append(wtr);
  const clist=st.cust.filter(keep).sort((a,b)=>a.name.localeCompare(b.name)),cp=pageOf('culist',clist.length);
  clist.slice((cp-1)*PS,cp*PS).forEach(c=>{
    const b=bal[c.id]||{sold:0,paid:0},p=st.pls.find(x=>x.id===c.pl),tr=document.createElement('tr');
    tr.innerHTML='<td>'+esc(c.name)+'</td><td>'+esc(c.phone||'–')+'</td><td>'+esc(repName(c.rep))+'</td><td>'+esc(p?p.name:'Walk-in price list')+'</td><td>'+fm(b.sold-b.paid)+'</td><td>'+(c.climit!=null?fm(c.climit):'No limit')+'</td><td'+(isActive(c)?'':' class="warn"')+'>'+esc(__(isActive(c)?'Active':'Switched off'))+'</td>';
    const a=document.createElement('td');
    a.append(mkb('View',()=>openProf(c.id)));
    a.append(mkb('Pay',()=>{$('#pstat').textContent='';$('#pdate').textContent=__('Payment date: :date',{date:$('#date').value});$('#pcust').value=c.id;$('#pcust').disabled=true;$('#pdlg').showModal();payInfo();$('#pamt').focus()}));
    if(st.edit)a.append(mkb('Edit',()=>openCu(c)));
    tr.append(a);tb.append(tr);
  });
  if(tb.rows.length<2)el.innerHTML='<div class="msg">'+(st.cust.length?'No customers match these filters.':'No customers yet. Use the Add customer button to add one.')+'</div>';
  else{el.append(tb);pager(el,'culist',clist.length,live)}
}
function openProf(id){
  st.prof=id;
  ['recv','slau','sales','paysec','mpesa','custsec','prices','repsec','sum','sups','cold','exps','expcat','pnl','usr','rol','chk','reg'].forEach(x=>$('#'+x).hidden=true);
  $('#custprof').hidden=false;
  $('#crSec').textContent='Customers';
  const c=st.cust.find(x=>x.id===id);
  $('#crSub').textContent=c?c.name:'';$('#crSub').hidden=false;$('#crSep2').hidden=false;
  window.scrollTo(0,0);profTab();
}
$('#pfBack').onclick=()=>document.querySelector('nav button[data-t="custsec"]').click();
function openPay(id){$('#pstat').textContent='';$('#pdate').textContent=__('Payment date: :date',{date:$('#date').value});$('#pcust').value=id;$('#pcust').disabled=true;$('#pdlg').showModal();payInfo();$('#pamt').focus()}
$('#pfPay').onclick=()=>{if(st.prof)openPay(st.prof)};
function profTab(){
  if($('#custprof').hidden)return;
  const c=st.cust.find(x=>x.id===st.prof);
  if(!c){$('#pfname').textContent='Customer not found';return}
  const ss=st.sales.filter(x=>x.cust===c.id).sort(byNew),pp=st.pays.filter(x=>x.cust===c.id).sort(byNew);
  const ob=num(c.ob),sold=ss.reduce((a,x)=>a+num(x.total),0),paid=ss.reduce((a,x)=>a+num(x.paid),0)+pp.reduce((a,x)=>a+num(x.amount),0),adjN=adjsOk().filter(a=>a.cust===c.id).reduce((a,x)=>a+adjSigned(x),0),bal=ob+sold+adjN-paid;
  const pl=st.pls.find(x=>x.id===c.pl);
  $('#pfname').textContent=c.name;
  $('#pfinfo').textContent=[c.phone?__('Phone: :phone',{phone:c.phone}):'',__('Sales rep: :rep',{rep:repName(c.rep)}),__('Price list: :list',{list:pl?pl.name:__('default')}),__('Credit limit: :limit',{limit:c.climit!=null?fm(c.climit):__('none')})].filter(Boolean).join(' · ');
  $('#pfstats').innerHTML=[[fm(ob),'Opening balance'],[fm(sold),'Total sold'],[adjN?fs(adjN):'0','Adjustments'],[fm(paid),'Total paid'],[fm(bal),'Balance owed']].map(x=>`<div><b>${x[0]}</b><span>${x[1]}</span></div>`).join('');
  let run=ob;
  const all=evOf(c).map(e=>{run+=e.dr-e.cr;return [esc(e.d),esc(e.desc),e.dr?fm(e.dr):'',e.cr?fm(e.cr):'',fm(run)]}).reverse();
  all.push(['','Opening balance','','',fm(ob)]);
  fill($('#pfsales'),['Date','Description','Charges','Payments','Balance'],all);
}
function evOf(c){
  const ev=[];
  st.sales.filter(x=>x.cust===c.id).forEach(x=>{
    ev.push({d:x.date,at:num(x.at),k:0,ty:'sale',desc:__('Sale: :product',{product:pil(x)})+' '+fm(x.qty)+' '+x.unit+' @ '+fm(x.price),dr:num(x.total),cr:0});
    if(num(x.paid)>0)ev.push({d:x.date,at:num(x.at),k:1,ty:'pay',desc:__('Paid at sale'),dr:0,cr:num(x.paid)});
  });
  st.pays.filter(x=>x.cust===c.id).forEach(x=>ev.push({d:x.date,at:num(x.at),k:1,ty:'pay',desc:__('Payment')+(x.method?' ('+__(x.method)+')':'')+(x.note?' – '+x.note:''),dr:0,cr:num(x.amount)}));
  adjsOk().filter(a=>a.cust===c.id).forEach(a=>{const sl=st.sales.find(x=>x.id===a.sale);ev.push({d:a.date,at:num(a.at),k:a.type==='debit'?0:1,desc:__(a.type==='debit'?'Debit note':'Credit note')+(sl?' ('+__('sale :date :product',{date:sl.date,product:pil(sl)})+')':'')+(a.reason?' – '+a.reason:''),dr:a.type==='debit'?num(a.amount):0,cr:a.type==='debit'?0:num(a.amount)})});
  ev.sort((a,b)=>a.d<b.d?-1:a.d>b.d?1:a.at-b.at||a.k-b.k);
  return ev;
}
function stmtData(){
  const c=st.cust.find(x=>x.id===st.prof);if(!c)return null;
  const f=$('#pffrom').value,t=$('#pfto').value;
  const ev=evOf(c);
  let open=num(c.ob);ev.filter(e=>f&&e.d<f).forEach(e=>open+=e.dr-e.cr);
  let run=open;
  const rows=ev.filter(e=>(!f||e.d>=f)&&(!t||e.d<=t)).map(e=>{run+=e.dr-e.cr;return {...e,bal:run}});
  return {c,f,t,open,rows,close:run,dr:rows.reduce((a,e)=>a+e.dr,0),cr:rows.reduce((a,e)=>a+e.cr,0)};
}
/** Sales in the statement period, by day (or by week for long periods); null when there were no sales. */
function stmtSeries(d){
  const bk=buckets(d.f,d.t,d.rows.map(e=>e.d));if(!bk)return null;
  const sales=bk.keys.map(k=>d.rows.filter(e=>e.ty==='sale'&&bk.keyOf(e.d)===k).reduce((a,e)=>a+e.dr,0));
  if(!sales.some(v=>v))return null;
  return {...bk,sales,sub:__(bk.weekly?':period · by week':':period · by day',{period:__(':from to :to',{from:d.f||bk.keys[0],to:d.t||bk.keys[bk.keys.length-1]})})};
}
/** Total sales (an owed opening balance counts as sales) and total payments in the statement period; null when there were neither. */
function stmtSplit(d){
  const sales=Math.max(d.open,0)+d.rows.filter(e=>e.ty==='sale').reduce((a,e)=>a+e.dr,0),pays=d.rows.filter(e=>e.ty==='pay').reduce((a,e)=>a+e.cr,0);
  if(!sales&&!pays)return null;
  return {sales,pays,sub:__(':from to :to',{from:d.f||__('start'),to:d.t||today()})};
}
$('#pfStmt').onclick=()=>{
  const d=stmtData();if(!d)return;
  $('#sgdlg').close();
  $('#stmsg').textContent='';
  $('#stbody').innerHTML='<h2 style="margin:12px 0 2px">Customer statement</h2>'
   +'<div><b>'+esc(d.c.name)+'</b>'+(d.c.phone?' · '+esc(d.c.phone):'')+'</div>'
   +'<div class="msg">'+esc(__('Period: :from to :to · Generated :today',{from:d.f||__('start'),to:d.t||today(),today:today()}))+'</div>'
   +'<table><thead><tr><th>Date</th><th>Description</th><th>Charges</th><th>Payments</th><th>Balance</th></tr></thead><tbody>'
   +'<tr><td></td><td><i>Opening balance</i></td><td></td><td></td><td>'+fm(d.open)+'</td></tr>'
   +d.rows.map(e=>'<tr><td>'+esc(e.d)+'</td><td>'+esc(e.desc)+'</td><td>'+(e.dr?fm(e.dr):'')+'</td><td>'+(e.cr?fm(e.cr):'')+'</td><td>'+fm(e.bal)+'</td></tr>').join('')
   +'<tr><td></td><td><b>Closing balance</b></td><td><b>'+fm(d.dr)+'</b></td><td><b>'+fm(d.cr)+'</b></td><td><b>'+fm(d.close)+'</b></td></tr></tbody></table>'
   +(d.rows.length?'':'<div class="msg">No transactions in this period.</div>');
  const ch=stmtSeries(d);
  if(ch){
    const c=vcard('Sales',ch.sub);c.style.marginTop='14px';
    lineChart(c,ch.keys,[{n:__('Sales'),v:ch.sales,c:'var(--v1)'}],ch.lab,{peak:true});
    $('#stbody').append(c);
  }
  const sp=stmtSplit(d);
  if(sp){
    const c=vcard('Sales and payments',sp.sub);c.style.marginTop='14px';
    pieChart(c,[{n:__('Sales'),v:sp.sales,c:'var(--v1)'},{n:__('Payments'),v:sp.pays,c:'var(--v3)'}]);
    $('#stbody').append(c);
  }
  $('#stdlg').showModal();
};
document.body.appendChild($('#stdlg'));document.body.appendChild($('#sgdlg'));
$('#pfOpenSg').onclick=()=>$('#sgdlg').showModal();
$('#closeSg').onclick=()=>$('#sgdlg').close();
$('#stClose').onclick=()=>$('#stdlg').close();
function mkPdf(pages){
  const esc1=t=>String(t).replace(/[–—·]/g,'-').replace(/[^\x20-\x7e]/g,'?').replace(/([\\()])/g,'\\$1');
  const objs=[];const add=x=>{objs.push(x);return objs.length};
  add('<< /Type /Catalog /Pages 2 0 R >>');add('');
  const f1=add('<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>');
  const f2=add('<< /Type /Font /Subtype /Type1 /BaseFont /Courier-Bold /Encoding /WinAnsiEncoding >>');
  const kids=[];
  pages.forEach(pg=>{
    const c=pg.map(l=>l.raw!=null?'q '+l.raw+' Q':(l.c?'q '+l.c+' g ':'')+'BT /'+(l.b?'F2':'F1')+' '+(l.z||9)+' Tf '+l.x+' '+l.y+' Td ('+esc1(l.t)+') Tj ET'+(l.c?' Q':'')).join('\n');
    const ci=add('<< /Length '+c.length+' >>\nstream\n'+c+'\nendstream');
    kids.push(add('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 '+f1+' 0 R /F2 '+f2+' 0 R >> >> /Contents '+ci+' 0 R >>'));
  });
  objs[1]='<< /Type /Pages /Kids ['+kids.map(k=>k+' 0 R').join(' ')+'] /Count '+kids.length+' >>';
  let out='%PDF-1.4\n';const off=[];
  objs.forEach((o,i)=>{off.push(out.length);out+=(i+1)+' 0 obj\n'+o+'\nendobj\n'});
  const xr=out.length;
  out+='xref\n0 '+(objs.length+1)+'\n0000000000 65535 f \n'+off.map(o=>String(o).padStart(10,'0')+' 00000 n \n').join('')+'trailer\n<< /Size '+(objs.length+1)+' /Root 1 0 R >>\nstartxref\n'+xr+'\n%%EOF';
  const u=new Uint8Array(out.length);for(let i=0;i<out.length;i++)u[i]=out.charCodeAt(i)&255;
  return u;
}
function stmtPdf(d){
  const CW=5.4,X=40,pad=(t,n)=>String(t).slice(0,n).padEnd(n),rp=(t,n)=>String(t).padStart(n);
  const row=(a,b,c,e,f)=>pad(a,10)+'  '+pad(b,40)+'  '+rp(c,12)+'  '+rp(e,12)+'  '+rp(f,12);
  const lines=[];
  lines.push({t:__('CUSTOMER STATEMENT'),b:1,z:14,gap:10});
  lines.push({t:d.c.name+(d.c.phone?'  '+d.c.phone:''),b:1,z:11});
  lines.push({t:__('Period: :from to :to   Generated: :today',{from:d.f||__('start'),to:d.t||today(),today:today()}),gap:8});
  lines.push({t:row(__('Date'),__('Description'),__('Charges'),__('Payments'),__('Balance')),b:1});
  lines.push({t:row('',__('Opening balance'),'','',fm(d.open))});
  d.rows.forEach(e=>{
    const w=[];let t=e.desc;while(t.length>40){let k=t.lastIndexOf(' ',40);if(k<10)k=40;w.push(t.slice(0,k));t=t.slice(k).trim()}w.push(t);
    w.forEach((x,i)=>lines.push({t:i?row('',x,'','',''):row(e.d,x,e.dr?fm(e.dr):'',e.cr?fm(e.cr):'',fm(e.bal))}));
  });
  lines.push({t:row('',__('Closing balance'),fm(d.dr),fm(d.cr),fm(d.close)),b:1,gap:6});
  if(!d.rows.length)lines.push({t:__('No transactions in this period.')});
  const pages=[];let pg=[],y=800;
  lines.forEach(l=>{
    const z=l.z||9,h=z+5+(l.gap||0);
    if(y-h<50){pages.push(pg);pg=[];y=800}
    y-=h;pg.push({x:X,y,t:l.t,b:l.b,z});
  });
  const ch=stmtSeries(d),CH=220;
  if(ch){
    if(y-CH<50){pages.push(pg);pg=[];y=800}
    pg.push(...pdfLineChart(ch,X,y-14,515,CH-14));y-=CH;
  }
  const sp=stmtSplit(d),PH=190;
  if(sp){
    if(y-PH<50){pages.push(pg);pg=[];y=800}
    pg.push(...pdfPieChart(sp,X,y-14));
  }
  pages.push(pg);
  return mkPdf(pages);
}
/** Draws the statement's sales line, with its highest day marked, as PDF items inside the box whose top-left corner is (x0, top). */
function pdfLineChart(ch,x0,top,W,H){
  const out=[],f=v=>(Math.round(v*100)/100).toString(),cw=z=>z*0.6;
  const S=[{v:ch.sales,rgb:'0.165 0.471 0.839'}];
  out.push({x:x0,y:top-12,t:__('Sales'),b:1,z:11});
  out.push({x:x0,y:top-24,t:ch.sub,z:8,c:'0.45'});
  const L=x0+50,R=x0+W-6,PT=top-40,PB=top-H+14,ph=PT-PB,pw=R-L,n=ch.keys.length;
  const mx=niceMax(Math.max(...ch.sales,1)),Xi=i=>L+(n>1?pw*i/(n-1):pw/2),Yv=v=>PB+v/mx*ph;
  for(let i=0;i<=4;i++){
    const gy=PB+ph*i/4,lb=!i?'0':mx>=10000?(mx*i/4/1000)+'K':fm(mx*i/4);
    out.push({raw:(i?'0.88 0.88 0.85':'0.6 0.6 0.58')+' RG 0.5 w '+L+' '+f(gy)+' m '+R+' '+f(gy)+' l S'});
    out.push({x:f(L-5-lb.length*cw(7)),y:f(gy-2.5),t:lb,z:7,c:'0.45'});
  }
  ch.keys.forEach((k,i)=>{if(showLab(i,n)){const t=k.slice(5),w=t.length*cw(7);out.push({x:f(n>1&&i===n-1?Xi(i)-w:Xi(i)-w/2),y:f(PB-11),t,z:7,c:'0.45'})}});
  S.forEach(s=>{
    const pts=s.v.map((v,i)=>f(Xi(i))+' '+f(Yv(v))+(i?' l':' m')).join(' '),p=s.v.indexOf(Math.max(...s.v)),px=Xi(p),py=Yv(s.v[p]);
    out.push({raw:s.rgb+' RG 1.5 w 1 J 1 j '+pts+' S'});
    out.push({raw:'1 g '+s.rgb+' RG 1.8 w '+f(px+3.5)+' '+f(py)+' m '+[0,1,2,3].map(q=>{const a=Math.PI/2*q,b=a+Math.PI/2,k=0.5523*3.5;return f(px+3.5*Math.cos(a)-k*Math.sin(a))+' '+f(py+3.5*Math.sin(a)+k*Math.cos(a))+' '+f(px+3.5*Math.cos(b)+k*Math.sin(b))+' '+f(py+3.5*Math.sin(b)-k*Math.cos(b))+' '+f(px+3.5*Math.cos(b))+' '+f(py+3.5*Math.sin(b))+' c'}).join(' ')+' b'});
    const lb=fm(s.v[p]),lw=lb.length*cw(8);
    out.push({x:f(px-L<30?px-3:R-px<30?px-lw+3:px-lw/2),y:f(py+8),t:lb,b:1,z:8});
  });
  return out;
}
/** Draws the statement's sales against payments pie, with values and percentages, as PDF items below (x0, top). */
function pdfPieChart(sp,x0,top,W=515){
  const out=[],f=v=>(Math.round(v*100)/100).toString(),r=62,cy=top-40-r,tot=sp.sales+sp.pays;
  const S=[{n:__('Sales'),v:sp.sales,rgb:'0.165 0.471 0.839'},{n:__('Payments'),v:sp.pays,rgb:'0.18 0.62 0.333'}];
  const lab=s=>fm(s.v)+'  -  '+(tot?Math.round(s.v/tot*100):0)+'%',lw=16+5.4*Math.max(...S.map(s=>Math.max(s.n.length,lab(s).length)));
  const ox=x0+Math.max(0,(W-(2*r+40+lw))/2),cx=ox+r,lx=ox+2*r+40;
  const P=t=>[cx+r*Math.sin(t),cy+r*Math.cos(t)];
  out.push({x:x0,y:top-12,t:__('Sales and payments'),b:1,z:11});
  out.push({x:x0,y:top-24,t:sp.sub,z:8,c:'0.45'});
  let t0=0;
  S.forEach(s=>{
    if(s.v<=0)return;
    const t1=t0+s.v/tot*2*Math.PI,n=Math.max(1,Math.ceil((t1-t0)/(Math.PI/2))),st=(t1-t0)/n,k=4/3*Math.tan(st/4)*r;
    let d=(s.v>=tot?'':f(cx)+' '+f(cy)+' m '+P(t0).map(f).join(' ')+' l ');
    if(s.v>=tot)d+=P(t0).map(f).join(' ')+' m ';
    for(let i=0;i<n;i++){
      const a=t0+st*i,b=a+st,[ax,ay]=P(a),[bx,by]=P(b);
      d+=f(ax+k*Math.cos(a))+' '+f(ay-k*Math.sin(a))+' '+f(bx-k*Math.cos(b))+' '+f(by+k*Math.sin(b))+' '+f(bx)+' '+f(by)+' c ';
    }
    out.push({raw:s.rgb+' rg 1 1 1 RG 1.5 w '+d+'b'});
    t0=t1;
  });
  S.forEach((s,i)=>{
    const y=top-58-i*40;
    out.push({raw:s.rgb+' rg '+f(lx)+' '+(y-1)+' 9 9 re f'});
    out.push({x:f(lx+16),y,t:s.n,z:9});
    out.push({x:f(lx+16),y:y-15,t:lab(s),b:1,z:9});
  });
  return out;
}
$('#stPrint').onclick=async()=>{
  const d=stmtData(),m=(t,w)=>{const e=$('#stmsg');e.textContent=t;e.className='msg noprint'+(w?' warn':'')};
  if(!d)return;
  let dl=null;try{dl=await claude.use('downloads')}catch(e){}
  if(!dl)return m('Downloads are not available in this browser.',1);
  try{await dl.save({filename:'statement-'+d.c.name.replace(/[^\w]+/g,'-')+'-'+today()+'.pdf',data:stmtPdf(d)});m('PDF ready.')}
  catch(e){if(!e||e.code!=='declined')m('Could not save the file. Try again.',1)}
};
/** Receiving: the deliveries the filters show, one row each, and their animals on a second sheet. */
$('#rXlsx').onclick=async()=>{
  const m=(t,w)=>{const e=$('#rxmsg');e.textContent=t;e.className='msg'+(w?' warn':'')},lr=st.lr||[];
  if(!lr.length)return m('Nothing found for this selection.',1);
  if(typeof XLSX==='undefined')return m('The Excel tool did not load. Refresh the page and try again.',1);
  let dl=null;try{dl=await claude.use('downloads')}catch(e){}
  if(!dl)return m('Downloads are not available in this browser.',1);
  const r2=x=>Math.round(num(x)*100)/100,row=(h,v)=>Object.fromEntries(h.map((k,i)=>[__(k),v[i]]));
  const DH=['Code','Animal','Date','Supplier','Animals','Live kg','Paid','Per animal','By'];
  const dels=lr.map(l=>row(DH,[l.code,anName(lotAn(l)),l.date,l.supplier||'',num(l.count),r2(l.liveKg),r2(l.cost),num(l.count)?r2(num(l.cost)/num(l.count)):'',l.by||'']));
  const AH=['Delivery','Animal','Date','Supplier','Tag','Gender','Live kg','Status','Carcass kg','Yield'],rc=$('#rcond').value,rq=st.q;
  const anims=[];
  lr.forEach(l=>{
    const tg=l.tags||[],sold=soldLive(l.id);
    (l.weights||[]).forEach((w,i)=>{
      const tag=String(tg[i]||l.code+'-'+(i+1));
      if(rc&&cnd(l,i)!==rc)return;
      if(rq&&!tag.toLowerCase().includes(rq))return;
      const s=st.sl.find(z=>z.lot===l.id&&z.idx===i),sl=s?null:sold.get(i);
      const status=s?(s.condemned?__('Condemned'):__('Slaughtered :date',{date:s.date})):sl?__('Sold live :date',{date:sl.date}):cn(cnd(l,i));
      anims.push(row(AH,[l.code,anName(lotAn(l)),l.date,l.supplier||'',tag,gtxt(l,i),r2(w),status,s&&!s.condemned?r2(s.carcassKg):'',s&&!s.condemned?Math.round(yieldOf(s)*10)/10:'']));
    });
  });
  const wb=XLSX.utils.book_new(),ws1=XLSX.utils.json_to_sheet(dels),ws2=XLSX.utils.json_to_sheet(anims.length?anims:[row(AH,AH.map(()=>''))]);
  ws1['!cols']=[{wch:12},{wch:10},{wch:12},{wch:24},{wch:9},{wch:10},{wch:12},{wch:12},{wch:16}];
  ws2['!cols']=[{wch:12},{wch:10},{wch:12},{wch:24},{wch:14},{wch:9},{wch:10},{wch:24},{wch:11},{wch:8}];
  XLSX.utils.book_append_sheet(wb,ws1,__('Deliveries').slice(0,31));
  XLSX.utils.book_append_sheet(wb,ws2,__('Animals').slice(0,31));
  try{await dl.save({filename:'receiving-'+today()+'.xlsx',data:XLSX.write(wb,{bookType:'xlsx',type:'array'})});m('Excel file ready.')}
  catch(e){if(!e||e.code!=='declined')m('Could not save the file. Try again.',1)}
};
$('#stXlsx').onclick=async()=>{
  const d=stmtData(),m=(t,w)=>{const e=$('#stmsg');e.textContent=t;e.className='msg noprint'+(w?' warn':'')};
  if(!d)return;
  if(typeof XLSX==='undefined')return m('The Excel tool did not load. Refresh the page and try again.',1);
  let dl=null;try{dl=await claude.use('downloads')}catch(e){}
  if(!dl)return m('Downloads are not available in this browser.',1);
  // Column headings in the person's language.
  const H=['Date','Description','Charges','Payments','Balance'].map(h=>__(h)),R5=(a,b,c,e,f)=>({[H[0]]:a,[H[1]]:b,[H[2]]:c,[H[3]]:e,[H[4]]:f});
  const rows=[R5('',__('Opening balance'),'','',Math.round(d.open*100)/100)].concat(d.rows.map(e=>R5(e.d,e.desc,e.dr||'',e.cr||'',Math.round(e.bal*100)/100)),[R5('',__('Closing balance'),d.dr,d.cr,Math.round(d.close*100)/100)]);
  const ws=XLSX.utils.json_to_sheet(rows);ws['!cols']=[{wch:12},{wch:48},{wch:12},{wch:12},{wch:12}];
  const wb=XLSX.utils.book_new();XLSX.utils.book_append_sheet(wb,ws,__('Statement').slice(0,31));
  try{await dl.save({filename:'statement-'+d.c.name.replace(/[^\w]+/g,'-')+'-'+today()+'.xlsx',data:XLSX.write(wb,{bookType:'xlsx',type:'array'})});m('Excel file ready.')}
  catch(e){if(!e||e.code!=='declined')m('Could not save the file. Try again.',1)}
};
function openCu(c,walk){
  st.cuEdit=walk?'__walk':(c?c.id:null);
  $('#cuttl').textContent=c?'Edit customer':'Add customer';
  $('#custat').textContent='';
  $('#cuname').value=c?c.name:'';
  $('#cuphone').value=c&&c.phone?c.phone:'';
  $('#cucl').value=c&&c.climit!=null?c.climit:'';$('#cucl').disabled=!st.edit;
  $('#cuob').value=c&&c.ob!=null?c.ob:'';
  const s=$('#cupl');
  s.innerHTML='<option value="">Use walk-in price list</option>'+st.pls.slice().sort((a,b)=>a.name.localeCompare(b.name)).map(p=>'<option value="'+p.id+'">'+esc(p.name)+'</option>').join('');
  s.value=c&&c.pl?c.pl:'';s.disabled=!st.edit;
  const rs=$('#curep');
  rs.innerHTML='<option value="">Choose a sales rep</option>'+st.reps.slice().sort((a,b)=>a.name.localeCompare(b.name)).map(r=>'<option value="'+r.id+'">'+esc(r.name)+'</option>').join('');
  rs.value=c&&c.rep?c.rep:'';
  $('#cuactive').checked=!c||isActive(c);$('#cuactive').disabled=!!walk||!st.edit;
  ['cuname','cuphone','cucl','curep'].forEach(i=>{$('#'+i).disabled=!!walk||(i==='cucl'&&!st.edit)});
  $('#cuob').disabled=!!c&&!st.edit;
  if(walk){
    $('#cuname').value='Walk-in customer';$('#cuphone').value='';$('#cucl').value='';$('#curep').value='';
    $('#cupl').value=(st.settings.find(x=>x.id==='walkin')||{}).pl||'';
    $('#cuttl').textContent='Walk-in customer';
  }
  $('#cudlg').showModal();$('#cuname').focus();
}
$('#cfq').oninput=$('#cfrep').onchange=$('#cfpl').onchange=$('#cfbal').onchange=$('#cfact').onchange=custTab;
$('#openCu').onclick=()=>openCu(null);
$('#closeCu').onclick=()=>$('#cudlg').close();
$('#saveCu').onclick=async e=>{
  const nm=$('#cuname').value.trim(),editing=st.cuEdit;
  if(editing==='__walk'){
    if(!st.db)return say('Saving is not available here.',1);
    e.target.disabled=true;
    try{await st.db.doc('settings/walkin').set({pl:$('#cupl').value});$('#cudlg').close();say('Walk-in price list updated.')}
    catch(err){say('Could not save. Try again.',1)}
    e.target.disabled=false;
    return;
  }
  if(!nm)return say('Enter the customer name.',1);
  if(st.cust.some(x=>x.id!==editing&&x.name.toLowerCase()===nm.toLowerCase()))return say('A customer with that name already exists.',1);
  if(!st.db)return say('Saving is not available here.',1);
  const rep=$('#curep').value;
  if(!rep)return say('Choose a sales rep for this customer. Add sales reps in the Sales reps tab first.',1);
  const data={name:nm,phone:$('#cuphone').value.trim(),rep};
  if(!$('#cuob').disabled){
    const ob=$('#cuob').value;
    if(ob==='')return say('Enter the opening balance (0 if the customer owes nothing).',1);
    if(num(ob)<0)return say('Opening balance cannot be less than zero.',1);
    data.ob=num(ob);
  }
  if(st.edit){
    data.active=$('#cuactive').checked;
    data.pl=$('#cupl').value;
    const cl=$('#cucl').value;
    if(cl!==''&&num(cl)<0)return say('Credit limit cannot be less than zero.',1);
    data.climit=cl===''?null:num(cl);
  }
  e.target.disabled=true;
  try{
    if(editing)await st.db.doc('customers/'+editing).update(data);
    else await st.db.collection('customers').add({...data,at:Date.now()});
    $('#cudlg').close();
    say(editing?'Customer updated.':'Customer added.');
  }catch(err){say('Could not save. Try again.',1)}
  e.target.disabled=false;
};
function syncRep(){
  const id=$('#lcust').value,c=id&&id!=='__new'?st.cust.find(x=>x.id===id):null,r=$('#lrep');
  if(c&&c.rep&&st.reps.some(x=>x.id===c.rep)){r.value=c.rep;r.disabled=true}
  else{if(r.disabled)r.value='';r.disabled=false}
}
function custBal(id){const b=balances().find(x=>x.id===id);return b?b.sold-b.paid:0}
function creditInfo(){
  const id=$('#lcust').value,e=$('#lcredit'),c=id&&id!=='__new'?st.cust.find(x=>x.id===id):null;
  if(!c){e.textContent='';e.className='msg';return}
  const bal=custBalEx(id),lim=c.climit,total=saleTotal();
  const paid=$('#lpaid').value===''?0:num($('#lpaid').value),after=bal+Math.max(0,total-paid);
  let t=__('Balance owed: :amount.',{amount:fm(bal)});
  if(lim!=null){t+=' '+__('Credit limit: :limit. Available: :available.',{limit:fm(lim),available:fm(Math.max(0,lim-bal))});if(total>0)t+=' '+__('After this sale: :amount.',{amount:fm(after)})}
  e.className='msg'+(lim!=null&&after>lim+1e-9?' warn':'');
  e.textContent=t;
}
$('#lpaid').oninput=creditInfo;
function payTab(){
  payInfo();
  const f=$('#pfrom').value,t=$('#pto').value,inR=d=>(!f||d>=f)&&(!t||d<=t);
  const ps=st.pays.filter(p=>inR(p.date)).sort(byNew);
  const owed=balances().reduce((a,b)=>a+Math.max(0,b.sold-b.paid),0);
  $('#pstats').innerHTML=[[fm(ps.reduce((a,p)=>a+num(p.amount),0)),'Payments received'],[ps.length,'Payments'],[fm(owed),'Owed by customers']].concat(['Cash','Mobile money','Bank','Other'].map(m=>[fm(ps.filter(p=>(p.method||'Other')===m).reduce((a,p)=>a+num(p.amount),0)),__('Paid by :method',{method:lc(__(m))})])).map(x=>`<div><b>${x[0]}</b><span>${x[1]}</span></div>`).join('');
  fill($('#listP'),['Date','Customer','Amount','Method','Note'],ps.map(p=>[esc(p.date),esc(custName(p.cust)),fm(p.amount),esc(p.method),esc(p.note||'–')]),ps.map(p=>'payments/'+p.id),null,i=>st.edit?mkb('Edit',()=>openPayEdit(ps[i])):document.createTextNode(''));
}
function payInfo(){
  const id=$('#pcust').value,e=$('#pinfo');
  if(!id){e.textContent='';e.className='msg';return}
  const ep=st.editPay,bal=custBal(id)+(ep&&ep.cust===id?num(ep.amount):0),a=num($('#pamt').value),after=bal-a;
  let t=__('Outstanding balance: :amount.',{amount:fm(bal)});
  if(a>0)t+=' '+(after<-1e-9?__('After this payment: :amount overpaid (credit).',{amount:fm(-after)}):__('Expected balance after payment: :amount.',{amount:fm(after)}));
  e.className='msg'+(a>0&&after<-1e-9?' warn':'');
  e.textContent=t;
}
$('#pcust').onchange=$('#pamt').oninput=payInfo;
$('#pfrom').onchange=$('#pto').onchange=payTab;
['openCk','openUs','openRl','openR','openS','openL','openP','openCu','openRep','addPl','openSup','openCr','openEx','openEc','openPv','openAn','openRsn'].forEach(id=>$('#'+id).classList.add('fab'));
['input','change'].forEach(ev=>document.addEventListener(ev,e=>{if(e.target.closest&&e.target.closest('.filters'))st.pg={}},true));
setTimeout(()=>{if(!st.got)say('Cannot reach saved data yet. Entries may be out of date.',1)},10000);
(async()=>{
  try{
    const [db,user]=await Promise.all([claude.use('db'),claude.use('user')]);
    if(!db){say('Sign in to save and see records.',1);return}
    st.raw=db;st.db=guardDb(db);st.user=user;
    if(user){try{st.admin=!!(await user.canEdit())}catch(e){}try{const m=await user.me();st.me=m.name||'Staff';st.meId=m.id||null}catch(e){}}
    applyRole();
    const sub=(col,key)=>db.collection(col).onSnapshot(s=>{st[key]=s.docs.map(d=>({id:d.id,...d.data()}));st.got=1;if(key==='settings'){st.settingsGot=1;applyRole();migrateDefaultRole()}say('Connected. Records are shared with all staff.');live()},e=>say(__('Could not load records (:code).',{code:e.code||'error'}),1));
    sub('animals','ans');sub('adjreasons','rsns');sub('providers','pvs');sub('slfees','fees');sub('feepays','fps');sub('lots','lots');sub('slaughters','sl');sub('suppliers','sups');sub('customers','cust');sub('sales','sales');sub('payments','pays');sub('pricelists','pls');sub('settings','settings');sub('reps','reps');sub('coldrooms','crs');sub('expcats','ecs');sub('adjustments','adjs');sub('stockadj','sadj');sub('checkitems','chi');sub('checkdone','chd');
    db.collection('staff').onSnapshot(s=>{st.staff=s.docs.map(d=>({id:d.id,...d.data()}));st.staffGot=1;applyRole();live();migrateDefaultRole()},()=>{st.staffGot=1;applyRole()});
    db.collection('roles').onSnapshot(s=>{st.roles=s.docs.map(d=>({id:d.id,...d.data()}));applyRole();live()},()=>{});
    db.collection('staffseen').onSnapshot(s=>{st.seen=s.docs.map(d=>({id:d.id,...d.data()}));const m=st.seen.find(x=>x.id===st.meId);if(st.meId&&!st.seenW&&(!m||Date.now()-num(m.at)>864e5)){st.seenW=1;db.doc('staffseen/'+st.meId).set({at:Date.now()}).catch(()=>{})}st.seenGot=1;usrTab();migrateDefaultRole()},()=>{});sub('transfers','trs');sub('expenses','exs');
  }catch(e){say('Saving is not available here.',1)}
})();
live();
