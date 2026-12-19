<?php
/**
 * Page de test de la transcription, ouverte sans compte : à faire ouvrir à la
 * praticienne ET à la cliente sur l'appareil de la séance. Aucune donnée
 * n'est envoyée au serveur ; le texte reconnu reste à l'écran.
 */
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<title>Test de la transcription</title>
<style>
*{box-sizing:border-box}
body{margin:0;background:#f4f7f2;color:#1e2b1b;font:16px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Inter,sans-serif;padding:56px 16px 32px}
main{max-width:640px;margin:0 auto}
h1{font-family:"Playfair Display",Georgia,serif;font-size:26px;margin:0 0 4px}
.carte{background:#fff;border:1px solid #e4ebe0;border-radius:14px;padding:16px;margin:14px 0}
.carte h2{font-size:17px;margin:0 0 6px}
.carte p{margin:0 0 10px;color:#4a5240;font-size:15px}
button{min-height:46px;border:0;border-radius:12px;font:inherit;font-weight:700;padding:0 16px;cursor:pointer;background:#4a6741;color:#fff}
button.sec{background:#e4ebe0;color:#1e2b1b}
button:disabled{opacity:.5}
.res{margin-top:10px;font-size:15px;min-height:1.5em}
.ok{color:#2e7d32;font-weight:700}.ko{color:#c62828;font-weight:700}.att{color:#a85a3a;font-weight:700}
.texte{background:#f8faf7;border-radius:10px;padding:8px 10px;margin-top:8px;white-space:pre-wrap;min-height:2.5em}
ul{margin:0;padding-left:18px}
</style>
<script>window.TRANS_DEBUG = true;</script>
<script src="<?= APP_URL ?>/assets/js/trans-debug.js?v=<?= @filemtime(__DIR__ . '/../assets/js/trans-debug.js') ?: time() ?>"></script>
</head>
<body>
<main>
<h1>Test de la transcription</h1>
<p>À ouvrir sur l'appareil utilisé pour la séance, avec le même navigateur. Rien n'est enregistré : le texte reste sur cet écran.</p>

<div class="carte">
    <h2>1. Ce navigateur</h2>
    <ul id="infos"></ul>
</div>

<div class="carte">
    <h2>2. Transcription seule</h2>
    <p>Touchez le bouton, autorisez le micro, puis dites une phrase (par exemple « je dors mal depuis trois semaines »).</p>
    <button type="button" id="t1">🎙 Tester (10 secondes)</button>
    <div class="res" id="r1"></div><div class="texte" id="x1" hidden></div>
</div>

<div class="carte">
    <h2>3. Transcription pendant une visio</h2>
    <p>Comme en séance : la caméra et le micro sont ouverts pour la visio, et la transcription tourne en même temps.</p>
    <button type="button" id="t2">📹 + 🎙 Tester (10 secondes)</button>
    <div class="res" id="r2"></div><div class="texte" id="x2" hidden></div>
</div>

<div class="carte">
    <h2>4. Résultat</h2>
    <div id="bilan"><p>Faites les tests 2 et 3.</p></div>
    <p style="margin-top:10px">Touchez « 🐞 Journal » en haut à gauche, puis « Copier le rapport », et envoyez-le : il ne contient pas les phrases dites, seulement les événements techniques.</p>
</div>
</main>
<script>
const $=s=>document.querySelector(s);
const Reco=window.SpeechRecognition||window.webkitSpeechRecognition;
const res={};
const AIDE_IOS='<ol style="margin:8px 0 0;padding-left:20px;font-size:15px">'
 +'<li><b>Réglages › Général › Clavier</b> : « Activer la dictée » <b>ON</b></li>'
 +'<li><b>Réglages › Siri</b> (ou Siri et recherche) : Siri peut être nécessaire, activez-le si la dictée seule ne suffit pas</li>'
 +'<li><b>Réglages › Safari › Micro</b> : « Demander » ou « Autoriser »</li>'
 +'<li>Dans Safari, touchez <b>aA</b> (ou ☰) à gauche de l\'adresse › <b>Réglages du site web</b> › Micro : « Autoriser »</li>'
 +'<li><b>Réglages › Temps d\'écran › Restrictions</b> : vérifiez que « Siri et dictée » n\'est pas bloqué</li>'
 +'<li>Fermez complètement Safari (balayez-le vers le haut), rouvrez la page et refaites le test. À la demande « autoriser la reconnaissance vocale », répondez <b>Autoriser</b>.</li></ol>';
const ua=navigator.userAgent, ios=/iPhone|iPad|iPod/.test(ua)||(/Macintosh/.test(ua)&&'ontouchend' in document);
const android=/Android/.test(ua), mobile=ios||android||/Mobi/.test(ua);
const nav=/Edg\//.test(ua)?'Edge':/CriOS|Chrome\//.test(ua)?'Chrome':/FxiOS|Firefox/.test(ua)?'Firefox':/Safari/.test(ua)?'Safari':'autre';
function li(html){const l=document.createElement('li');l.innerHTML=html;$('#infos').appendChild(l)}
li('Appareil : <b>'+(ios?'iPhone / iPad':android?'Android':mobile?'mobile':'ordinateur')+'</b> · navigateur : <b>'+nav+'</b>');
li('Reconnaissance vocale : '+(Reco?'<span class="ok">disponible</span>':'<span class="ko">absente</span> (Firefox n\'en a pas : utilisez Chrome, Edge ou Safari)'));
li('Connexion sécurisée (https) : '+(window.isSecureContext?'<span class="ok">oui</span>':'<span class="ko">non</span>'));
if(ios&&nav!=='Safari')li('<span class="att">Sur iPhone/iPad, Chrome et les autres utilisent le moteur de Safari : en cas de souci, essayez directement Safari.</span>');

function test(n,avecVisio){
  const b=$('#t'+n), r=$('#r'+n), x=$('#x'+n);
  b.disabled=true;x.hidden=true;x.textContent='';
  if(!Reco){r.innerHTML='<span class="ko">Pas de reconnaissance vocale sur ce navigateur.</span>';res[n]='absente';bilan();b.disabled=false;return}
  let flux=null, demarre=false, texte='', erreur='', fini=false;
  const rec=new Reco();rec.lang='fr-FR';rec.continuous=true;rec.interimResults=true;
  const fin=()=>{
    if(fini)return;fini=true;clearTimeout(minu);try{rec.abort()}catch(e){}
    if(flux)flux.getTracks().forEach(t=>t.stop());
    if(texte.trim()){r.innerHTML='<span class="ok">✓ Ça marche.</span>';res[n]='ok'}
    else if(erreur==='service-not-allowed'){r.innerHTML='<span class="ko">✗ Reconnaissance vocale désactivée sur l\'appareil</span> (code : service-not-allowed).'+(ios?AIDE_IOS:' Vérifiez que la saisie vocale est autorisée.');res[n]='service'}
    else if(erreur==='not-allowed'){r.innerHTML='<span class="ko">✗ Micro ou reconnaissance refusés pour ce site</span> (code : not-allowed).'+(ios?AIDE_IOS:' Autorisez le micro pour ce site dans les réglages du navigateur, puis réessayez.');res[n]='refus'}
    else if(erreur==='audio-capture'){r.innerHTML='<span class="ko">✗ Le micro n\'est pas accessible'+(avecVisio?' : il est déjà pris par la visio sur cet appareil.':'.')+'</span>';res[n]='micro'}
    else if(erreur==='network'){r.innerHTML='<span class="ko">✗ Le service de reconnaissance vocale est injoignable</span> (connexion, VPN ou pare-feu ?).';res[n]='reseau'}
    else if(!demarre){r.innerHTML='<span class="ko">✗ La reconnaissance n\'a jamais démarré.</span>';res[n]='bloque'}
    else{r.innerHTML='<span class="att">Démarrée, mais rien de reconnu.</span> Avez-vous parlé ? Réessayez plus près du micro.';res[n]='muet'}
    b.disabled=false;bilan();
  };
  rec.onstart=()=>{demarre=true;r.innerHTML='<span class="att">● J\'écoute… parlez maintenant.</span>'};
  rec.onresult=e=>{let t='';for(let i=0;i<e.results.length;i++)t+=e.results[i][0].transcript;texte=t;x.hidden=false;x.textContent=t};
  rec.onerror=e=>{erreur=e.error;if(e.error!=='no-speech'&&e.error!=='aborted')fin()};
  rec.onend=()=>{if(!fini)fin()};
  const minu=setTimeout(fin,10000);
  r.textContent='Démarrage…';
  const go=()=>{try{rec.start()}catch(e){erreur='start';r.innerHTML='<span class="ko">✗ Démarrage impossible : '+e.message+'</span>';fini=true;clearTimeout(minu);b.disabled=false;res[n]='bloque';bilan()}};
  if(!avecVisio){go();return}
  // Visio : on ouvre caméra + micro comme en séance, PUIS la transcription.
  navigator.mediaDevices.getUserMedia({audio:{echoCancellation:true,noiseSuppression:true},video:{width:{ideal:640},height:{ideal:480}}})
    .then(s=>{flux=s;go()})
    .catch(e=>{r.innerHTML='<span class="ko">✗ Caméra ou micro refusés : '+e.name+'</span>';fini=true;clearTimeout(minu);b.disabled=false;res[n]='camera';bilan()});
}
$('#t1').onclick=()=>test(1,false);
$('#t2').onclick=()=>test(2,true);
function bilan(){
  const a=res[1], v=res[2], z=$('#bilan');
  if(!a||!v){z.innerHTML='<p>Faites les tests 2 et 3.</p>';return}
  let m;
  if(a==='ok'&&v==='ok')m='<span class="ok">✓ Cet appareil peut transcrire pendant la visio.</span> Si ça ne marche pas en séance, ouvrez la séance avec « &debug=1 » à la fin de l\'adresse et envoyez le rapport.';
  else if(a==='ok')m='<span class="ko">Cet appareil transcrit, mais pas pendant une visio</span> (le micro ne peut pas servir aux deux à la fois). Pour la séance, utilisez un ordinateur avec Chrome ou Edge ; sinon, seule l\'autre voix sera transcrite.';
  else if(a==='absente')m='<span class="ko">Ce navigateur ne sait pas transcrire.</span> Utilisez Chrome ou Edge (ordinateur, Android) ou Safari (iPhone, iPad).';
  else if(a==='refus'||a==='service')m='<span class="ko">La reconnaissance vocale est bloquée par les réglages de l\'appareil.</span> Suivez les étapes affichées au test 2, puis refaites les tests.';
  else if(a==='reseau')m='<span class="ko">Le service vocal du navigateur est injoignable.</span> La reconnaissance passe par les serveurs de Google (Chrome) ou d\'Apple (Safari) : vérifiez la connexion, le VPN ou le pare-feu.';
  else m='<span class="ko">La transcription ne fonctionne pas sur cet appareil.</span> Envoyez le rapport pour diagnostic.';
  z.innerHTML='<p>'+m+'</p>';
}
</script>
</body>
</html>
