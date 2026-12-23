<?php
/**
 * Administration : fiches créées ou modifiées par les praticiens, à verser
 * dans la base commune si elles sont pertinentes (sans le nom du praticien).
 */
require_once __DIR__ . '/../data/fiches-biblio.php';
require_once __DIR__ . '/../data/matiere-medicale.php';
$db = getDB();
$proposees = fbProposees($db);
?>
<div class="page-header">
    <div>
        <?= adminRetour() ?>
        <h1>Fiches proposées</h1>
        <p class="subtitle">Nouvelles fiches et fiches communes modifiées, à ajouter à la base commune si elles sont pertinentes</p>
    </div>
    <div class="d-flex gap-1" style="flex-wrap:wrap">
        <a href="<?= url('fiche-edit', ['type' => 'matiere', 'portee' => 'commune']) ?>" class="btn btn-outline">Nouvelle fiche commune (ressource)</a>
        <a href="<?= url('fiche-edit', ['type' => 'pathologie', 'portee' => 'commune']) ?>" class="btn btn-outline">Nouvelle fiche commune (pathologie)</a>
    </div>
</div>
<div class="page-body animate-in">
    <?php if (!$proposees): ?>
        <div class="empty-state"><h3>Rien à examiner</h3><p>Les fiches que les praticiens créent, importent ou personnalisent apparaîtront ici.</p></div>
    <?php endif; ?>
    <?php foreach ($proposees as $l):
        $type = $l['type'];
        $f = fbDepuisLigne($type, $l);
        $commune = $l['base_cle'] !== null ? (fbListe($type, null)[$l['base_cle']] ?? null) : null;
        $groupe = $type === 'matiere' ? (MM_SECTIONS[$l['groupe']] ?? $l['groupe']) . ($l['categorie'] ? ' · ' . $l['categorie'] : '') : $l['groupe'];
    ?>
    <div class="card mb-2">
        <div class="card-header" style="display:flex;justify-content:space-between;gap:1rem;flex-wrap:wrap;align-items:center">
            <h3 style="margin:0"><?= e($l['nom']) ?>
                <span class="badge <?= $commune ? 'badge-terra' : 'badge-sage' ?>"><?= $commune ? 'Fiche commune modifiée' : 'Nouvelle fiche' ?></span>
                <?php if ($l['origine'] === 'pdf'): ?><span class="badge badge-info">Import PDF</span><?php endif; ?>
                <?php if ((int)$l['a_relire'] === 1): ?><span class="badge badge-warning">Pas encore relue par le praticien</span><?php endif; ?>
            </h3>
            <span class="text-sm text-muted"><?= e(fbTypes()[$type]) ?> · <?= e($groupe) ?> · <?= e(trim($l['u_prenom'] . ' ' . $l['u_nom'])) ?> · <?= e(date('d/m/Y', strtotime($l['updated_at']))) ?></span>
        </div>
        <div class="card-body">
            <details>
                <summary class="text-sm" style="cursor:pointer"><?= $commune ? 'Voir les champs modifiés' : 'Voir la fiche' ?></summary>
                <?php $vide = true; foreach (fbChamps($type) as $k => $lib):
                    $v = trim((string)$f[$k]);
                    $avant = $commune ? trim((string)($commune[$k] ?? '')) : null;
                    if ($commune ? $v === $avant : $v === '') { continue; }
                    $vide = false; ?>
                    <div style="margin-top:.6rem"><strong class="text-sm"><?= e($lib) ?></strong>
                        <?php if ($commune): ?>
                            <div class="text-sm" style="display:grid;grid-template-columns:1fr 1fr;gap:.6rem">
                                <div style="white-space:pre-wrap;background:#fdf1ee;padding:.4rem;border-radius:6px"><em>Commune :</em>
<?= e($avant) ?></div>
                                <div style="white-space:pre-wrap;background:#eef6ec;padding:.4rem;border-radius:6px"><em>Praticien :</em>
<?= e($v) ?></div>
                            </div>
                        <?php else: ?>
                            <div class="text-sm" style="white-space:pre-wrap"><?= e($v) ?></div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; if ($vide): ?><p class="text-sm text-muted">Aucun changement de contenu.</p><?php endif; ?>
            </details>
            <div class="d-flex gap-1" style="margin-top:.8rem;flex-wrap:wrap">
                <?php foreach (['integrer' => [$commune ? 'Appliquer à la fiche commune' : 'Ajouter à la base commune', 'btn-primary'], 'ecarter' => ['Écarter', 'btn-outline']] as $quoi => [$lib, $cls]): ?>
                <form method="POST" action="<?= url('admin-fiches') ?>" style="display:inline"<?= $quoi === 'integrer' ? ' onsubmit="return confirm(\'Rendre cette version visible par tous les praticiens ?\')"' : '' ?>>
                    <input type="hidden" name="action" value="admin-fiche"><input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
                    <input type="hidden" name="quoi" value="<?= $quoi ?>">
                    <button type="submit" class="btn <?= $cls ?> btn-sm"><?= e($lib) ?></button>
                </form>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>
