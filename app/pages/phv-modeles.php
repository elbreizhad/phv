<?php
/**
 * Mon compte › Modèles de PHV : préparer ses modèles hors consultation.
 * Chaque modèle s'ouvre dans le constructeur de PHV (mode atelier, ?page=phv-beta&modele=…),
 * qui porte aussi la mise en page commune à tous les PHV (onglet « Mise en page »).
 */
require_once __DIR__ . '/../data/phv-beta.php';
require_once __DIR__ . '/../data/phv-style.php';

$db = getDB();
$userId = currentUserId();
$modeles = [];
try {
    $st = $db->prepare("SELECT id, nom, contenu, updated_at FROM phv_modeles WHERE user_id = ? ORDER BY nom");
    $st->execute([$userId]);
    $modeles = $st->fetchAll();
} catch (PDOException $e) {
}
$depart = phvModeleDefaut($db, $userId);
$style = phvStyleCharger($db, $userId);
$titres = $style['titres'];
$libres = phvBetaTypesLibres();
$groupes = phvBetaGroupes();
$sectionsDef = phvBetaSections();
$enteteDoc = phvStyleRenduEntete($style, phvStylePraticien($db, $userId, $style));
$finDoc = phvStyleRenduFin($style);

/** Vignette d'un modèle : le document tel que le PDF le rendra (textes vides en traits gris). */
function pmVignette(array $c, array $titres, array $groupes, array $sectionsDef, string $entete, string $fin): string
{
    $sec = (array)($c['sections'] ?? []);
    $h = $entete . '<p class="cliente">Consultant(e) : Prénom du client</p><p class="date">Consultation du ' . date('d/m/Y') . '</p>';
    $traits = fn(int $n) => '<div class="pm-traits">' . str_repeat('<i></i>', $n) . '</div>';
    foreach (phvBetaModules($c) as $m) {
        if (!empty($m['masque'])) {
            continue;
        }
        if ($m['type'] === 'std') {
            $h .= '<h2>' . e($m['titre'] !== '' ? $m['titre'] : ($titres[$m['cle']] ?? '')) . '</h2>';
            if ($m['cle'] === 'produits') {
                $nb = count((array)($c['produits'] ?? []));
                $h .= '<table><tr><th>Produit</th><th>Posologie</th></tr>' . str_repeat('<tr><td><i class="pm-t"></i></td><td><i class="pm-t"></i></td></tr>', max(1, min(3, $nb))) . '</table>';
                continue;
            }
            $rien = true;
            foreach ($groupes[$m['cle']] as $k => $st) {
                $lignes = array_filter(array_map('trim', preg_split('/\R/u', (string)($sec[$k] ?? ''))), 'strlen');
                if (!$lignes) {
                    continue;
                }
                $rien = false;
                if ($st !== null) {
                    $h .= '<h3>' . e($st) . '</h3>';
                }
                $h .= '<ul>' . implode('', array_map(fn($l) => '<li>' . e($l) . '</li>', array_slice($lignes, 0, 6))) . '</ul>';
            }
            if ($rien) {
                $h .= $traits(2);
            }
        } elseif ($m['type'] === 'citation') {
            $h .= $m['texte'] !== '' ? '<p class="citation">« ' . e($m['texte']) . ' »</p>' : $traits(1);
        } elseif ($m['type'] === 'texte') {
            $h .= ($m['titre'] !== '' ? '<h2>' . e($m['titre']) . '</h2>' : '') . ($m['texte'] !== '' ? '<p>' . nl2br(e(mb_substr($m['texte'], 0, 400))) . '</p>' : $traits(2));
        } else {
            $r = phvBetaRenduBloc($m);
            if ($m['type'] !== 'sep' && trim(preg_replace('#<h2>.*?</h2>#s', '', $r)) === '') {
                // Bloc encore vide : son titre et des traits, comme dans le constructeur
                $r = '<h2>' . e($m['titre'] !== '' ? $m['titre'] : (phvBetaTypesLibres()[$m['type']] ?? '')) . '</h2>' . $traits(2);
            }
            $h .= $r;
        }
    }
    return $h . $fin;
}
?>
<div class="page-header">
    <div>
        <?= reglagesRetour() ?>
        <h1>Modèles de PHV</h1>
        <p class="subtitle">Préparez vos programmes types hors consultation. Ils se proposent ensuite dans tous vos PHV.</p>
    </div>
    <div style="display:flex;gap:.5rem;flex-wrap:wrap">
        <a href="<?= url('phv-beta', ['modele' => 'nouveau', 'onglet' => 'style']) ?>" class="btn btn-outline">Mise en page (logo, couleurs…)</a>
        <a href="<?= url('phv-beta', ['modele' => 'nouveau']) ?>" class="btn btn-primary">+ Nouveau modèle</a>
    </div>
</div>
<div class="page-body animate-in">
    <div class="card mb-2"><div class="card-body">
        <form method="POST" action="<?= url('phv-modeles') ?>" style="display:flex;gap:.6rem;align-items:flex-end;flex-wrap:wrap;margin:0">
            <input type="hidden" name="action" value="phv-modele"><input type="hidden" name="op" value="depart"><input type="hidden" name="retour_page" value="phv-modeles">
            <div style="flex:1;min-width:240px">
                <label for="pmDepart" style="font-weight:600;display:block;margin-bottom:.3rem">Un nouveau PHV commence avec</label>
                <select id="pmDepart" name="modele_defaut" class="form-control" onchange="this.form.submit()">
                    <?php foreach (phvModelesFixes() as $k => $lib): ?><option value="<?= $k ?>" <?= $depart === $k ? 'selected' : '' ?>><?= e($lib) ?></option><?php endforeach; ?>
                    <?php foreach ($modeles as $m): ?><option value="<?= (int)$m['id'] ?>" <?= $depart === (string)$m['id'] ? 'selected' : '' ?>><?= e($m['nom']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <noscript><button class="btn btn-secondary">Enregistrer</button></noscript>
        </form>
    </div></div>

    <?php if (!$modeles): ?>
        <div class="card"><div class="card-body" style="text-align:center;padding:2.5rem 1rem">
            <p style="font-size:1.05rem;margin:0 0 .4rem"><strong>Aucun modèle pour l'instant.</strong></p>
            <p class="text-muted" style="margin:0 0 1rem">Composez un programme type (sommeil, digestion, détox de printemps…) avec les blocs, la bibliothèque et vos produits : il servira de point de départ en consultation.</p>
            <a href="<?= url('phv-beta', ['modele' => 'nouveau']) ?>" class="btn btn-primary">Créer mon premier modèle</a>
            <a href="<?= url('phv-beta', ['modele' => 'nouveau', 'depuis' => 'vide']) ?>" class="btn btn-outline">Partir d'une page vide</a>
        </div></div>
    <?php else: ?>
        <div class="pm-liste">
        <?php foreach ($modeles as $m):
            $c = json_decode((string)$m['contenu'], true) ?: [];
            $parties = [];
            foreach ((array)($c['modules'] ?? []) as $mod) {
                if (!is_array($mod) || !empty($mod['masque'])) {
                    continue;
                }
                $t = ($mod['type'] ?? '') === 'std' ? (($mod['titre'] ?? '') ?: ($titres[$mod['cle'] ?? ''] ?? '')) : (($mod['titre'] ?? '') ?: ($libres[$mod['type'] ?? ''] ?? ''));
                if ($t !== '' && ($mod['type'] ?? '') !== 'sep') {
                    $parties[] = $t;
                }
            }
            $nbProd = count((array)($c['produits'] ?? []));
            $avecTextes = array_filter((array)($c['sections'] ?? []), fn($x) => trim((string)$x) !== '') ? true : false; ?>
            <article class="card pm-carte">
                <a class="pm-vign" href="<?= url('phv-beta', ['modele' => (int)$m['id']]) ?>" aria-label="Modifier « <?= e($m['nom']) ?> »" tabindex="-1">
                    <div class="pm-doc <?= e(phvStyleClasses($style)) ?>" aria-hidden="true"><?= pmVignette($c, $titres, $groupes, $sectionsDef, $enteteDoc, $finDoc) ?></div>
                </a>
                <div class="card-body">
                    <h2><?= e($m['nom']) ?><?php if ($depart === (string)$m['id']): ?> <span class="pm-badge">Modèle de départ</span><?php endif; ?></h2>
                    <p class="text-sm text-muted"><?= e(implode(' · ', array_slice($parties, 0, 6))) ?><?= count($parties) > 6 ? ' · …' : '' ?></p>
                    <p class="text-sm text-muted"><?= $avecTextes ? 'Avec textes' : 'Composition seule' ?><?= $nbProd ? ' · ' . $nbProd . ' produit' . ($nbProd > 1 ? 's' : '') : '' ?> · modifié le <?= e(date('d/m/Y', strtotime($m['updated_at'] ?? 'now'))) ?></p>
                    <div class="pm-acts">
                        <a class="btn btn-primary btn-sm" href="<?= url('phv-beta', ['modele' => (int)$m['id']]) ?>">Modifier</a>
                        <a class="btn btn-outline btn-sm" href="<?= url('phv-beta', ['modele' => 'nouveau', 'depuis' => (int)$m['id']]) ?>">Dupliquer</a>
                        <button type="button" class="btn btn-outline btn-sm" data-renommer="<?= (int)$m['id'] ?>" data-nom="<?= e($m['nom']) ?>">Renommer</button>
                        <button type="button" class="btn btn-outline btn-sm pm-suppr" data-supprimer="<?= (int)$m['id'] ?>" data-nom="<?= e($m['nom']) ?>">Supprimer</button>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <p class="text-sm text-muted" style="margin-top:1rem">En consultation, un modèle s'applique depuis la liste « Modèle… » en haut du constructeur de PHV, et un PHV réussi peut devenir un modèle avec « Enregistrer comme modèle ».</p>
</div>
<form method="POST" id="pmGerer" action="<?= url('phv-modeles') ?>" hidden><input type="hidden" name="action" value="phv-modele"><input type="hidden" name="retour_page" value="phv-modeles"><input type="hidden" name="op"><input type="hidden" name="id"><input type="hidden" name="nom"></form>
<style>
<?= phvStyleCssPortee($style, '.pm-doc', false) ?>
<?= phvBetaCssBlocs() ?>
.pm-carte{overflow:hidden}
.pm-vign{display:block;position:relative;height:320px;overflow:hidden;background:#efeae0;border-bottom:1px solid #e6dfd2;cursor:pointer}
.pm-vign::after{content:"";position:absolute;inset:auto 0 0 0;height:60px;background:linear-gradient(transparent,rgba(239,234,224,.95))}
.pm-doc{position:absolute;top:14px;left:50%;width:794px;padding:56px 60px;background:#fff;box-shadow:0 4px 18px rgba(60,45,20,.18);transform-origin:top left;transform:translateX(-50%) scale(var(--k,.34));transform-origin:top center;pointer-events:none}
.pm-vign:hover .pm-doc{box-shadow:0 6px 24px rgba(60,45,20,.28)}
.pm-traits{display:grid;gap:9px;margin:8px 0 12px}
.pm-traits i,.pm-t{display:block;height:9px;border-radius:5px;background:#ece9e2}
.pm-traits i:nth-child(2n){width:70%}
.pm-t{width:80%}
.pm-liste{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:1rem}
.pm-carte h2{font-size:1.1rem;margin:0 0 .35rem}
.pm-carte p{margin:.2rem 0}
.pm-badge{font-size:.7rem;font-weight:600;background:var(--sage-100,#e6efe3);color:var(--sage-800,#2f4129);border-radius:99px;padding:.15rem .5rem;vertical-align:middle}
.pm-acts{display:flex;gap:.4rem;flex-wrap:wrap;margin-top:.7rem}
.pm-suppr:hover{color:#c62828;border-color:#c62828}
</style>
<script>
(function(){
  // Vignettes : la page A4 (794 px) ramenée à la largeur de la carte
  const ajuster=()=>document.querySelectorAll('.pm-vign').forEach(v=>v.style.setProperty('--k',Math.min(.5,(v.clientWidth-36)/794)));
  ajuster();addEventListener('resize',ajuster);
  const f=document.getElementById('pmGerer');
  document.addEventListener('click',e=>{
    const r=e.target.closest('[data-renommer]'),s=e.target.closest('[data-supprimer]');
    if(r){const nom=prompt('Nouveau nom du modèle',r.dataset.nom);if(!nom||!nom.trim())return;f.op.value='renommer';f.id.value=r.dataset.renommer;f.nom.value=nom.trim();f.submit()}
    if(s){if(!confirm('Supprimer le modèle « '+s.dataset.nom+' » ? Les PHV déjà faits ne changent pas.'))return;f.op.value='supprimer';f.id.value=s.dataset.supprimer;f.submit()}
  });
})();
</script>
