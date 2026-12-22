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
$titres = phvStyleCharger($db, $userId)['titres'];
$libres = phvBetaTypesLibres();
?>
<div class="page-header">
    <div>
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
.pm-liste{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:1rem}
.pm-carte h2{font-size:1.1rem;margin:0 0 .35rem}
.pm-carte p{margin:.2rem 0}
.pm-badge{font-size:.7rem;font-weight:600;background:var(--sage-100,#e6efe3);color:var(--sage-800,#2f4129);border-radius:99px;padding:.15rem .5rem;vertical-align:middle}
.pm-acts{display:flex;gap:.4rem;flex-wrap:wrap;margin-top:.7rem}
.pm-suppr:hover{color:#c62828;border-color:#c62828}
</style>
<script>
(function(){
  const f=document.getElementById('pmGerer');
  document.addEventListener('click',e=>{
    const r=e.target.closest('[data-renommer]'),s=e.target.closest('[data-supprimer]');
    if(r){const nom=prompt('Nouveau nom du modèle',r.dataset.nom);if(!nom||!nom.trim())return;f.op.value='renommer';f.id.value=r.dataset.renommer;f.nom.value=nom.trim();f.submit()}
    if(s){if(!confirm('Supprimer le modèle « '+s.dataset.nom+' » ? Les PHV déjà faits ne changent pas.'))return;f.op.value='supprimer';f.id.value=s.dataset.supprimer;f.submit()}
  });
})();
</script>
