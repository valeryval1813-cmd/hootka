<?php
declare(strict_types=1);
session_start();
$_SESSION['hootka_token'] ??= bin2hex(random_bytes(24));
$token=$_SESSION['hootka_token'];
session_write_close();
$storage=__DIR__.'/storage';
$defaults=[
['q'=>'¿Qué dispositivo conecta distintas redes?','a'=>['Switch','Router','Monitor','Teclado'],'correct'=>1,'seconds'=>20],
['q'=>'¿Qué significa LAN?','a'=>['Red de área local','Red mundial','Lenguaje de acceso','Línea analógica'],'correct'=>0,'seconds'=>20],
['q'=>'¿Qué comando comprueba la conectividad?','a'=>['mkdir','copy','ping','format'],'correct'=>2,'seconds'=>20],
['q'=>'¿Cuál es una dirección IPv4 privada?','a'=>['8.8.8.8','1.1.1.1','200.1.2.3','192.168.1.10'],'correct'=>3,'seconds'=>20],
['q'=>'¿Qué servicio traduce nombres de dominio a IP?','a'=>['DNS','USB','HTML','FTP'],'correct'=>0,'seconds'=>20]
];
function fail(string $m): never {throw new RuntimeException($m);}
function reply(array $r,int $status=200): never {http_response_code($status);header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');echo json_encode($r,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);exit;}
function questions($input): array {
 if(!is_array($input)||count($input)<1||count($input)>50)fail('Agrega de 1 a 50 preguntas.');
 $out=[];foreach($input as $q){$text=trim((string)($q['q']??''));$a=$q['a']??[];$c=$q['correct']??-1;$s=(int)($q['seconds']??20);
 if(!$text||strlen($text)>500||!is_array($a)||count($a)!==4||!is_int($c)||$c<0||$c>3||$s<5||$s>120)fail('Revisa los datos de cada pregunta.');
 $a=array_map(fn($v)=>trim((string)$v),array_values($a));foreach($a as $v)if(!$v||strlen($v)>250)fail('Completa las cuatro opciones.');
 $out[]=['q'=>$text,'a'=>$a,'correct'=>$c,'seconds'=>$s];}return $out;
}
function viewRoom(array $r,string $token): array {
 $host=hash_equals($r['host'],$token);$me=$r['players'][$token]??null;
 if(!$host&&!$me)fail('Primero únete a la sala.');
 $q=$r['questions'][$r['index']]??null;$answer=$me['answers'][$r['index']]??null;
 $rank=[];foreach($r['players'] as $p)$rank[]=['name'=>$p['name'],'score'=>$p['score']];
 usort($rank,fn($a,$b)=>$b['score']<=>$a['score']?:strcmp($a['name'],$b['name']));
 $answered=0;foreach($r['players'] as $p)if(isset($p['answers'][$r['index']]))$answered++;
 $question=$q?['q'=>$q['q'],'a'=>$q['a'],'seconds'=>$q['seconds']]:null;
 if($q&&in_array($r['phase'],['review','finished'],true))$question['correct']=$q['correct'];
 return ['code'=>$r['code'],'host'=>$host,'phase'=>$r['phase'],'index'=>$r['index'],'total'=>count($r['questions']),'question'=>$question,'deadline'=>$r['deadline'],'serverTime'=>microtime(true),'rank'=>$rank,'answered'=>$answered,'count'=>count($rank),'me'=>$me?['name'=>$me['name'],'score'=>$me['score'],'answer'=>$answer]:null];
}
if(isset($_GET['api'])){
 try{
  if($_SERVER['REQUEST_METHOD']!=='POST')reply(['error'=>'Método no permitido'],405);
  $raw=file_get_contents('php://input',false,null,0,150000);$d=json_decode($raw?:'{}',true);if(!is_array($d))fail('Datos inválidos.');
  $action=$d['action']??'state';
  if(!is_dir($storage)&&!mkdir($storage,0750,true)&&!is_dir($storage))fail('No se pudo crear storage.');
  if($action==='create'){
   $qs=questions($d['questions']??$defaults);
   do{$code=(string)random_int(100000,999999);$path="$storage/$code.php";$fp=@fopen($path,'x+');}while(!$fp&&file_exists($path));
   if(!$fp)fail('No se pudo crear la sala.');
   $r=['code'=>$code,'host'=>$token,'phase'=>'lobby','index'=>-1,'deadline'=>0,'questions'=>$qs,'players'=>[]];
  }else{
   $code=(string)($d['code']??'');if(!preg_match('/^[0-9]{6}$/D',$code))fail('PIN inválido.');
   $path="$storage/$code.php";if(!is_file($path))fail('No encontramos esta sala.');
   $fp=fopen($path,'r+');if(!$fp)fail('No se pudo abrir la sala.');
  }
  if(!flock($fp,LOCK_EX)){fclose($fp);fail('Sala ocupada, vuelve a intentar.');}
  try{
   if($action!=='create'){
    $contents=stream_get_contents($fp);$r=json_decode(substr($contents,strpos($contents,"\n")+1),true);
    if(!is_array($r))fail('La sala no está disponible.');
   }
   $now=microtime(true);
   if($r['phase']==='question'&&$now>=$r['deadline'])$r['phase']='review';
   $host=hash_equals($r['host'],$token);
   switch($action){
    case 'create':break;
    case 'join':
     if($host)fail('Ya eres anfitrión; usa otro navegador para jugar.');
     if(!isset($r['players'][$token])){
      if($r['phase']!=='lobby')fail('La partida ya empezó.');
      if(count($r['players'])>=100)fail('La sala está llena.');
      $name=trim((string)($d['name']??''));if(!$name||strlen($name)>60)fail('Escribe un nombre de hasta 60 bytes.');
      foreach($r['players'] as $p)if(strcasecmp($p['name'],$name)===0)fail('Ese nombre ya está en uso.');
      $r['players'][$token]=['name'=>$name,'score'=>0,'answers'=>[]];
     }break;
    case 'start':case 'next':
     if(!$host)fail('Solo el anfitrión puede controlar la partida.');
     if($action==='start'&&$r['phase']!=='lobby'||$action==='next'&&$r['phase']!=='review')fail('Acción no disponible.');
     if(!$r['players'])fail('Espera al menos un participante.');
     if($r['index']+1>=count($r['questions'])){$r['phase']='finished';break;}
     $r['index']++;$r['phase']='question';$r['deadline']=$now+$r['questions'][$r['index']]['seconds'];break;
    case 'reveal':
     if(!$host||$r['phase']!=='question')fail('Acción no disponible.');
     $r['phase']='review';break;
    case 'answer':
     if(!isset($r['players'][$token])||$r['phase']!=='question')fail('La pregunta ya cerró.');
     if(($d['index']??-2)!==$r['index'])fail('Esta pregunta ya cambió.');
     $choice=$d['choice']??null;if(!is_int($choice)||$choice<0||$choice>3)fail('Respuesta inválida.');
     $p=&$r['players'][$token];$i=$r['index'];if(!isset($p['answers'][$i])){
      $q=$r['questions'][$i];$points=$choice===$q['correct']?(int)round(500+500*max(0,min(1,($r['deadline']-$now)/$q['seconds']))):0;
      $p['answers'][$i]=['choice'=>$choice,'points'=>$points];$p['score']+=$points;
     }unset($p);
     $all=true;foreach($r['players'] as $p)if(!isset($p['answers'][$i])){$all=false;break;}
     if($all)$r['phase']='review';break;
    case 'state':break;
    default:fail('Acción desconocida.');
   }
   $result=viewRoom($r,$token);
   rewind($fp);ftruncate($fp,0);fwrite($fp,"<?php exit; ?>\n".json_encode($r,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));fflush($fp);
  }finally{flock($fp,LOCK_UN);fclose($fp);}
  reply($result);
 }catch(Throwable $e){reply(['error'=>$e instanceof RuntimeException?$e->getMessage():'Error del servidor.'],400);}
}
?>
<!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Hootka! — Juega en vivo</title>
<style>
:root{--ink:#20133c;--purple:#6b31ea;--pink:#ff4c98;--lime:#d7ff56;--cream:#f9f5ff;--muted:#75668d}*{box-sizing:border-box}body{margin:0;font:600 16px/1.5 system-ui,sans-serif;color:var(--ink);background:var(--cream);min-height:100vh}button,input,select{font:inherit}button{cursor:pointer;border:0}button:disabled{opacity:.5;cursor:not-allowed}.nav{display:flex;align-items:center;justify-content:space-between;padding:20px clamp(18px,5vw,76px);background:white;border-bottom:1px solid #eee6ff}.brand{font-weight:1000;font-size:32px;letter-spacing:-2px;color:var(--purple);transform:rotate(-4deg);background:none}.brand i{color:var(--pink);font-style:normal}.nav span{font-size:13px;background:#f1eaff;padding:8px 14px;border-radius:30px;color:var(--purple)}main{min-height:calc(100vh - 85px);padding:clamp(20px,5vw,70px);max-width:1600px;margin:auto}.hero{display:grid;grid-template-columns:1.15fr 1fr;align-items:center;gap:clamp(25px,6vw,90px);min-height:65vh}.eyebrow{font-size:12px;font-weight:900;letter-spacing:2px;color:var(--purple)}h1{font-size:clamp(48px,7vw,112px);letter-spacing:-.07em;line-height:.93;margin:20px 0}h1 em{color:var(--purple);font-style:normal}h2{font-size:clamp(26px,4vw,46px);letter-spacing:-.04em;line-height:1.1;margin:0 0 18px}h3{margin:0 0 12px}p{color:var(--muted)}.actions{display:flex;flex-wrap:wrap;gap:12px;margin-top:24px}.btn{padding:14px 23px;border-radius:15px;background:var(--purple);color:white;font-weight:900;box-shadow:0 5px 0 #4320ab;transition:transform .12s}.btn:hover{transform:translateY(-2px)}.btn.alt{background:var(--lime);color:var(--ink);box-shadow:0 5px 0 #a8c83c}.btn.ghost{background:white;color:var(--purple);box-shadow:none;border:2px solid #e3d9ff}.card{background:white;border:1px solid #ece4fc;border-radius:28px;padding:clamp(20px,4vw,44px);box-shadow:0 14px 45px #3d166511}.art{background:var(--purple);border-radius:36px;min-height:420px;display:grid;place-items:center;position:relative;overflow:hidden;box-shadow:0 15px 0 #4523ab}.art:before,.art:after{content:'';position:absolute;width:280px;height:280px;background:#ffffff12;border-radius:50%;top:-100px;right:-70px}.art:after{top:auto;right:auto;bottom:-130px;left:-90px}.tiles{display:grid;grid-template-columns:repeat(2,1fr);gap:12px;transform:rotate(-8deg);width:min(75%,330px);z-index:1}.tile{display:grid;place-items:center;aspect-ratio:1;border-radius:24px;font-size:clamp(38px,6vw,72px);box-shadow:0 8px 0 #0002;color:white;font-weight:1000;animation:float 3s ease-in-out infinite}.tile:nth-child(2){animation-delay:.3s}.tile:nth-child(3){animation-delay:.6s}.tile:nth-child(4){animation-delay:.9s}.c0{background:#ed397e}.c1{background:#315ee9}.c2{background:#ffb625;color:#3c2500!important}.c3{background:#18ab78}@keyframes float{50%{transform:translateY(-7px)}}.center{max-width:760px;margin:0 auto;text-align:center}.wide{max-width:1100px;margin:auto}.field{display:grid;gap:7px;text-align:left;margin:14px 0}input,select{min-width:0;width:100%;border:2px solid #e9dff8;border-radius:12px;padding:13px;color:var(--ink);background:#fcfaff}input:focus,select:focus{outline:2px solid var(--purple);outline-offset:1px}.pin{font-size:clamp(55px,10vw,115px);font-weight:1000;letter-spacing:.08em;color:var(--purple);line-height:1}.small{font-size:13px;color:var(--muted)}.editor{display:grid;gap:16px;margin:20px 0}.edititem{border:1px solid #e9dff8;border-radius:17px;padding:18px;text-align:left}.two{display:grid;grid-template-columns:1fr 1fr;gap:10px}.toolbar{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px}.chip{background:#efe7ff;color:var(--purple);padding:8px 14px;border-radius:100px;font-weight:900}.players{display:flex;gap:8px;flex-wrap:wrap;justify-content:center;margin:20px 0}.players span{padding:9px 15px;border-radius:12px;background:#f0eaff}.question{font-size:clamp(28px,5vw,64px);line-height:1.12;letter-spacing:-.035em;margin:28px 0}.answers{display:grid;grid-template-columns:1fr 1fr;gap:16px}.answer{min-height:clamp(100px,20vh,210px);padding:20px;border-radius:20px;color:white;text-align:left;font-size:clamp(19px,3vw,34px);font-weight:900;box-shadow:0 7px 0 #0002;display:flex;align-items:center;gap:18px;overflow-wrap:anywhere}.answer b{font-size:1.4em}.answer.correct{outline:5px solid #152a19;outline-offset:3px}.answer.selected{outline:5px solid var(--ink);outline-offset:3px}.timer{height:12px;border-radius:12px;background:#e8ddff;overflow:hidden;margin:16px 0}.timer i{display:block;height:100%;background:linear-gradient(90deg,var(--pink),var(--purple));transition:width .25s}.rank{display:grid;gap:9px;margin:22px 0;text-align:left}.rank div{display:flex;gap:15px;align-items:center;background:#f4eeff;border-radius:14px;padding:14px 18px}.rank strong{margin-left:auto;color:var(--purple)}.error{color:#ad174a;background:#ffebf1;padding:12px;border-radius:12px;margin-bottom:16px;display:none}.error.show{display:block}.podium{font-size:72px}.status{color:var(--purple);font-weight:900}.hidden{display:none!important}@media(max-width:760px){.hero{grid-template-columns:1fr}.art{min-height:300px}.two{grid-template-columns:1fr}.answers{gap:10px}.answer{min-height:120px;padding:12px;gap:8px}.nav{padding:13px 18px}main{padding:20px 14px}.card{border-radius:20px}.pin{letter-spacing:.04em}}@media(prefers-reduced-motion:reduce){*{animation:none!important;transition:none!important}}
</style></head><body><nav class="nav"><button class="brand" id="home">Hootka<i>!</i></button><span>● JUEGO EN VIVO</span></nav><main><div id="error" class="error" role="alert"></div><div id="app"></div></main>
<script>
const DEFAULTS=<?=json_encode($defaults,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;
const app=document.getElementById('app'),err=document.getElementById('error');
let room=null,editor=structuredClone(DEFAULTS),busy=false,signature='',offset=0,screen='home',polling=false,noticeTimer;
const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const shapes=['▲','◆','●','■'];
function error(m){err.textContent=m;err.classList.add('show');clearTimeout(noticeTimer);noticeTimer=setTimeout(()=>err.classList.remove('show'),5500)}
async function api(action,extra={}){let response=await fetch('?api=1',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action,code:room?.code,...extra}),cache:'no-store'});let data=await response.json();if(!response.ok||data.error)throw Error(data.error||'Error de conexión');return data}
function sync(r){room=r;offset=r.serverTime-Date.now()/1000;sessionStorage.setItem('hootka-room',r.code);screen='room';renderRoom()}
async function act(action,extra={}){if(busy)return;busy=true;try{sync(await api(action,extra))}catch(e){error(e.message)}finally{busy=false}}
function leave(){room=null;signature='';sessionStorage.removeItem('hootka-room');showHome()}
document.getElementById('home').onclick=()=>{if(!room||confirm('¿Salir de esta vista? Puedes volver con el PIN y la misma sesión.'))leave()};
function showHome(){screen='home';app.innerHTML='<section class="hero"><div><div class="eyebrow">APRENDE. COMPITE. GANA.</div><h1>¡Que empiece<br>el <em>juego!</em></h1><p>Crea cuestionarios, reta a tus amigos y conquista el ranking en tiempo real. Una sala, un PIN, diversión para todos.</p><div class="actions"><button class="btn" id="create">Crear partida ↗</button><button class="btn alt" id="join">Unirme con PIN</button></div><p class="small">Sin instalar nada en los equipos de los participantes.</p></div><div class="art"><div class="tiles">'+shapes.map((s,i)=>'<div class="tile c'+i+'">'+s+'</div>').join('')+'</div></div></section>';document.getElementById('create').onclick=showEditor;document.getElementById('join').onclick=showJoin}
function showJoin(){screen='join';app.innerHTML='<section class="card center"><div class="eyebrow">ENTRA A LA PARTIDA</div><h2>¡Tu turno!</h2><form id="joinForm"><label class="field">PIN de la sala<input name="pin" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" placeholder="000000" required></label><label class="field">Tu nombre<input name="name" maxlength="30" placeholder="Escribe tu apodo" required></label><button class="btn alt" type="submit">Entrar al juego</button></form><div class="actions" style="justify-content:center"><button class="btn ghost" id="back">Volver</button></div></section>';document.getElementById('back').onclick=showHome;document.getElementById('joinForm').onsubmit=e=>{e.preventDefault();const f=new FormData(e.target);act('join',{code:f.get('pin'),name:f.get('name')})}}
function showEditor(){screen='editor';app.innerHTML='<section class="card wide"><div class="toolbar"><div><div class="eyebrow">TU CUESTIONARIO</div><h2>Crea el desafío</h2></div><button class="btn ghost" id="back">Volver</button></div><p>Edita las preguntas de ejemplo o crea las tuyas. Marca la opción correcta y el tiempo.</p><div id="items" class="editor"></div><div class="actions"><button class="btn ghost" id="add">+ Agregar pregunta</button><button class="btn" id="launch">Crear sala</button></div></section>';document.getElementById('back').onclick=showHome;document.getElementById('add').onclick=()=>{if(editor.length>=50)return error('Máximo 50 preguntas');editor.push({q:'',a:['','','',''],correct:0,seconds:20});drawEditor()};document.getElementById('launch').onclick=()=>act('create',{questions:editor});drawEditor()}
function drawEditor(){let root=document.getElementById('items');root.innerHTML=editor.map((q,i)=>'<div class="edititem"><div class="toolbar"><h3>Pregunta '+(i+1)+'</h3><button class="btn ghost" data-del="'+i+'">Eliminar</button></div><label class="field">Enunciado<input data-i="'+i+'" data-k="q" value="'+esc(q.q)+'"></label><div class="two">'+q.a.map((a,j)=>'<label class="field">Opción '+(j+1)+'<input data-i="'+i+'" data-k="a" data-j="'+j+'" value="'+esc(a)+'"></label>').join('')+'</div><div class="two"><label class="field">Respuesta correcta<select data-i="'+i+'" data-k="correct">'+q.a.map((_,j)=>'<option value="'+j+'" '+(j===q.correct?'selected':'')+'>Opción '+(j+1)+'</option>').join('')+'</select></label><label class="field">Tiempo (5–120 s)<input type="number" min="5" max="120" data-i="'+i+'" data-k="seconds" value="'+q.seconds+'"></label></div></div>').join('');
root.querySelectorAll('[data-k]').forEach(el=>el.oninput=()=>{let q=editor[+el.dataset.i],k=el.dataset.k;if(k==='a')q.a[+el.dataset.j]=el.value;else q[k]=k==='q'?el.value:Number(el.value)});root.querySelectorAll('[data-del]').forEach(b=>b.onclick=()=>{if(editor.length===1)return error('Deja al menos una pregunta');editor.splice(+b.dataset.del,1);drawEditor()})}
function rank(r){return '<div class="rank">'+r.rank.map((p,i)=>'<div><b>#'+(i+1)+'</b><span>'+esc(p.name)+'</span><strong>'+p.score+' pts</strong></div>').join('')+'</div>'}
function renderRoom(){if(!room)return;let r=room;let next=JSON.stringify([r.code,r.phase,r.index,r.rank,r.answered,r.me]);if(next===signature){timer();return}signature=next;let html='<section class="card wide"><div class="toolbar"><span class="chip">PIN '+esc(r.code)+'</span><span class="chip">'+(r.host?'Anfitrión':esc(r.me?.name))+'</span><button class="btn ghost" id="exit">Salir</button></div>';
if(r.phase==='lobby'){html+='<div class="center"><div class="eyebrow" style="margin-top:30px">SALA DE ESPERA</div><h2>'+(r.host?'Comparte este PIN':'¡Estás dentro!')+'</h2><div class="pin">'+r.code+'</div><p>'+r.count+' participante(s) conectado(s)</p><div class="players">'+r.rank.map(p=>'<span>'+esc(p.name)+'</span>').join('')+'</div>'+(r.host?'<button class="btn" data-action="start" '+(!r.count?'disabled':'')+'>Comenzar partida</button>':'<p class="status">Esperando al anfitrión…</p>')+'</div>'}
else if(r.phase==='question'||r.phase==='review'){let q=r.question,answer=r.me?.answer;html+='<div class="toolbar" style="margin-top:20px"><span class="small">Pregunta '+(r.index+1)+' de '+r.total+'</span><span class="chip" id="clock"></span></div><div class="timer"><i id="bar"></i></div><div class="question">'+esc(q.q)+'</div><div class="answers">'+q.a.map((a,i)=>'<button class="answer c'+i+(q.correct===i?' correct':'')+(answer?.choice===i?' selected':'')+'" data-answer="'+i+'" '+(r.host||r.phase!=='question'||answer?'disabled':'')+'><b>'+shapes[i]+'</b>'+esc(a)+(q.correct===i?' ✓':'')+'</button>').join('')+'</div><div class="toolbar" style="margin-top:24px"><p class="status">'+(r.phase==='question'?(answer?'Respuesta enviada ✓':r.answered+' / '+r.count+' respuestas'):(r.host?'Resultados':answer?(answer.points?'¡Correcto! +'+answer.points+' puntos':'Respuesta incorrecta'):'Tiempo agotado'))+'</p>'+(r.host?'<button class="btn" data-action="'+(r.phase==='question'?'reveal':'next')+'">'+(r.phase==='question'?'Cerrar pregunta':r.index+1===r.total?'Ver podio':'Siguiente pregunta')+'</button>':'')+'</div>';if(r.phase==='review')html+=rank(r)}
else{html+='<div class="center"><div class="podium">🏆</div><div class="eyebrow">PARTIDA FINALIZADA</div><h2>¡Tenemos ganador!</h2><h3>'+esc(r.rank[0]?.name??'')+'</h3>'+rank(r)+'<button class="btn alt" id="again">Volver al inicio</button></div>'}
app.innerHTML=html+'</section>';document.getElementById('exit').onclick=()=>{if(confirm('¿Salir de la sala?'))leave()};document.getElementById('again')?.addEventListener('click',leave);app.querySelectorAll('[data-action]').forEach(b=>b.onclick=()=>act(b.dataset.action));app.querySelectorAll('[data-answer]').forEach(b=>b.onclick=()=>act('answer',{choice:+b.dataset.answer,index:r.index}));timer()}
function timer(){if(!room)return;let el=document.getElementById('clock'),bar=document.getElementById('bar');if(!el||!bar)return;let left=room.phase==='question'?Math.max(0,room.deadline-Date.now()/1000-offset):0;el.textContent=room.phase==='question'?Math.ceil(left)+' s':'Cerrada';bar.style.width=Math.min(100,left/room.question.seconds*100)+'%'}
setInterval(timer,200);
setInterval(async()=>{if(!room||busy||polling)return;polling=true;let code=room.code;try{let data=await api('state');if(room?.code===code&&!busy)sync(data)}catch(e){if(room?.code===code)error(e.message)}finally{polling=false}},1100);
showHome();const saved=sessionStorage.getItem('hootka-room');if(saved)api('state',{code:saved}).then(sync).catch(()=>sessionStorage.removeItem('hootka-room'));
</script></body></html>