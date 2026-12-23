<?php
/**
 * Bibliothèque : page d'entrée unique. Le grand menu (en haut, via
 * l'en-tête) mène aux rubriques ; ici on cherche dans toute la
 * bibliothèque à la fois.
 */
require_once __DIR__ . '/../data/recherche.php';
require_once __DIR__ . '/../data/biblio-reliee.php';
$db = getDB();
$userId = (int)currentUserId();
$phv = brPhvEnCours($db, $userId);
$q = trim(mb_substr((string)getGet('q'), 0, 120));
$ordre = ['fiche', 'ressource', 'produit', 'protocole', 'recette', 'modele'];
$groupes = [];
$resultats = [];
if ($q !== '') {
    $index = rechIndex($db, $userId);
    foreach ($ordre as $type) {
        // chaque rubrique a sa place, même quand une autre a beaucoup de résultats
        if ($r = rechChercher($index, $q, [$type], 24)) {
            $groupes[$type] = $r;
            $resultats = array_merge($resultats, $r);
        }
    }
}
$retour = e($_SERVER['QUERY_STRING'] ?? '');
?>
<div class="page-body animate-in">

    <?php if ($q === ''): ?>
        <p class="text-sm text-muted" style="margin:.9rem 0 0">Choisissez une rubrique ci-dessus ou cherchez dans toute la bibliothèque.</p>
        <div class="bl-ex"><span class="text-sm text-muted">Exemples :</span>
            <?php foreach (['sommeil', 'digestion', 'stress', 'fatigue', 'peau', 'immunité'] as $ex): ?>
                <a href="<?= url('bibliotheque', ['q' => $ex]) ?>"><?= e($ex) ?></a>
            <?php endforeach; ?>
        </div>
    <?php elseif (!$resultats): ?>
        <div class="card" style="margin-top:1rem"><div class="card-body">Rien ne correspond à « <?= e($q) ?> ». Essayez un autre mot, ou <a href="<?= url('phv-templates') ?>">ajoutez-le à votre bibliothèque</a>.</div></div>
    <?php else: ?>
        <p class="text-sm text-muted" style="margin:.8rem 0"><?= count($resultats) ?> résultat<?= count($resultats) > 1 ? 's' : '' ?> pour « <?= e($q) ?> »<?= $phv ? ' · couleurs selon la fiche de ' . e(brNomCliente($phv)) : '' ?></p>
        <?php foreach ($ordre as $type): if (empty($groupes[$type])) { continue; } ?>
            <h2 class="bl-titre"><?= e(RECH_TYPES[$type]) ?> <span class="text-muted">(<?= count($groupes[$type]) ?>)</span></h2>
            <div class="bl-liste">
                <?php foreach ($groupes[$type] as $it): $al = $type === 'ressource' ? brNiveauAlerte($phv, $it['cle']) : ''; ?>
                    <div class="bl-item<?= $al ? ' bl-' . e($al) : '' ?>">
                        <a href="<?= e(brLien($type, (string)$it['cle'])) ?>" class="bl-nom"><?= $al === 'fort' ? '⚠ ' : '' ?><?= e($it['nom']) ?></a>
                        <?php if (($it['info'] ?? '') !== ''): ?><span class="text-sm text-muted"><?= e(mb_strimwidth((string)$it['info'], 0, 90, '…')) ?></span><?php endif; ?>
                        <?php if ($phv): ?>
                            <form method="POST" action="<?= url('bibliotheque') ?>" class="bl-ajout">
                                <input type="hidden" name="action" value="biblio-phv"><input type="hidden" name="op" value="envoyer">
                                <input type="hidden" name="type" value="<?= e($type) ?>"><input type="hidden" name="cle" value="<?= e((string)$it['cle']) ?>">
                                <input type="hidden" name="retour" value="<?= $retour ?>">
                                <button type="submit" class="btn btn-outline btn-sm" title="Ajouter au PHV de <?= e(brNomCliente($phv)) ?>">+ PHV</button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
<style>
.bl-titre { font-size:1.05rem; margin:1.4rem 0 .5rem; }
.bl-liste { display:grid; grid-template-columns:repeat(auto-fill, minmax(260px, 1fr)); gap:.5rem; }
.bl-item { display:flex; flex-direction:column; gap:.2rem; padding:.7rem .8rem; background:#fff; border:1px solid var(--cream-200, #eee6d8); border-radius:10px; position:relative; }
.bl-item.bl-fort { border-color:#e5b5ae; background:#fdf5f3; }
.bl-item.bl-info { border-color:#ecd8a8; }
.bl-nom { font-weight:600; color:inherit; text-decoration:none; padding-right:3.5rem; }
.bl-nom:hover { text-decoration:underline; }
.bl-ajout { position:absolute; top:.55rem; right:.55rem; margin:0; }
</style>
