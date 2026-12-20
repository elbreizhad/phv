<?php
/**
 * Création / modification d'une fiche (matière médicale ou pathologie).
 * ?type=…            nouvelle fiche
 * ?type=…&cle=…      personnaliser une fiche commune, ou modifier la sienne
 * &portee=commune    (administration) modifier ou créer pour tout le monde
 */
require_once __DIR__ . '/../data/fiches-biblio.php';
require_once __DIR__ . '/../data/matiere-medicale.php';
$db = getDB();
$uid = currentUserId();
$type = getGet('type') === 'pathologie' ? 'pathologie' : 'matiere';
$cle = getGet('cle') !== '' ? (string)getGet('cle') : null;
$commune = getGet('portee') === 'commune' && isAdmin();
$listePage = $type === 'matiere' ? 'ressources' : 'fiches';
$vuePage = $type === 'matiere' ? 'ressource-view' : 'fiche-view';

$fiche = $cle !== null ? (fbListe($type, $commune ? null : $uid)[$cle] ?? null) : null;
if ($cle !== null && !$fiche) {
    flashSet('error', 'Fiche introuvable.');
    echo '<div class="page-body"><a href="' . url($listePage) . '">Retour</a></div>';
    return;
}
$champGroupe = fbChampGroupe($type);
// le nom d'une fiche commune ne change pas (il sert de repère dans les séances)
$nomFige = $fiche && ($fiche['statut'] !== 'mienne' || $commune) && !($commune && str_starts_with((string)$cle, 'f:'));
$groupesExistants = array_unique(array_filter(array_column(fbListe($type, $uid), $champGroupe)));
sort($groupesExistants);
$categoriesExistantes = $type === 'matiere' ? array_unique(array_filter(array_column(fbListe($type, $uid), 'categorie'))) : [];
sort($categoriesExistantes);
if ($commune) {
    $titre = $fiche ? 'Modifier pour tout le monde' : 'Nouvelle fiche commune';
} elseif (!$fiche) {
    $titre = 'Nouvelle fiche';
} else {
    $titre = $fiche['statut'] === 'commune' ? 'Personnaliser pour moi' : 'Modifier';
}
?>
<div class="page-header">
    <div>
        <h1><?= e($titre) ?></h1>
        <p class="subtitle"><?= e(fbTypes()[$type]) ?><?= $fiche ? ' · ' . e($fiche['nom']) : '' ?></p>
    </div>
    <a href="<?= $fiche ? url($vuePage, ['cle' => $cle]) : url($listePage) ?>" class="btn btn-secondary">Annuler</a>
</div>
<div class="page-body animate-in">
    <?php if ($commune): ?>
        <div class="alert alert-warning">Vous modifiez la <strong>base commune</strong> : le changement s'applique à tous les praticiens (sauf ceux qui ont leur propre version de cette fiche ; ils seront prévenus qu'une mise à jour existe).</div>
    <?php elseif ($fiche && $fiche['statut'] === 'commune'): ?>
        <div class="alert alert-info">Votre version remplacera la fiche commune pour vous seul (recherches, alertes, PHV, IA). Vous pourrez revenir à la version commune à tout moment.</div>
    <?php endif; ?>
    <form method="POST" action="<?= url('fiche-edit', array_filter(['type' => $type, 'cle' => $cle, 'portee' => $commune ? 'commune' : ''])) ?>">
        <input type="hidden" name="action" value="fiche-save">
        <input type="hidden" name="type" value="<?= e($type) ?>">
        <input type="hidden" name="cle" value="<?= e((string)$cle) ?>">
        <input type="hidden" name="portee" value="<?= $commune ? 'commune' : '' ?>">
        <div class="card mb-2"><div class="card-body">
            <div class="form-row">
                <div class="form-group" style="flex:2">
                    <label class="form-label">Nom *</label>
                    <input type="text" name="nom" class="form-control" required maxlength="200" value="<?= e($fiche['nom'] ?? '') ?>" <?= $nomFige ? 'readonly title="Le nom d\'une fiche commune ne se modifie pas"' : '' ?>>
                </div>
                <div class="form-group">
                    <label class="form-label"><?= $type === 'matiere' ? 'Section' : 'Système' ?></label>
                    <?php if ($type === 'matiere'): ?>
                        <select name="groupe" class="form-control">
                            <?php foreach (MM_SECTIONS as $k => $lib): ?><option value="<?= e($k) ?>" <?= ($fiche['section'] ?? 'phytologie') === $k ? 'selected' : '' ?>><?= e($lib) ?></option><?php endforeach; ?>
                        </select>
                    <?php else: ?>
                        <input type="text" name="groupe" class="form-control" list="fbGroupes" value="<?= e($fiche['systeme'] ?? '') ?>" placeholder="Système digestif…">
                        <datalist id="fbGroupes"><?php foreach ($groupesExistants as $g): ?><option value="<?= e($g) ?>"><?php endforeach; ?></datalist>
                    <?php endif; ?>
                </div>
                <?php if ($type === 'matiere'): ?>
                <div class="form-group">
                    <label class="form-label">Catégorie</label>
                    <input type="text" name="categorie" class="form-control" list="fbCats" value="<?= e($fiche['categorie'] ?? '') ?>" placeholder="Sphère nerveuse…">
                    <datalist id="fbCats"><?php foreach ($categoriesExistantes as $c): ?><option value="<?= e($c) ?>"><?php endforeach; ?></datalist>
                </div>
                <?php endif; ?>
            </div>
            <?php foreach (fbChamps($type) as $k => $lib): ?>
            <div class="form-group">
                <label class="form-label"><?= e($lib) ?></label>
                <textarea name="<?= e($k) ?>" class="form-control" rows="<?= in_array($k, ['partie_utilisee', 'source'], true) ? 2 : 4 ?>"<?= $k === 'source' ? ' placeholder="Ouvrage, auteur et année, monographie EMA, support de formation…"' : '' ?>><?= e($fiche[$k] ?? '') ?></textarea>
            </div>
            <?php endforeach; ?>
            <?php if (!$commune && !isAdmin()): ?>
            <p class="form-hint">Les fiches que vous créez ou modifiez sont visibles par l'administration de <?= e(APP_NAME) ?>, qui peut les ajouter à la base commune pour tous les praticiens (sans votre nom).</p>
            <?php endif; ?>
            <button type="submit" class="btn btn-primary"><?= $commune ? 'Enregistrer pour tout le monde' : 'Enregistrer' ?></button>
        </div></div>
    </form>
</div>
