<?php
/**
 * Bloc « Relié dans votre bibliothèque » + « Ajouter au PHV en cours »,
 * sous une fiche, une ressource, un protocole, une recette ou un produit.
 * Variables attendues : $brType (fiche|ressource|protocole|recette|produit|modele), $brCle.
 */
require_once __DIR__ . '/../../data/biblio-reliee.php';
$brDb = getDB();
$brUid = (int)currentUserId();
$brPhv = brPhvEnCours($brDb, $brUid);
$brListe = ($brPartie ?? 'tout') === 'phv' ? [] : brRelies($brDb, $brUid, $brType, (string)$brCle, $brPhv);
$brAlertes = [];
if ($brPhv && $brType === 'ressource' && ($r = mmListe()[(string)$brCle] ?? null)) {
    $brAlertes = mmAlertes($r, $brPhv['profil']);
}
$brTypesLib = ['fiche' => 'Fiches pathologies', 'ressource' => 'Ressources', 'protocole' => 'Protocoles', 'recette' => 'Recettes', 'produit' => 'Mes produits', 'modele' => 'Ensembles de conseils'];
$brRetour = $_SERVER['QUERY_STRING'] ?? '';
?>
<?php $brPartie = $brPartie ?? 'tout'; if ($brPhv && $brPartie !== 'liens'): ?>
<div class="card mb-2 br-phv <?= in_array('fort', array_column($brAlertes, 'niveau'), true) ? 'br-fort' : ($brAlertes ? 'br-info' : '') ?>">
    <div class="card-body">
        <?php foreach ($brAlertes as $a): ?>
            <p class="br-alerte br-alerte-<?= e($a['niveau']) ?>"><strong><?= $a['niveau'] === 'fort' ? 'Attention' : 'À vérifier' ?> pour <?= e(brNomCliente($brPhv)) ?> :</strong> <?= e($a['texte']) ?></p>
        <?php endforeach; ?>
        <?php if ($brType === 'ressource' && !$brAlertes): ?>
            <p class="text-sm text-muted" style="margin:0 0 .6rem">Rien de signalé pour <?= e(brNomCliente($brPhv)) ?> d'après sa fiche. Restez attentif aux contre-indications ci-dessous.</p>
        <?php endif; ?>
        <form method="POST" action="<?= url('ressources') ?>" style="display:inline">
            <input type="hidden" name="action" value="biblio-phv">
            <input type="hidden" name="op" value="envoyer">
            <input type="hidden" name="type" value="<?= e($brType) ?>">
            <input type="hidden" name="cle" value="<?= e((string)$brCle) ?>">
            <input type="hidden" name="retour" value="<?= e($brRetour) ?>">
            <button type="submit" class="btn btn-primary btn-sm">+ Ajouter au PHV de <?= e(brNomCliente($brPhv)) ?></button>
        </form>
        <a href="<?= url('phv-beta', ['id' => $brPhv['consultation_id']]) ?>" class="btn btn-outline btn-sm">Ouvrir le PHV</a>
    </div>
</div>
<?php endif; ?>

<?php if ($brListe && $brPartie !== 'phv'): ?>
<div class="card mb-2">
    <div class="card-header"><h3>Relié dans votre bibliothèque</h3></div>
    <div class="card-body">
        <?php foreach ($brListe as $t => $els): ?>
            <div class="br-groupe">
                <span class="br-groupe-lib"><?= e($brTypesLib[$t] ?? $t) ?></span>
                <div class="br-puces">
                    <?php foreach ($els as $el): ?>
                        <a class="br-puce<?= $el['alerte'] ? ' br-puce-' . e($el['alerte']) : '' ?>" href="<?= e(brLien($el['type'], $el['cle'])) ?>"
                           title="<?= e($el['info'] . ($el['alerte'] === 'fort' ? ' · contre-indication possible pour ' . brNomCliente($brPhv) : ($el['alerte'] ? ' · à vérifier pour ' . brNomCliente($brPhv) : ''))) ?>">
                            <?= $el['alerte'] === 'fort' ? '<span aria-label="Attention">⚠</span> ' : '' ?><?= e($el['nom']) ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
        <?php if ($brPhv): ?>
            <p class="text-sm text-muted" style="margin:.5rem 0 0">Couleurs selon la fiche de <?= e(brNomCliente($brPhv)) ?> : <span class="br-puce br-puce-fort" style="pointer-events:none">⚠ contre-indication possible</span> <span class="br-puce br-puce-info" style="pointer-events:none">à vérifier</span></p>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>
<style>
.br-phv { border-left:4px solid var(--sage-500, #6f8f63); }
.br-phv.br-fort { border-left-color:#b23b2e; }
.br-phv.br-info { border-left-color:#c98a1a; }
.br-alerte { margin:0 0 .6rem; padding:.5rem .7rem; border-radius:8px; font-size:.92rem; }
.br-alerte-fort { background:#fbeae7; color:#7d2219; }
.br-alerte-info { background:#fdf3df; color:#6b4a0c; }
.br-groupe { display:flex; gap:.8rem; align-items:baseline; padding:.35rem 0; border-bottom:1px dashed var(--cream-200, #eee6d8); }
.br-groupe:last-of-type { border-bottom:0; }
.br-groupe-lib { min-width:150px; font-size:.82rem; color:var(--text-muted); text-transform:uppercase; letter-spacing:.03em; }
.br-puces { display:flex; flex-wrap:wrap; gap:.35rem; }
.br-puce { display:inline-block; padding:.2rem .6rem; border-radius:999px; background:var(--cream-100, #f6f1e7); color:inherit; text-decoration:none; font-size:.88rem; border:1px solid transparent; }
.br-puce:hover { border-color:var(--sage-400, #8faa83); }
.br-puce-fort { background:#fbeae7; color:#7d2219; }
.br-puce-info { background:#fdf3df; color:#6b4a0c; }
@media (max-width:640px) { .br-groupe { flex-direction:column; gap:.3rem; } }
</style>
