<?php
/**
 * Liste d'une bibliothèque de fiches (base commune + fiches du praticien).
 * Variables attendues : $fbType ('matiere' | 'pathologie'), $fbPage (route de la liste),
 * $fbVue (route de la fiche), $fbTitre.
 */
require_once __DIR__ . '/../../data/fiches-biblio.php';
require_once __DIR__ . '/../../data/matiere-medicale.php';
if ($fbType === 'matiere') {
    require_once __DIR__ . '/../../data/ressources-icons.php';
}
$db = getDB();
$uid = currentUserId();
$champGroupe = fbChampGroupe($fbType);
$toutes = fbListe($fbType, $uid);
$masquees = fbMasquees($db, $fbType, $uid);

$groupes = [];
foreach ($toutes as $f) {
    $g = (string)($f[$champGroupe] ?? '');
    $groupes[$g] = $fbType === 'matiere' ? (MM_SECTIONS[$g] ?? $g) : $g;
}
if ($fbType === 'matiere') {
    $ordre = array_keys(MM_SECTIONS);
    uksort($groupes, fn($a, $b) => (array_search($a, $ordre, true) ?? 99) <=> (array_search($b, $ordre, true) ?? 99));
} else {
    asort($groupes);
}
$mes = getGet('mes') === '1';
$groupeFiltre = getGet('groupe');
if ($groupeFiltre !== '' && !isset($groupes[$groupeFiltre])) {
    $groupeFiltre = '';
}
$liste = array_filter($toutes, function ($f) use ($mes, $groupeFiltre, $champGroupe) {
    return (!$mes || $f['statut'] !== 'commune') && ($groupeFiltre === '' || ($f[$champGroupe] ?? '') === $groupeFiltre);
});
$nbMes = count(array_filter($toutes, fn($f) => $f['statut'] !== 'commune'));
$nbRelire = count(array_filter($toutes, fn($f) => !empty($f['a_relire'])));
uasort($liste, fn($a, $b) => [$a['categorie'] ?? '', mb_strtolower($a['nom'])] <=> [$b['categorie'] ?? '', mb_strtolower($b['nom'])]);
$parCategorie = [];
foreach ($liste as $f) {
    $cat = $fbType === 'matiere' ? (($groupeFiltre === '' ? ($groupes[$f['section']] ?? '') . ' — ' : '') . ($f['categorie'] ?: 'Autres')) : ($f['systeme'] ?: 'Autres');
    $parCategorie[$cat][] = $f;
}
if ($fbType === 'pathologie') {
    ksort($parCategorie);
}
$badge = static function (array $f): string {
    $h = '';
    if ($f['statut'] === 'personnalisee') {
        $h .= ' <span class="badge badge-terra" title="Votre version de la fiche commune">Personnalisée</span>';
    } elseif ($f['statut'] === 'mienne') {
        $h .= ' <span class="badge badge-sage" title="Fiche que vous avez ajoutée">Ma fiche</span>';
    }
    if (!empty($f['a_relire'])) {
        $h .= ' <span class="badge badge-warning" title="Créée par l\'IA depuis un PDF">À relire</span>';
    }
    if (!empty($f['maj_dispo'])) {
        $h .= ' <span class="badge badge-info" title="La fiche commune a changé depuis votre version">Mise à jour</span>';
    }
    return $h;
};
// PHV en cours : couleur des ressources selon la fiche de la cliente
require_once __DIR__ . '/../../data/biblio-reliee.php';
$blPhv = $fbType === 'matiere' ? brPhvEnCours($db, (int)$uid) : null;
$resume = static function (array $f) use ($fbType): string {
    $t = $fbType === 'matiere' ? ($f['indication'] ?: ($f['description'] ?? '')) : ($f['description'] ?? '');
    return mb_strimwidth((string)$t, 0, 130, '…');
};
?>
<div class="page-header">
    <div>
        <h1><?= e($fbTitre) ?></h1>
        <p class="subtitle"><?= count($toutes) ?> fiches · <?= $nbMes ?> à vous<?= $nbRelire ? ' · <strong>' . $nbRelire . ' à relire</strong>' : '' ?></p>
    </div>
    <div class="d-flex gap-1" style="flex-wrap:wrap">
        <a href="<?= url('fiche-import', ['type' => $fbType]) ?>" class="btn btn-outline">Importer un PDF</a>
        <?php if (isAdmin()): ?><a href="<?= url('fiche-edit', ['type' => $fbType, 'portee' => 'commune']) ?>" class="btn btn-outline">Nouvelle fiche commune</a><?php endif; ?>
        <a href="<?= url('fiche-edit', ['type' => $fbType]) ?>" class="btn btn-primary">Nouvelle fiche</a>
    </div>
</div>

<div class="page-body animate-in">
    <?= $fbType === 'matiere'
        ? aidePage('ressources', 'À quoi sert cette page ?', "<p>Vos <strong>ressources</strong> : plantes, huiles essentielles, compléments… avec leurs indications et précautions.</p><ul><li>Les fiches « communes » sont fournies avec l'appli ; vous pouvez ajouter les vôtres avec « Nouvelle fiche » ou en important un PDF.</li><li>Pendant la séance et dans le PHV, la recherche les retrouve pour vous et signale les contre-indications.</li></ul>")
        : aidePage('fiches', 'À quoi sert cette page ?', "<p>Les <strong>fiches pathologies</strong> résument, pour un trouble (sommeil, digestion…), les conseils d'hygiène de vie habituels.</p><ul><li>En séance, retenez les fiches utiles : leurs conseils vous sont rappelés au moment de rédiger le PHV.</li><li>Vous pouvez créer vos propres fiches ou importer un PDF.</li></ul>") ?>
    <div class="card mb-3"><div class="card-body" style="padding:.8rem 1.5rem">
        <div class="d-flex gap-1 flex-wrap" style="align-items:center">
            <a href="<?= url($fbPage, array_filter(['mes' => $mes ? '1' : ''])) ?>" class="btn <?= $groupeFiltre === '' ? 'btn-primary' : 'btn-outline' ?> btn-sm">Toutes</a>
            <?php foreach ($groupes as $g => $lib): if ($g === '') { continue; } ?>
                <a href="<?= url($fbPage, array_filter(['groupe' => $g, 'mes' => $mes ? '1' : ''])) ?>" class="btn <?= $groupeFiltre === $g ? 'btn-primary' : 'btn-outline' ?> btn-sm"><?= e($lib) ?></a>
            <?php endforeach; ?>
            <span style="flex:1"></span>
            <a href="<?= url($fbPage, array_filter(['groupe' => $groupeFiltre, 'mes' => $mes ? '' : '1'])) ?>" class="btn <?= $mes ? 'btn-primary' : 'btn-outline' ?> btn-sm">Mes fiches (<?= $nbMes ?>)</a>
        </div>
        <input type="search" id="fbFiltre" class="form-control" placeholder="Rechercher : nom, indication, symptôme… (accents et fautes de frappe tolérés)" style="margin-top:.6rem" autocomplete="off">
    </div></div>

    <div class="mb-3" id="fbResultats" hidden>
        <p class="text-sm text-muted" id="fbResNb" style="margin:0 0 .8rem"></p>
        <div id="fbResGrille" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:1rem"></div>
        <div id="fbAilleurs" hidden style="margin-top:1.2rem">
            <p class="text-sm text-muted" style="margin:0 0 .5rem"><strong>Dans le reste de votre bibliothèque</strong></p>
            <div id="fbAilleursListe" style="display:flex;flex-wrap:wrap;gap:.4rem"></div>
        </div>
    </div>
    <?php $fbRang = 0; $fbPas = 24; foreach ($parCategorie as $cat => $fiches): ?>
    <div class="mb-3 fb-groupe"<?= $fbRang >= $fbPas ? ' hidden' : '' ?>>
        <h2 style="font-size:1.2rem;margin-bottom:1rem"><span class="badge badge-sage" style="font-size:.85rem;padding:.3rem .8rem"><?= e($cat) ?></span></h2>
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:1rem">
            <?php foreach ($fiches as $f): $lien = url($fbVue, ['cle' => $f['cle']]); $blAl = $blPhv ? brNiveauAlerte($blPhv, $f['cle']) : ''; ?>
            <a class="card fb-carte<?= $blAl ? ' fb-al-' . $blAl : '' ?>" href="<?= $lien ?>"<?= $fbRang++ >= $fbPas ? ' hidden' : '' ?> style="text-decoration:none;color:inherit" data-cle="<?= e($f['cle']) ?>">
                <div class="card-body" style="display:flex;gap:.8rem;align-items:flex-start">
                    <?php if ($fbType === 'matiere'): ?><?= renderRessourceIcon($f) ?><?php endif; ?>
                    <div style="flex:1;min-width:0">
                        <h3 style="font-size:1.05rem;margin-bottom:.3rem"><?= e($f['nom']) ?><?= $badge($f) ?></h3>
                        <p class="text-sm text-muted" style="line-height:1.5;margin:0"><?= e($resume($f)) ?></p>
                        <?php if ($blAl): ?><p class="fb-al-txt"><?= $blAl === 'fort' ? '⚠ Contre-indication possible' : 'À vérifier' ?> pour <?= e(brNomCliente($blPhv)) ?></p><?php endif; ?>
                    </div>
                </div>
            </a>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endforeach; ?>

    <?php if ($fbRang > $fbPas): ?>
    <p class="text-center" id="fbSuite" style="margin:1rem 0 2rem"><button type="button" class="btn btn-outline">Afficher la suite <span class="text-sm">(<?= $fbPas ?> sur <?= $fbRang ?>)</span></button></p>
    <?php endif; ?>

    <?php if (!$parCategorie): ?>
    <div class="empty-state"><h3><?= $mes ? 'Vous n\'avez pas encore de fiche à vous' : 'Aucune fiche' ?></h3>
        <p>Créez une fiche, importez un PDF, ou personnalisez une fiche commune depuis sa page.</p></div>
    <?php endif; ?>

    <?php if ($masquees): ?>
    <div class="card"><div class="card-header"><h3>Fiches masquées (<?= count($masquees) ?>)</h3></div><div class="card-body">
        <p class="text-sm text-muted" style="margin-top:0">Elles n'apparaissent plus dans vos listes, recherches et suggestions.</p>
        <?php foreach ($masquees as $cle => $nom): ?>
        <form method="POST" action="<?= url($fbPage) ?>" style="display:inline-block;margin:0 .4rem .4rem 0">
            <input type="hidden" name="action" value="fiche-masquer"><input type="hidden" name="type" value="<?= e($fbType) ?>">
            <input type="hidden" name="cle" value="<?= e($cle) ?>"><input type="hidden" name="masquer" value="0">
            <button type="submit" class="btn btn-outline btn-sm" title="Réafficher"><?= e($nom) ?> ↺</button>
        </form>
        <?php endforeach; ?>
    </div></div>
    <?php endif; ?>
</div>
<script>
(()=>{
// Recherche avec le moteur commun (accents, pluriels, fautes de frappe, synonymes), résultats par pertinence
const q=document.getElementById('fbFiltre');if(!q)return;
const API=<?= json_encode(url('recherche-api')) ?>,TYPE=<?= json_encode($fbType === 'matiere' ? 'ressource' : 'fiche') ?>,MES=<?= $mes ? 'true' : 'false' ?>,GROUPE=<?= json_encode((string)$groupeFiltre) ?>;
const zone=document.getElementById('fbResultats'),grille=document.getElementById('fbResGrille'),nb=document.getElementById('fbResNb');
const ailleurs=document.getElementById('fbAilleurs'),ailleursListe=document.getElementById('fbAilleursListe');
const AUTRES=['fiche','ressource','protocole','recette','produit','modele'].filter(t=>t!==TYPE).join(',');
const LIENS=<?= json_encode(['fiche' => url('fiche-view', ['cle' => '_C_']), 'ressource' => url('ressource-view', ['cle' => '_C_']), 'protocole' => url('protocole-edit', ['id' => '_C_']), 'recette' => url('recette-edit', ['id' => '_C_']), 'produit' => url('produit-edit', ['id' => '_C_']), 'modele' => url('phv-template-edit', ['id' => '_C_'])]) ?>;
const CID=<?= (int)($blPhv['consultation_id'] ?? 0) ?>;
async function chercherAilleurs(v,n){
  const u=new URL(API,location.href);u.searchParams.set('quoi','chercher');u.searchParams.set('q',v);u.searchParams.set('types',AUTRES);u.searchParams.set('max','16');if(CID)u.searchParams.set('consultation_id',CID);
  const d=await fetch(u,{credentials:'same-origin'}).then(r=>r.json()).catch(()=>null);if(n!==demande||!d?.ok)return;
  ailleursListe.replaceChildren(...d.resultats.map(r=>{const a=document.createElement('a');a.href=LIENS[r.type].replace('_C_',encodeURIComponent(r.cle));
    a.className='br-puce'+(r.alerte?' br-puce-'+r.alerte:'');a.title=r.info||'';
    const t=document.createElement('small');t.textContent=r.type_lib+' · ';t.style.opacity='.7';a.append(t,document.createTextNode((r.alerte==='fort'?'⚠ ':'')+r.nom));return a;}));
  ailleurs.hidden=!d.resultats.length;
}
const cartes=new Map([...document.querySelectorAll('.fb-groupe .fb-carte')].map(c=>[c.dataset.cle,c]));
let minuteur,demande=0;
// Liste affichée par morceaux ; le nombre déjà ouvert est retenu pour le retour depuis une fiche
const PAS=<?= (int)$fbPas ?>,toutes=[...cartes.values()],suite=document.getElementById('fbSuite'),CLE_VUES='fb-vues-'+[TYPE,GROUPE,MES].join('-');
let vues=PAS;try{vues=Math.max(PAS,+sessionStorage.getItem(CLE_VUES)||0)}catch(e){}
function montrer(){
  const cherche=!!q.value.trim();
  toutes.forEach((c,i)=>c.hidden=i>=vues);
  document.querySelectorAll('.fb-groupe').forEach(g=>g.hidden=cherche||!g.querySelector('.fb-carte:not([hidden])'));
  if(suite){suite.hidden=cherche||vues>=toutes.length;suite.querySelector('span').textContent=`(${Math.min(vues,toutes.length)} sur ${toutes.length})`}
}
suite?.querySelector('button').addEventListener('click',()=>{const premiere=toutes[vues];vues+=PAS*2;try{sessionStorage.setItem(CLE_VUES,vues)}catch(e){}montrer();premiere?.focus({preventScroll:true})});
montrer();
async function chercher(){
  const v=q.value.trim(),n=++demande;
  montrer();zone.hidden=!v;
  if(!v){grille.replaceChildren();ailleurs.hidden=true;return}
  chercherAilleurs(v,n);
  const u=new URL(API,location.href);u.searchParams.set('quoi','chercher');u.searchParams.set('q',v);u.searchParams.set('types',TYPE);u.searchParams.set('max','60');
  const d=await fetch(u,{credentials:'same-origin'}).then(r=>r.json()).catch(()=>null);if(n!==demande||!d?.ok)return;
  // seulement les fiches de la liste affichée (filtres « Mes fiches » ou par groupe)
  const trouvees=d.resultats.map(r=>cartes.get(r.cle)).filter(Boolean);
  grille.replaceChildren(...trouvees.map(c=>{const k=c.cloneNode(true);k.hidden=false;return k}));
  nb.textContent=trouvees.length?`${trouvees.length} résultat${trouvees.length>1?'s':''}, les plus pertinents d'abord`+(MES||GROUPE?' (dans la liste affichée)':''):'Rien trouvé. Essayez un autre mot.';
}
q.addEventListener('input',()=>{clearTimeout(minuteur);minuteur=setTimeout(chercher,200)});
})();
</script>
<style>
.fb-groupe[hidden], .fb-carte[hidden], #fbSuite[hidden] { display:none !important; }
.fb-carte.fb-al-fort { border-left:4px solid #b23b2e; }
.fb-carte.fb-al-info { border-left:4px solid #c98a1a; }
.fb-al-txt { margin:.35rem 0 0; font-size:.8rem; font-weight:600; color:#7d2219; }
.fb-al-info .fb-al-txt { color:#6b4a0c; }
.br-puce { display:inline-block; padding:.2rem .6rem; border-radius:999px; background:var(--cream-100, #f6f1e7); color:inherit; text-decoration:none; font-size:.88rem; border:1px solid transparent; }
.br-puce:hover { border-color:var(--sage-400, #8faa83); }
.br-puce-fort { background:#fbeae7; color:#7d2219; }
.br-puce-info { background:#fdf3df; color:#6b4a0c; }
</style>
