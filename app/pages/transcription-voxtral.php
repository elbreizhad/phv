<?php
/**
 * Test de la transcription par le serveur (Mistral Voxtral), hors séance.
 * Réservé à la praticienne connectée : elle parle dans son micro, les
 * morceaux partent vers Mistral comme en séance et le texte s'affiche ici.
 * Rien n'est enregistré (ni audio ni texte) ; chaque morceau compte dans la
 * consommation (quelques centimes au plus).
 */
require_once __DIR__ . '/../data/transcription.php';
require_once __DIR__ . '/../data/formules.php';
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

$userId = currentUserId();
$cfg = iaConfig();
$modeles = voxModeles();
$modele = $cfg['modele_transcription'];
$prixMin = $modeles[$modele][1] ?? 0.0035;
$plafond = (int)($cfg['plafond_minutes'] ?? 0);
$minutes = voxMinutesMois($userId);

// Chaque condition de voxAcces(), pour dire précisément ce qui manque
$verifs = [
    ['Extension cURL de PHP', function_exists('curl_init'), "Demandez à l'hébergeur d'activer l'extension PHP « curl »."],
    ['IA activée', (bool)$cfg['active'], 'Administration > IA : cochez « IA activée ».'],
    ['Transcription réglée sur Mistral Voxtral', $cfg['transcription'] === 'voxtral', 'Administration > IA > Transcription : choisissez « Mistral Voxtral ».'],
    ['Clé Mistral enregistrée' . (voxCle() ? ' (' . voxCleMasquee() . ')' : ''), voxCle() !== null, 'Administration > IA > Transcription : collez la clé, puis « Enregistrer et tester ».'],
    ['Votre formule comprend la transcription (Pro, Premium ou administrateur)', formuleAuMoins($userId, 'pro'), "La transcription est comprise dans les formules Pro et Premium."],
];
$pret = voxAcces($userId);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<title>Tester Voxtral</title>
<style>
*{box-sizing:border-box}
body{margin:0;background:#f4f7f2;color:#1e2b1b;font:16px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Inter,sans-serif;padding:56px 16px 32px}
main{max-width:640px;margin:0 auto}
h1{font-family:"Playfair Display",Georgia,serif;font-size:26px;margin:0 0 4px}
a{color:#4a6741}
.carte{background:#fff;border:1px solid #e4ebe0;border-radius:14px;padding:16px;margin:14px 0}
.carte h2{font-size:17px;margin:0 0 6px}
.carte p{margin:0 0 10px;color:#4a5240;font-size:15px}
button{min-height:46px;border:0;border-radius:12px;font:inherit;font-weight:700;padding:0 16px;cursor:pointer;background:#4a6741;color:#fff}
button.stop{background:#c62828}
button:disabled{opacity:.5}
ul.verifs{list-style:none;margin:0;padding:0}
ul.verifs li{padding:6px 0;border-bottom:1px solid #eef2ec;font-size:15px}
ul.verifs li:last-child{border:0}
.aide{display:block;color:#a85a3a;font-size:14px}
.ok{color:#2e7d32;font-weight:700}.ko{color:#c62828;font-weight:700}.att{color:#a85a3a;font-weight:700}
.niveau{height:10px;background:#e4ebe0;border-radius:6px;overflow:hidden;margin:12px 0 4px}
.niveau i{display:block;height:100%;width:0;background:#4a6741;transition:width .08s}
.etat{font-size:15px;min-height:1.5em}
label.opt{display:flex;gap:8px;align-items:center;font-size:15px;margin:0 0 12px}
.morceau{border-top:1px solid #eef2ec;padding:10px 0}
.morceau .meta{font-size:13px;color:#6b7563}
.morceau .txt{white-space:pre-wrap;margin-top:2px}
.morceau.err .txt{color:#c62828}
.chiffres{display:grid;grid-template-columns:repeat(2,1fr);gap:8px;font-size:14px}
.chiffres div{background:#f8faf7;border-radius:10px;padding:8px 10px}
.chiffres b{display:block;font-size:18px}
</style>
<script>window.TRANS_DEBUG = true;</script>
<script src="<?= APP_URL ?>/assets/js/trans-debug.js?v=<?= @filemtime(__DIR__ . '/../assets/js/trans-debug.js') ?: time() ?>"></script>
<script src="<?= APP_URL ?>/assets/js/voxtral-capture.js?v=<?= @filemtime(__DIR__ . '/../assets/js/voxtral-capture.js') ?: time() ?>"></script>
</head>
<body>
<main>
<h1>Tester Voxtral</h1>
<p>Vous parlez, le son part vers Mistral comme en séance, et le texte revient ici. Rien n'est enregistré. Le test coûte quelques centimes au plus.</p>

<div class="carte">
    <h2>1. Réglages</h2>
    <ul class="verifs">
    <?php foreach ($verifs as [$libelle, $bon, $aide]): ?>
        <li><span class="<?= $bon ? 'ok' : 'ko' ?>"><?= $bon ? '✓' : '✗' ?></span> <?= e($libelle) ?>
            <?php if (!$bon): ?><span class="aide"><?= e($aide) ?></span><?php endif; ?></li>
    <?php endforeach; ?>
        <li>Modèle : <b><?= e($modeles[$modele][0] ?? $modele) ?></b></li>
        <li>Ce mois-ci : <b><?= number_format($minutes, 1, ',', ' ') ?> min</b> transcrites<?= $plafond > 0 ? ' sur ' . $plafond . ' min de plafond' : ' (pas de plafond)' ?></li>
    </ul>
    <?php if (isAdmin()): ?><p style="margin:10px 0 0"><a href="<?= e(url('admin-ia', ['rub' => 'transcription'])) ?>">Ouvrir Administration &gt; IA</a></p><?php endif; ?>
</div>

<?php if ($pret): ?>
<div class="carte">
    <h2>2. Parlez</h2>
    <p>Touchez « Démarrer », autorisez le micro, puis parlez normalement, avec des pauses, par exemple : « je prends du magnésium et du desmodium depuis trois semaines ». Le texte arrive après chaque pause.</p>
    <label class="opt"><input type="checkbox" id="camera"> Ouvrir aussi la caméra, comme pendant une visio</label>
    <button type="button" id="go">🎙 Démarrer</button>
    <div class="niveau" aria-hidden="true"><i id="niv"></i></div>
    <div class="etat" id="etat">Arrêt automatique au bout de 2 minutes.</div>
</div>

<div class="carte">
    <h2>3. Résultat</h2>
    <div class="chiffres">
        <div>Morceaux réussis<b id="cOk">0</b></div>
        <div>Erreurs<b id="cKo">0</b></div>
        <div>Audio envoyé<b id="cSec">0 s</b></div>
        <div>Coût estimé<b id="cEur">0,000 €</b></div>
    </div>
    <div id="liste"><p style="margin-top:10px">Le texte reconnu s'affichera ici.</p></div>
    <p style="margin-top:10px">En cas de souci, touchez « 🐞 Journal » en haut à gauche, puis « Copier le rapport », et envoyez-le. Il ne contient pas vos phrases.</p>
</div>
<?php else: ?>
<div class="carte">
    <h2>2. Test impossible pour l'instant</h2>
    <p class="ko">Corrigez les points marqués ✗ ci-dessus, puis rechargez cette page.</p>
</div>
<?php endif; ?>
</main>
<?php if ($pret): ?>
<script>
const $=s=>document.querySelector(s);
const API=<?= json_encode(url('transcription-api')) ?>;
const PRIX_MIN=<?= json_encode((float)$prixMin) ?>, TAUX_EUR=<?= json_encode((float)($cfg['taux_eur'] ?? 0.92)) ?>;
const DUREE_TEST=120000;
let flux=null, cap=null, minuteur=null, debut=0, enCours=0, nOk=0, nKo=0, secondes=0, premier=true;
const dbgl=(m,n)=>{if(window.dbg)window.dbg(m,n)};
const fmt=(n,d=2)=>n.toFixed(d).replace('.',',');

function etat(html){$('#etat').innerHTML=html}
function chiffres(){
  $('#cOk').textContent=nOk;$('#cKo').textContent=nKo;
  $('#cSec').textContent=Math.round(secondes)+' s';
  $('#cEur').textContent=fmt(secondes/60*PRIX_MIN*TAUX_EUR,3)+' €';
}
function ligne(cls,meta,texte){
  if(premier){$('#liste').innerHTML='';premier=false}
  const d=document.createElement('div');d.className='morceau'+(cls?' '+cls:'');
  const m=document.createElement('div');m.className='meta';m.textContent=meta;
  const t=document.createElement('div');t.className='txt';t.textContent=texte;
  d.append(m,t);$('#liste').prepend(d);
}

async function envoyer(blob,debutMs,duree){
  enCours++;etat('Envoi d\'un morceau de '+duree.toFixed(1)+' s…');
  const fd=new FormData();
  fd.append('test','1');fd.append('piste','salle');fd.append('debut',String(debutMs));fd.append('audio',blob,'morceau.wav');
  const t0=performance.now(), quand=new Date(debutMs).toLocaleTimeString('fr-FR');
  dbgl('voxtral test → '+duree.toFixed(1)+' s');
  try{
    const r=await fetch(API,{method:'POST',credentials:'same-origin',headers:{'X-Requested-With':'phv-consultation-beta'},body:fd});
    const d=await r.json().catch(()=>null);
    if(!d)throw new Error('Session expirée ou réponse inattendue : rechargez la page et reconnectez-vous.');
    if(!r.ok||!d.ok)throw new Error(d.erreur||'erreur '+r.status);
    const total=(performance.now()-t0)/1000;
    nOk++;secondes+=d.duree||duree;
    const texte=d.segments.map(s=>s.texte).join(' ').trim();
    dbgl('voxtral test ← '+d.segments.length+' segment(s), '+texte.length+' car.','ok');
    ligne('',quand+' · '+fmt(d.duree||duree,1)+' s d\'audio · réponse en '+fmt(total)+' s (dont Mistral '+fmt((d.mistral_ms||0)/1000)+' s) · '+d.modele,
      texte||'(aucune parole reconnue)');
  }catch(e){
    nKo++;dbgl('voxtral test ERREUR '+e.message,'err');
    ligne('err',quand+' · '+fmt(duree,1)+' s d\'audio','✗ '+e.message);
  }finally{
    enCours--;chiffres();
    etat(cap?'<span class="ok">J\'écoute…</span> parlez, le texte arrive après chaque pause.':(enCours?'Derniers envois…':'Test terminé.'));
  }
}

async function demarrer(){
  VoxCapture.reveiller();                    // pendant le toucher (Safari)
  $('#go').disabled=true;etat('Autorisation du micro…');
  try{
    flux=await navigator.mediaDevices.getUserMedia({audio:{echoCancellation:true,noiseSuppression:true,autoGainControl:true},video:$('#camera').checked});
  }catch(e){
    $('#go').disabled=false;dbgl('micro refusé : '+e.name,'err');
    etat('<span class="ko">✗ Micro refusé ('+e.name+').</span> Autorisez le micro pour ce site dans les réglages du navigateur, puis réessayez.');
    return;
  }
  try{
    cap=new VoxCapture({piste:'salle',flux,onMorceau:envoyer,onNiveau:n=>{$('#niv').style.width=Math.round(n*100)+'%'}});
  }catch(e){
    arreter();etat('<span class="ko">✗ '+e.message+'</span>');return;
  }
  debut=Date.now();
  $('#go').disabled=false;$('#go').textContent='⏹ Arrêter';$('#go').className='stop';
  etat('<span class="ok">J\'écoute…</span> parlez, le texte arrive après chaque pause.');
  minuteur=setTimeout(arreter,DUREE_TEST);
}
function arreter(){
  clearTimeout(minuteur);
  if(cap){cap.arreter();cap=null}            // la dernière phrase part encore
  if(flux){flux.getTracks().forEach(t=>t.stop());flux=null}
  $('#niv').style.width='0';
  $('#go').textContent='🎙 Démarrer';$('#go').className='';
  etat(enCours?'Derniers envois…':'Test terminé.');
}
$('#go').addEventListener('click',()=>cap?arreter():demarrer());
</script>
<?php endif; ?>
</body>
</html>
