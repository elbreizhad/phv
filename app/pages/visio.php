<?php
/**
 * Page de la cliente pour la visio de la consultation bêta (lien à jeton,
 * sans compte) : test caméra et micro, accords, salle d'attente, séance.
 * La transcription de sa voix est faite par SON navigateur ; le texte part
 * directement chez la praticienne par la visio. Rien n'est enregistré.
 */
require_once __DIR__ . '/../data/visio.php';
require_once __DIR__ . '/../data/transcription.php';

header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');

$token = (string)getGet('t', '');
$salle = null;
try {
    $salle = visioSalleParToken(getDB(), $token);
} catch (PDOException $e) {
}
$praticienne = $salle ? trim($salle['praticien_prenom'] . ' ' . $salle['praticien_nom']) : '';
// Transcription par le serveur (Voxtral) : la cliente n'a rien à régler, son navigateur ne transcrit pas
$voxSalle = false;
// Même règle que l'écran de séance : Premium, ou Pro avec Voxtral. Sinon la question n'est pas posée.
$transPossible = false;
if ($salle) {
    try {
        $stu = getDB()->prepare("SELECT role, ia_premium, formule FROM users WHERE id = ?");
        $stu->execute([(int)$salle['user_id']]);
        $u = $stu->fetch();
        // Pro et Premium (formule vide = Pro, voir data/formules.php)
        $premium = $u && ($u['role'] === 'admin' || (int)$u['ia_premium'] === 1);
        $voxSalle = voxActif() && ($premium || ($u && ($u['formule'] ?? null) !== 'essentiel'));
        $transPossible = $premium || $voxSalle;
    } catch (PDOException $e) {
    }
}
// Règlement demandé par la naturopathe (bouton dans la salle d'attente)
$paieInit = $salle ? visioPaiement((int)$salle['consultation_id']) : null;
$jsonOpts = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<title>Séance en visio<?= $praticienne ? ' · ' . e($praticienne) : '' ?></title>
<style>
*{box-sizing:border-box}
html,body{height:100%}
body{margin:0;background:#1e2b1b;color:#eef2ea;font:17px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Inter,sans-serif}
.etape{min-height:100%;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:max(20px,env(safe-area-inset-top)) 16px max(20px,env(safe-area-inset-bottom))}
.etape[hidden]{display:none}
.pastille[hidden]{display:none}
.boite{width:100%;max-width:560px}
h1{font-family:"Playfair Display",Georgia,serif;font-size:28px;line-height:1.15;margin:0 0 6px}
p{margin:0 0 12px}
.sous{color:#c9d7c1}
.apercu{position:relative;width:100%;aspect-ratio:4/3;background:#2f4129;border-radius:14px;overflow:hidden;margin:14px 0}
.apercu video{width:100%;height:100%;object-fit:cover;transform:scaleX(-1)}
.apercu .vide{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;text-align:center;padding:16px;color:#c9d7c1}
.niveau{height:6px;border-radius:3px;background:#3b5234;overflow:hidden;margin:-4px 0 14px}
.niveau i{display:block;height:100%;width:0;background:#a6bc9b;transition:width .1s}
.carte{background:#fcf9f3;color:#1a1f16;border-radius:14px;padding:16px;margin-bottom:12px}
.carte label{display:flex;gap:10px;align-items:flex-start;margin:8px 0;cursor:pointer}
.carte input{width:22px;height:22px;flex:none;margin-top:2px;accent-color:#4a6741}
.carte small{color:#4a5240;display:block}
button{min-height:48px;border:0;border-radius:12px;font:inherit;font-weight:700;cursor:pointer;padding:0 18px}
button:focus-visible{outline:3px solid #e5a87a;outline-offset:2px}
.principal{width:100%;background:#a8512e;color:#fff}
.paie{background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.18);border-radius:14px;padding:12px 14px;margin:0 0 14px;display:flex;flex-wrap:wrap;gap:8px 12px;align-items:center;justify-content:space-between}
.paie[hidden]{display:none}
.paie b{font-size:18px}
.paie a{background:#a8512e;color:#fff;text-decoration:none;font-weight:700;border-radius:10px;padding:10px 14px}
.paie .ok{color:#a8d5b0;font-weight:700}
.principal:disabled{opacity:.5;cursor:not-allowed}
.err{background:#fae8dc;color:#6d3a28;border-radius:10px;padding:10px 12px;margin:10px 0}
.err[hidden]{display:none}
/* séance */
#seance{position:fixed;inset:0;background:#111}
#seance[hidden]{display:none}
#distant{width:100%;height:100%;object-fit:cover;background:#1e2b1b}
#local{position:absolute;right:12px;top:max(12px,env(safe-area-inset-top));width:28vw;max-width:180px;aspect-ratio:3/4;object-fit:cover;border-radius:10px;border:2px solid #fff;transform:scaleX(-1);background:#2f4129}
.bandeau{position:absolute;left:12px;top:max(12px,env(safe-area-inset-top));display:flex;flex-direction:column;gap:6px;align-items:flex-start;max-width:calc(100% - 40vw)}
.pastille{display:inline-flex;align-items:center;gap:6px;background:#000a;color:#fff;font-size:14px;font-weight:600;padding:5px 10px;border-radius:99px}
.pastille i{width:8px;height:8px;border-radius:50%;background:#e5a87a}
.pastille.rec i{background:#ff5c4d;animation:pulse 1.6s infinite}
@keyframes pulse{50%{opacity:.3}}
@media(prefers-reduced-motion:reduce){.pastille.rec i{animation:none}}
.st{position:absolute;left:12px;right:12px;bottom:calc(92px + env(safe-area-inset-bottom));display:flex;flex-direction:column;gap:6px;align-items:center;pointer-events:none}
.st p{margin:0;background:#000c;color:#fff;padding:6px 12px;border-radius:8px;font-size:17px;max-width:760px;text-align:center}
.st p[hidden]{display:none}
.st b{color:#e5a87a;font-weight:600}
.cmd{position:absolute;left:0;right:0;bottom:0;display:flex;gap:8px;justify-content:center;flex-wrap:wrap;padding:12px 12px max(12px,env(safe-area-inset-bottom));background:linear-gradient(transparent,#000b)}
.cmd button{background:#fcf9f3;color:#1a1f16;font-size:15px}
.cmd button[aria-pressed=true]{background:#e5a87a}
.cmd .quitter{background:#a8512e;color:#fff}
.etat-co{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;text-align:center;padding:24px;color:#c9d7c1;pointer-events:none}
.etat-co[hidden]{display:none}
.avis{position:absolute;top:max(56px,env(safe-area-inset-top));left:12px;right:12px;margin:0 auto;max-width:560px;background:#fcf9f3;color:#1a1f16;border-radius:12px;padding:12px 14px;font-size:15px;z-index:3}
.avis[hidden]{display:none}
.avis button{background:#4a6741;color:#fff;margin-top:6px}
#fiche{position:absolute;inset:max(12px,env(safe-area-inset-top)) 12px calc(84px + env(safe-area-inset-bottom));background:#fcf9f3;color:#1a1f16;border-radius:14px;padding:18px;overflow:auto;max-width:720px;margin:0 auto}
#fiche[hidden]{display:none}
@media(max-width:600px){#fiche{bottom:calc(150px + env(safe-area-inset-bottom))}.st{bottom:calc(150px + env(safe-area-inset-bottom))}}
#fiche h2{font-family:"Playfair Display",Georgia,serif;margin:0 0 10px;font-size:24px}
#fiche h3{font-size:16px;margin:14px 0 4px;color:#4a6741}
#fiche p{white-space:pre-wrap;font-size:16px}
#fiche button{background:#4a6741;color:#fff;margin-top:8px}
</style>
</head>
<body>
<?php if (!$salle): ?>
<div class="etape"><div class="boite"><h1>Lien expiré ou inconnu</h1><p class="sous">Demandez un nouveau lien à votre naturopathe.</p></div></div>
<?php elseif ($salle['statut'] === 'terminee'): ?>
<div class="etape"><div class="boite"><?php $annule = rdvVisioAnnule(getDB(), (int)$salle['consultation_id']); ?><h1><?= $annule ? 'Rendez-vous annulé' : 'Séance terminée' ?></h1><p class="sous"><?= $annule ? 'Ce lien n\'est plus valable. En cas de doute, contactez votre naturopathe.' : 'Merci, et à bientôt.' ?></p></div></div>
<?php else: ?>

<section class="etape" id="prepa"><div class="boite">
    <div class="paie" data-paie hidden><span><span data-paie-lib></span><br><b data-paie-montant></b></span><span data-paie-action></span></div>
    <h1>Bonjour <?= e($salle['client_prenom']) ?></h1>
    <p class="sous">Séance en visio avec <?= e($praticienne) ?>, naturopathe. Vérifions votre caméra et votre micro.</p>
    <div class="apercu"><video id="apercu" autoplay playsinline muted></video><div class="vide" id="apercuVide">Autorisez l'accès à la caméra et au micro quand votre navigateur le demande.</div></div>
    <div class="niveau" aria-hidden="true"><i id="niveau"></i></div>
    <p class="err" id="errMedia" hidden></p>
    <div class="carte">
        <label><input type="checkbox" id="accordVisio"> <span>J'accepte de faire ma séance en visio. <small>L'image et le son passent directement entre nos deux appareils et ne sont pas enregistrés.</small></span></label>
    </div>
    <?php if ($transPossible): ?>
    <div class="carte">
        <p style="font-weight:600;margin-bottom:4px">Transcription de la séance (facultatif)</p>
        <?php if ($voxSalle): ?>
        <small>Pour que <?= e($praticienne) ?> garde des notes fidèles, la séance peut être transcrite en texte par un service de transcription sécurisé (Mistral AI, société française). Seuls les passages parlés lui sont envoyés, l'audio n'est pas conservé par le cabinet ; seul le texte, relu par votre naturopathe, rejoint votre dossier. Vous n'avez rien à régler, et vous pouvez mettre la transcription en pause à tout moment.</small>
        <?php else: ?>
        <small>Pour que <?= e($praticienne) ?> garde des notes fidèles, ce que vous dites peut être transcrit en texte par votre navigateur. Seul le texte, relu par votre naturopathe, est conservé dans votre dossier. Vous pouvez mettre la transcription en pause à tout moment.</small>
        <?php endif; ?>
        <small>Le texte peut ensuite être traité par l'IA d'Anthropic (société américaine), sans votre nom ni vos coordonnées, pour aider à préparer votre programme : votre naturopathe relit tout. Sans votre accord, rien n'est transcrit. <?= lienDonneesClient() ?></small>
        <label><input type="radio" name="transcription" value="1"> <span>J'accepte la transcription</span></label>
        <label><input type="radio" name="transcription" value="0"> <span>Je préfère sans transcription</span></label>
        <small id="sansReco" hidden>Votre navigateur ne sait pas transcrire la voix : seule la voix de votre naturopathe serait transcrite. Pour la transcription, utilisez Safari, Chrome ou Edge.</small>
    </div>
    <?php endif; ?>
    <button type="button" class="principal" id="entrer" disabled>Entrer dans la salle d'attente</button>
</div></section>

<section class="etape" id="attente" hidden><div class="boite">
    <h1>Salle d'attente</h1>
    <p class="sous" id="attenteTxt"><?= e($praticienne) ?> va vous faire entrer dans un instant. Gardez cette page ouverte.</p>
    <div class="paie" data-paie hidden><span><span data-paie-lib></span><br><b data-paie-montant></b></span><span data-paie-action></span></div>
    <div class="apercu"><video id="apercu2" autoplay playsinline muted></video></div>
</div></section>

<section id="seance" hidden>
    <video id="distant" autoplay playsinline></video>
    <video id="local" autoplay playsinline muted></video>
    <div class="etat-co" id="etatCo">Connexion en cours…</div>
    <div class="avis" id="avis" role="alert" hidden><span></span> <button type="button"></button></div>
    <div class="bandeau">
        <span class="pastille" id="pTrans"<?= $transPossible ? '' : ' hidden' ?>><i></i><span>Transcription désactivée</span></span>
    </div>
    <div class="st" aria-live="polite"><p id="stNaturo" hidden></p><p id="stMoi" hidden></p></div>
    <div id="fiche" hidden role="dialog" aria-label="Fiche partagée"></div>
    <div class="cmd">
        <button type="button" id="bMicro" aria-pressed="false">Couper le micro</button>
        <button type="button" id="bCam" aria-pressed="false">Couper la caméra</button>
        <button type="button" id="bActiver" hidden>🎙 Activer la transcription</button>
        <button type="button" id="bPause" aria-pressed="false" hidden>Pause transcription</button>
        <button type="button" class="quitter" id="bQuitter">Quitter</button>
    </div>
</section>

<section class="etape" id="fin" hidden><div class="boite"><h1>Séance terminée</h1><p class="sous">Merci, et à bientôt. Vous pouvez fermer cette page.</p></div></section>

<script src="<?= APP_URL ?>/assets/js/trans-debug.js?v=<?= @filemtime(__DIR__ . '/../assets/js/trans-debug.js') ?: time() ?>"></script>
<script src="<?= APP_URL ?>/assets/js/visio-lien.js?v=<?= @filemtime(__DIR__ . '/../assets/js/visio-lien.js') ?: time() ?>"></script>
<script>
(function(){
const API=<?= json_encode(url('visio-api'), $jsonOpts) ?>, T=<?= json_encode($token) ?>, NOM_NATURO=<?= json_encode((string)$salle['praticien_prenom'], $jsonOpts) ?>;
const $=s=>document.querySelector(s);
const Reco=window.SpeechRecognition||window.webkitSpeechRecognition;
const TRANS=<?= $transPossible ? 'true' : 'false' ?>;   // le praticien peut transcrire
let serveurTrans=<?= $voxSalle ? 'true' : 'false' ?>;   // transcription faite chez la naturopathe (Voxtral)
let recoBloquee='', recoGeste=false, recoDemarre=false, recoEchecs=0, recoErreur='', recoGarde=null;
let flux=null, lien=null, accordTrans=false, pause=false, transGlobale=true, micro=true, cam=true, reco=null, ecoute=false, interimEnvoye=0, quitte=false;

/* ---- préparation : caméra, micro, accords ---- */
async function ouvrirMedia(){
  const audio={echoCancellation:true,noiseSuppression:true};
  try{
    try{flux=await navigator.mediaDevices.getUserMedia({audio,video:{facingMode:'user',width:{ideal:640},height:{ideal:480}}})}
    catch(e){ // pas de caméra (ou refusée) : la voix seule suffit pour la séance
      flux=await navigator.mediaDevices.getUserMedia({audio});
      const m=$('#errMedia');m.hidden=false;m.textContent="Caméra indisponible : la séance se fera avec votre voix seulement.";
    }
    if(lien){lien.changerFlux(flux);$('#local').srcObject=flux;avis('');direMedia()} // autorisé après l'entrée
    surveillerPistes(flux);
    $('#apercu').srcObject=flux;$('#apercu2').srcObject=flux;$('#apercuVide').hidden=flux.getVideoTracks().length>0;
    vumetre();
  }catch(e){
    const m=$('#errMedia');m.hidden=false;
    m.textContent=e&&e.name==='NotAllowedError'?"Caméra ou micro refusés : autorisez-les pour ce site dans les réglages du navigateur, puis touchez « Réessayer ».":"Caméra ou micro introuvables. Vous pouvez tout de même entrer : votre naturopathe ne vous verra ou ne vous entendra peut-être pas.";
    const b=document.createElement('button');b.type='button';b.textContent='Réessayer';b.style.cssText='display:block;margin:.5rem 0 0;padding:.45rem .9rem;border-radius:8px;border:1px solid currentColor;background:none;color:inherit;font:inherit;cursor:pointer';b.onclick=()=>{m.hidden=true;ouvrirMedia()};m.appendChild(b);
  }
  verifier();
}
/* Bandeau pendant l'appel : ce qui ne va pas, et le bouton pour y remédier */
function avis(texte,bouton,action){
  const z=$('#avis');z.hidden=!texte;if(!texte)return;
  z.querySelector('span').textContent=texte;const b=z.querySelector('button');b.hidden=!bouton;b.textContent=bouton||'';b.onclick=()=>{z.hidden=true;action&&action()};
}
// Caméra débranchée, prise par une autre appli, autorisation retirée…
function surveillerPistes(f){f.getTracks().forEach(t=>t.addEventListener('ended',()=>{if(!quitte&&flux===f){direMedia();avis((t.kind==='video'?'Votre caméra':'Votre micro')+" s'est arrêté"+(t.kind==='video'?'e':'')+'.','Réactiver',ouvrirMedia)}}))}
const aPiste=k=>!!(flux&&flux.getTracks().some(t=>t.kind===k&&t.readyState==='live'));
function direMedia(){if(lien)lien.envoyer({t:'media',audio:aPiste('audio'),video:aPiste('video')})}
let verrouEcran=null;
async function garderEcran(){try{if('wakeLock' in navigator&&!$('#seance').hidden&&!quitte)verrouEcran=await navigator.wakeLock.request('screen')}catch(e){}}
document.addEventListener('visibilitychange',()=>{if(document.visibilityState==='visible')garderEcran()});
/* Cet appareil et cet onglet : le lien ne sert qu'à une personne à la fois */
const alea=()=>[...crypto.getRandomValues(new Uint8Array(9))].map(x=>x.toString(16).padStart(2,'0')).join('');
let APPAREIL='';try{APPAREIL=localStorage.getItem('nv-appareil')||'';if(!APPAREIL){APPAREIL=alea();localStorage.setItem('nv-appareil',APPAREIL)}}catch(e){APPAREIL=APPAREIL||alea()}
const POSTE=APPAREIL+'.'+alea();
function vumetre(){
  try{
    const ctx=new (window.AudioContext||window.webkitAudioContext)(), an=ctx.createAnalyser(), d=new Uint8Array(256);
    ctx.createMediaStreamSource(flux).connect(an);
    (function boucle(){if(quitte)return;an.getByteTimeDomainData(d);let m=0;for(const v of d)m=Math.max(m,Math.abs(v-128));$('#niveau').style.width=Math.min(100,m*1.6)+'%';requestAnimationFrame(boucle)})();
  }catch(e){}
}
const VISIO_OK=!!(window.RTCPeerConnection&&navigator.mediaDevices);
function verifier(){$('#entrer').disabled=!(VISIO_OK&&$('#accordVisio').checked&&(!TRANS||document.querySelector('input[name=transcription]:checked')))}
if(TRANS&&!Reco&&!serveurTrans)$('#sansReco').hidden=false;
document.addEventListener('change',verifier);
$('#entrer').addEventListener('click',async()=>{
  accordTrans=TRANS&&document.querySelector('input[name=transcription]:checked').value==='1';
  $('#entrer').disabled=true;
  try{
    const r=await fetch(API,{method:'POST',headers:{'Content-Type':'application/json','X-Requested-With':'phv-visio'},body:JSON.stringify({t:T,action:'arrivee',poste:POSTE,accord_transcription:TRANS?accordTrans:null})});
    const d=await r.json();if(!d.ok)throw new Error(d.erreur||'erreur');
    $('#prepa').hidden=true;$('#attente').hidden=false;
    demarrerLien(d);
  }catch(e){const m=$('#errMedia');m.hidden=false;m.textContent='Impossible de rejoindre la salle : '+(e.message||'erreur')+', puis réessayez.';$('#entrer').disabled=false}
});

/* ---- règlement demandé par la naturopathe ---- */
function afficherPaiement(p){
  document.querySelectorAll('[data-paie]').forEach(box=>{
    box.hidden=!p||p.statut==='annule';if(box.hidden)return;
    box.querySelector('[data-paie-lib]').textContent=p.libelle;
    box.querySelector('[data-paie-montant]').textContent=p.montant;
    const act=box.querySelector('[data-paie-action]');act.textContent='';
    if(p.statut==='a_payer'){const a=document.createElement('a');a.href=p.url;a.target='_blank';a.rel='noopener';a.textContent='Régler ma séance';act.appendChild(a)}
    else{const s=document.createElement('span');s.className='ok';s.textContent=p.statut==='paye'?'✓ Réglée, merci':(p.statut==='rembourse'?'Remboursée':'');act.appendChild(s)}
  });
}
afficherPaiement(<?= json_encode($paieInit, $jsonOpts) ?>);

/* ---- séance ---- */
// Toujours pas de liaison après 15 s : dire quoi faire plutôt que laisser attendre
let aideMin=null;
function aideCo(){aideMin=aideMin||setTimeout(()=>{const co=$('#etatCo');if(!co.hidden)co.textContent='La connexion ne se fait pas. Passez du Wi-Fi à la 4G (ou l\'inverse), puis rechargez cette page. Si cela continue, prévenez '+NOM_NATURO+' par téléphone.'},15000)}
function demarrerLien(d){
  lien=new VisioLien({api:API,cote:'c',ident:{t:T,poste:POSTE},ice:d.ice,depuis:d.dernier,flux,
    onEtat:e=>{afficherPaiement(e.paiement);if(e.admise&&!$('#attente').hidden){$('#attente').hidden=true;$('#seance').hidden=false;$('#local').srcObject=flux;garderEcran();
      if(!flux)avis((NOM_NATURO||'Votre naturopathe')+' ne peut ni vous voir ni vous entendre : votre caméra et votre micro ne sont pas autorisés.','Autoriser',ouvrirMedia)}},
    onAilleurs:()=>{quitte=true;arreterReco();if(flux)flux.getTracks().forEach(t=>t.stop());['#prepa','#attente','#seance'].forEach(s=>$(s).hidden=true);
      $('#fin').hidden=false;$('#fin h1').textContent='Séance ouverte dans un autre onglet';$('#fin p').textContent='Vous pouvez fermer celui-ci.'},
    onFlux:s=>{const v=$('#distant');v.srcObject=s;v.play().catch(e=>{if(e&&e.name==='NotAllowedError')avis('Votre appareil attend un toucher pour lancer le son et l\'image.','Lancer la vidéo',()=>v.play().catch(()=>{}))})},
    onConnexion:s=>{
      const co=$('#etatCo');
      if(s==='connected'){co.hidden=true;clearTimeout(aideMin);aideMin=null}
      else if(s==='fin'){terminer()}
      else if(s==='disconnected'||s==='failed'){co.hidden=false;co.textContent='Connexion interrompue, reprise en cours…';aideCo()}
      else if(s==='connecting'){co.hidden=false;co.textContent='Connexion en cours…';aideCo()}
    },
    onCanal:ouvert=>{if(ouvert){direMedia();lien.envoyer({t:'reco',dispo:!!Reco&&(!recoBloquee||recoBloquee==='geste'),accord:accordTrans,bloquee:recoBloquee,actif:recoDemarre});lien.envoyer({t:'pause',on:pause});majTrans()}},
    onMessage:m=>{
      if(m.t==='st'){afficherSt('#stNaturo',m.texte,m.final)}
      else if(m.t==='serveur'){serveurTrans=!!m.on;if(serveurTrans&&ecoute)arreterReco();majTrans()}
      else if(m.t==='pause'){pause=!!m.on;majTrans()}
      else if(m.t==='trans'){transGlobale=!!m.on;majTrans()}
      else if(m.t==='fiche'&&m.fiche){montrerFiche(m.fiche)}
      else if(m.t==='fiche_off'){$('#fiche').hidden=true}
    },
    onErreur:()=>{}
  });
}
const minuteursSt={};
function afficherSt(sel,texte,final){
  const p=$(sel);if(!texte){p.hidden=true;return}
  const esc=x=>String(x).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  p.hidden=false;p.innerHTML='<b>'+esc(sel==='#stNaturo'?NOM_NATURO:'Vous')+' :</b> '+esc(texte);
  clearTimeout(minuteursSt[sel]);minuteursSt[sel]=setTimeout(()=>p.hidden=true,final?5000:8000);
}
function montrerFiche(f){
  const esc=s=>String(s).replace(/[&<>]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;'}[c]));
  const z=$('#fiche');z.hidden=false;
  z.innerHTML=`<h2>${esc(f.titre)}</h2>${(f.sections||[]).map(s=>`<h3>${esc(s.titre)}</h3><p>${esc(s.texte)}</p>`).join('')}<button type="button" id="ficheFermer">Fermer</button>`;
  $('#ficheFermer').onclick=()=>{z.hidden=true};
}

/* ---- transcription de MA voix, par mon navigateur ---- */
function transActive(){return accordTrans&&transGlobale&&!pause&&micro&&!!Reco&&!serveurTrans&&!$('#seance').hidden}
function transServeurActive(){return serveurTrans&&accordTrans&&transGlobale&&!pause&&micro&&!$('#seance').hidden}
function majTrans(){
  const p=$('#pTrans'), b=$('#bPause');
  b.hidden=!accordTrans||(!Reco&&!serveurTrans);b.setAttribute('aria-pressed',pause);b.textContent=pause?'Reprendre la transcription':'Pause transcription';
  const on=transActive();
  p.classList.toggle('rec',on);
  $('#bActiver').hidden=!(on&&recoBloquee==='geste');
  p.classList.toggle('rec',(on&&!recoBloquee)||transServeurActive());
  if(serveurTrans){p.querySelector('span').textContent=!accordTrans?'Transcription désactivée':pause?'Transcription en pause':!transGlobale?'Transcription arrêtée':!micro?'Micro coupé':'Transcription active'}
  else p.querySelector('span').textContent=!accordTrans?'Transcription désactivée':pause?'Transcription en pause':!transGlobale?'Transcription arrêtée':!micro?'Micro coupé':
    recoBloquee==='geste'?'Transcription à activer':recoBloquee?'Transcription impossible sur cet appareil':on?'Transcription active':'Transcription désactivée';
  dbg('état : accord '+accordTrans+', globale '+transGlobale+', pause '+pause+', micro '+micro+', reco '+!!Reco+', séance '+!$('#seance').hidden+', bloquée '+(recoBloquee||'non')+' → '+(on?'ACTIVE':'inactive'));
  if(on&&!ecoute&&!recoBloquee)lancerReco();else if(!on&&ecoute)arreterReco();
}
/* La transcription n'a pas pu démarrer : on le dit, ici et chez la naturopathe.
   « geste » : le navigateur veut un toucher (iPhone…) → bouton Activer.
   Sinon (micro déjà pris par la visio, service vocal injoignable) : on arrête d'insister. */
function transBloquee(raison){
  arreterReco();recoBloquee=raison;
  if(lien)lien.envoyer({t:'reco',dispo:raison==='geste',accord:true,bloquee:raison,erreur:recoErreur});
  majTrans();
}
function lancerReco(){
  ecoute=true;let vus=0;recoDemarre=false;recoErreur='';
  try{reco=new Reco()}catch(e){reco=null;transBloquee('indispo');return}
  reco.lang='fr-FR';reco.continuous=true;reco.interimResults=true;
  reco.onstart=()=>{recoDemarre=true;recoEchecs=0;clearTimeout(recoGarde);if(lien)lien.envoyer({t:'reco',dispo:true,accord:true,actif:true})};
  reco.onresult=e=>{
    let fin='',interim='';
    for(let i=0;i<e.results.length;i++){const t=e.results[i][0].transcript;if(e.results[i].isFinal){if(i>=vus){fin+=' '+t;vus=i+1}}else interim+=t}
    if(fin.trim()){lien.envoyer({t:'txt',texte:fin.trim(),final:true});afficherSt('#stMoi',fin.trim(),true)}
    if(interim&&Date.now()-interimEnvoye>700){interimEnvoye=Date.now();lien.envoyer({t:'int',texte:interim});afficherSt('#stMoi',interim,false)}
  };
  reco.onerror=e=>{
    recoErreur=e.error||'';
    if(e.error==='not-allowed'||e.error==='service-not-allowed'){
      // refus sans toucher préalable (Safari) : on propose le bouton ; refus après un toucher : vraiment refusé
      if(!recoGeste){transBloquee('geste');return}
      accordTrans=false;lien.envoyer({t:'reco',dispo:false,accord:false});majTrans();
    }
  };
  reco.onend=()=>{
    reco=null;
    if(!ecoute)return;
    if(!recoDemarre||recoErreur==='audio-capture'||recoErreur==='network')recoEchecs++;
    recoErreur=recoErreur==='no-speech'||recoErreur==='aborted'?'':recoErreur;
    if(recoEchecs>=3){transBloquee(recoErreur==='audio-capture'?'micro':recoErreur==='network'?'reseau':'geste');return}
    if(transActive())setTimeout(()=>{if(ecoute&&transActive()&&!reco){ecoute=false;lancerReco()}},300);else ecoute=false;
  };
  try{reco.start()}catch(e){reco=null;ecoute=false;transBloquee('geste');return}
  clearTimeout(recoGarde);
  recoGarde=setTimeout(()=>{if(ecoute&&!recoDemarre&&reco)transBloquee('geste')},3000);
}
function arreterReco(){ecoute=false;clearTimeout(recoGarde);if(reco){reco.onend=reco.onerror=reco.onstart=null;try{reco.abort()}catch(e){}reco=null}}
// Toucher de la cliente : autorise la reconnaissance vocale sur les navigateurs qui l'exigent
$('#bActiver').addEventListener('click',()=>{recoGeste=true;recoBloquee='';recoEchecs=0;arreterReco();lancerReco();majTrans()});

/* ---- commandes ---- */
$('#bMicro').addEventListener('click',()=>{micro=!micro;if(flux)flux.getAudioTracks().forEach(t=>t.enabled=micro);$('#bMicro').setAttribute('aria-pressed',!micro);$('#bMicro').textContent=micro?'Couper le micro':'Réactiver le micro';majTrans()});
$('#bCam').addEventListener('click',()=>{cam=!cam;if(flux)flux.getVideoTracks().forEach(t=>t.enabled=cam);$('#bCam').setAttribute('aria-pressed',!cam);$('#bCam').textContent=cam?'Couper la caméra':'Réactiver la caméra'});
$('#bPause').addEventListener('click',()=>{pause=!pause;lien.envoyer({t:'pause',on:pause});majTrans()});
$('#bQuitter').addEventListener('click',()=>{if(!confirm('Quitter la visio ? L\'appel sera coupé pour vous deux.'))return;lien&&lien.signal('bye');terminer()});
// Pas de départ par erreur (onglet fermé, retour arrière) tant que l'appel est en cours ou en salle d'attente
window.addEventListener('beforeunload',e=>{if(lien&&!quitte){e.preventDefault();e.returnValue=''}});
function terminer(){
  if(quitte)return;quitte=true;arreterReco();
  if(lien)lien.fermer();if(flux)flux.getTracks().forEach(t=>t.stop());
  ['#prepa','#attente','#seance'].forEach(s=>$(s).hidden=true);$('#fin').hidden=false;
}
document.addEventListener('visibilitychange',()=>{if(document.visibilityState==='visible'&&transActive()&&!reco){ecoute=false;lancerReco()}});
new MutationObserver(majTrans).observe($('#seance'),{attributes:true,attributeFilter:['hidden']});

if(VISIO_OK)ouvrirMedia();
else{const m=$('#errMedia');m.hidden=false;m.textContent='Ce navigateur ne permet pas les appels vidéo. Ouvrez ce lien avec Safari, Chrome, Edge ou Firefox, à jour.'}
})();
</script>
<?php endif; ?>
</body>
</html>
