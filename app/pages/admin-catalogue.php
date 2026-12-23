<?php
/**
 * Administration - Catalogue officiel des compléments alimentaires :
 * import / mise à jour depuis data.gouv.fr, et essai de la recherche.
 */
require_once __DIR__ . '/../data/catalogue-complements.php';

$db = getDB();
$nombre = catNombre($db);
$etat = catEtat();
$derniere = null;
if ($nombre > 0) {
    $derniere = $db->query("SELECT MAX(date_decision) FROM catalogue_complements")->fetchColumn();
}
$enCours = in_array($etat['etape'] ?? '', ['telechargement', 'lecture'], true);
?>
<div class="page-header">
    <div>
        <?= adminRetour() ?>
        <h1>Catalogue officiel</h1>
        <p class="subtitle">Compléments alimentaires déclarés en France (data.gouv.fr), proposés aux praticiens pour bâtir leurs PHV</p>
    </div>
</div>

<div class="page-body animate-in">
    <?php if ($nombre < 0): ?>
        <div class="alert alert-warning">La table du catalogue sera créée au prochain déploiement. Relancez le déploiement, puis revenez ici.</div>
    <?php else: ?>
    <div class="card mb-2"><div class="card-header"><h3>État</h3></div><div class="card-body">
        <p><strong id="catNb"><?= number_format($nombre, 0, ',', ' ') ?></strong> produits commercialisables dans le catalogue.
            <?php if ($derniere): ?><br><span class="text-muted text-sm">Déclaration la plus récente : <?= e(date('d/m/Y', strtotime($derniere))) ?></span><?php endif; ?>
            <?php if (($etat['etape'] ?? '') === 'fini' && !empty($etat['fin'])): ?><br><span class="text-muted text-sm">Dernière mise à jour : <?= e(date('d/m/Y à H:i', strtotime($etat['fin']))) ?> (<?= number_format((int)$etat['lues'], 0, ',', ' ') ?> déclarations lues, <?= number_format((int)$etat['gardees'], 0, ',', ' ') ?> gardées)</span><?php endif; ?>
        </p>
        <p class="text-sm text-muted">Le fichier officiel (≈ 160 Mo) est téléchargé par morceaux de 8 Mo, puis lu par paquets de quelques secondes : gardez cette page ouverte pendant l'opération (quelques minutes). Les produits « Retiré du marché » sont ignorés ; ceux qui ont disparu du fichier sont supprimés à la fin. Une mise à jour par mois suffit.</p>
        <?php if (!empty($etat['erreur'])): ?><div class="alert alert-error" id="catErrInit"><?= e($etat['erreur']) ?></div><?php endif; ?>
        <div id="catProg" hidden style="margin:.75rem 0">
            <div style="height:10px;background:#e5e7eb;border-radius:99px;overflow:hidden"><div id="catBar" style="height:100%;width:0;background:var(--primary,#2d5a3d);transition:width .3s"></div></div>
            <p class="text-sm" id="catTxt" style="margin:.4rem 0 0"></p>
        </div>
        <div class="d-flex gap-1 flex-wrap">
            <button type="button" class="btn btn-primary" id="catMaj"><?= $nombre > 0 ? 'Mettre à jour le catalogue' : 'Importer le catalogue' ?></button>
            <?php if ($enCours): ?><button type="button" class="btn btn-secondary" id="catReprendre">Reprendre l'import interrompu</button><?php endif; ?>
        </div>
        <p class="text-sm text-muted" style="margin-top:.75rem"><?= e(CATALOGUE_MENTION) ?> <a href="<?= e(CATALOGUE_SOURCE_PAGE) ?>" target="_blank" rel="noopener">Jeu de données</a></p>
    </div></div>

    <?php if ($nombre > 0): ?>
    <div class="card mb-2"><div class="card-header"><h3>Essayer la recherche</h3></div><div class="card-body">
        <?php $catMode = 'produits'; $catConsultId = 0; include __DIR__ . '/../includes/catalogue-recherche.php'; ?>
    </div></div>
    <?php endif; ?>
    <?php endif; ?>
</div>
<script>
(function(){
  const btn=document.getElementById('catMaj');if(!btn)return;
  const prog=document.getElementById('catProg'),bar=document.getElementById('catBar'),txt=document.getElementById('catTxt');
  const nf=n=>Number(n||0).toLocaleString('fr-FR');
  const api=d=>fetch('index.php?page=catalogue-api',{method:'POST',credentials:'same-origin',
    headers:{'Content-Type':'application/json','X-Requested-With':'phv-catalogue'},body:JSON.stringify(d)})
    .then(r=>r.json().catch(()=>({ok:false,erreur:'Réponse illisible (délai dépassé ?). Cliquez sur « Reprendre ».'})));
  function afficher(e,nb){
    prog.hidden=false;
    if(e.etape==='telechargement'){const p=e.taille?e.recu/e.taille:0;bar.style.width=(p*50)+'%';txt.textContent=`Téléchargement : ${Math.round(e.recu/1048576)} / ${Math.round(e.taille/1048576)} Mo`}
    else if(e.etape==='lecture'){const p=e.taille?e.offset/e.taille:0;bar.style.width=(50+p*50)+'%';txt.textContent=`Lecture : ${nf(e.lues)} déclarations lues, ${nf(e.gardees)} produits gardés`}
    else if(e.etape==='fini'){bar.style.width='100%';txt.textContent=`✓ Terminé : ${nf(e.lues)} déclarations lues, ${nf(e.gardees)} produits commercialisables.`;document.getElementById('catNb').textContent=nf(nb)}
  }
  async function boucle(depart){
    btn.disabled=true;const rep=document.getElementById('catReprendre');if(rep)rep.disabled=true;
    document.getElementById('catErrInit')?.remove();
    let r=depart?await api({faire:'import_demarrer'}):{ok:true,etat:{etape:'lecture'}};
    while(r.ok&&r.etat.etape!=='fini'){
      if(r.etat.taille)afficher(r.etat,r.nombre);
      r=await api({faire:'import_etape'});
    }
    if(r.ok){afficher(r.etat,r.nombre);setTimeout(()=>location.reload(),2500)}
    else{prog.hidden=false;txt.innerHTML='';const s=document.createElement('span');s.style.color='#b42318';s.textContent='Erreur : '+(r.erreur||'inconnue');txt.appendChild(s);btn.disabled=false;if(rep)rep.disabled=false}
  }
  btn.addEventListener('click',()=>{if(confirm('Lancer la mise à jour du catalogue ? Gardez la page ouverte jusqu\'à la fin.'))boucle(true)});
  document.getElementById('catReprendre')?.addEventListener('click',()=>boucle(false));
})();
</script>
