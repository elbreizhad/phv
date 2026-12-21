<?php
/**
 * Page d'une fiche (matière médicale ou pathologie), avec les actions selon
 * son statut : personnaliser, revenir à la version commune, masquer,
 * modifier / supprimer (fiche à soi) ; pour l'administration : modifier ou
 * retirer pour tout le monde.
 * Variables attendues : $fbType, $fbPage (liste), $fbVue (cette page).
 */
require_once __DIR__ . '/../../data/fiches-biblio.php';
require_once __DIR__ . '/../../data/matiere-medicale.php';
$db = getDB();
$uid = currentUserId();
$cle = (string)getGet('cle');
// anciens liens par identifiant de table
if ($cle === '' && ($id = (int)getGet('id'))) {
    try {
        if ($fbType === 'matiere') {
            $st = $db->prepare("SELECT section, nom FROM ressources WHERE id = ?");
            $st->execute([$id]);
            if ($r = $st->fetch()) { $cle = $r['section'] . ':' . fbSlug($r['nom']); }
        } else {
            $st = $db->prepare("SELECT nom FROM fiches_pathologies WHERE id = ?");
            $st->execute([$id]);
            if ($n = $st->fetchColumn()) { $cle = 'patho:' . fbSlug($n); }
        }
    } catch (PDOException $e) {
    }
}
$voirCommune = getGet('commune') === '1';
$fiche = fbListe($fbType, $voirCommune ? null : $uid)[$cle] ?? null;
if (!$fiche) {
    echo '<div class="page-body"><div class="empty-state"><h3>Fiche introuvable</h3><p>Elle a peut-être été masquée ou supprimée. <a href="' . url($fbPage) . '">Retour à la liste</a></p></div></div>';
    return;
}
$admin = isAdmin();
$sousTitre = $fbType === 'matiere'
    ? (MM_SECTIONS[$fiche['section']] ?? $fiche['section']) . ($fiche['categorie'] ? ' · ' . $fiche['categorie'] : '')
    : $fiche['systeme'];
$statutLib = ['commune' => 'Fiche commune', 'personnalisee' => 'Votre version personnalisée', 'mienne' => 'Votre fiche'][$fiche['statut']];
$form = static function (string $action, array $champs, string $libelle, string $classe = 'btn-outline', string $confirm = '') use ($fbVue, $cle, $fbType): string {
    $h = '<form method="POST" action="' . url($fbVue, ['cle' => $cle]) . '" style="display:inline"' . ($confirm ? ' onsubmit="return confirm(\'' . e(addslashes($confirm)) . '\')"' : '') . '>'
        . '<input type="hidden" name="action" value="' . e($action) . '"><input type="hidden" name="type" value="' . e($fbType) . '"><input type="hidden" name="cle" value="' . e($cle) . '">';
    foreach ($champs as $k => $v) {
        $h .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    }
    return $h . '<button type="submit" class="btn ' . $classe . ' btn-sm">' . e($libelle) . '</button></form>';
};
?>
<div class="page-header">
    <div>
        <h1><?= e($fiche['nom']) ?></h1>
        <p class="subtitle"><?= e($sousTitre) ?> · <?= e($voirCommune ? 'Version commune' : $statutLib) ?></p>
    </div>
    <a href="<?= url($fbPage) ?>" class="btn btn-secondary">Retour</a>
</div>

<div class="page-body animate-in">
    <?php if (!empty($fiche['a_relire']) && !$voirCommune): ?>
        <div class="alert alert-warning">Fiche créée par l'IA à partir d'un PDF : relisez-la et corrigez-la si besoin, puis enregistrez-la pour retirer cette mention.</div>
    <?php endif; ?>
    <?php if (!empty($fiche['maj_dispo']) && !$voirCommune): ?>
        <div class="alert alert-info">La fiche commune a été mise à jour depuis votre personnalisation. <a href="<?= url($fbVue, ['cle' => $cle, 'commune' => '1']) ?>">Voir la version commune</a>.</div>
    <?php endif; ?>

    <div class="card mb-3"><div class="card-body d-flex gap-1" style="flex-wrap:wrap;align-items:center">
        <?php if ($voirCommune): ?>
            <a href="<?= url($fbVue, ['cle' => $cle]) ?>" class="btn btn-outline btn-sm">Revenir à ma version</a>
            <?= $form('fiche-supprimer', [], 'Remplacer ma version par celle-ci', 'btn-primary', 'Supprimer votre version personnalisée et utiliser la version commune ?') ?>
        <?php elseif ($fiche['statut'] === 'mienne'): ?>
            <a href="<?= url('fiche-edit', ['type' => $fbType, 'cle' => $cle]) ?>" class="btn btn-primary btn-sm">Modifier</a>
            <?= $form('fiche-supprimer', [], 'Supprimer', 'btn-outline', 'Supprimer définitivement cette fiche ?') ?>
        <?php else: ?>
            <a href="<?= url('fiche-edit', ['type' => $fbType, 'cle' => $cle]) ?>" class="btn btn-primary btn-sm"><?= $fiche['statut'] === 'personnalisee' ? 'Modifier ma version' : 'Personnaliser pour moi' ?></a>
            <?php if ($fiche['statut'] === 'personnalisee'): ?>
                <a href="<?= url($fbVue, ['cle' => $cle, 'commune' => '1']) ?>" class="btn btn-outline btn-sm">Voir la version commune</a>
                <?= $form('fiche-supprimer', [], 'Revenir à la version commune', 'btn-outline', 'Supprimer votre version et revenir à la fiche commune ?') ?>
            <?php endif; ?>
            <?= $form('fiche-masquer', ['masquer' => '1'], 'Masquer', 'btn-outline', 'Masquer cette fiche ? Elle n\'apparaîtra plus dans vos listes, recherches et suggestions (vous pourrez la réafficher en bas de la liste).') ?>
        <?php endif; ?>
        <?php if ($admin && $fiche['statut'] !== 'mienne'): ?>
            <span style="flex:1"></span>
            <span class="text-sm text-muted">Administration :</span>
            <a href="<?= url('fiche-edit', ['type' => $fbType, 'cle' => $cle, 'portee' => 'commune']) ?>" class="btn btn-outline btn-sm">Modifier pour tout le monde</a>
            <?= $form('fiche-masquer', ['masquer' => '1', 'portee' => 'commune'], 'Retirer de la base commune', 'btn-outline', 'Retirer cette fiche de la base commune pour TOUS les praticiens ?') ?>
        <?php endif; ?>
    </div></div>

    <?php if (!$voirCommune) { $brType = $fbType === 'matiere' ? 'ressource' : 'fiche'; $brCle = $cle; $brPartie = 'phv'; require __DIR__ . '/biblio-relie.php'; } ?>

    <?php $source = trim((string)($fiche['source'] ?? '')); ?>
    <p class="text-sm <?= $source === '' ? '' : 'text-muted' ?>" style="margin:0 0 1rem<?= $source === '' ? ';color:#9a6b12' : '' ?>">
        <?= $source === '' ? 'Source non indiquée : fiche à vérifier avant de vous en servir. Ajoutez la référence en modifiant la fiche.' : '<strong>Source :</strong> ' . e($source) ?>
    </p>
    <?php foreach (fbChamps($fbType) as $k => $lib): if ($k === 'source' || trim((string)($fiche[$k] ?? '')) === '') { continue; } ?>
    <div class="card mb-2">
        <div class="card-header"><h3><?= e($lib) ?></h3></div>
        <div class="card-body" style="white-space:pre-wrap;line-height:1.6"><?= e($fiche[$k]) ?></div>
    </div>
    <?php endforeach; ?>

    <?php if (!$voirCommune) { $brPartie = 'liens'; require __DIR__ . '/biblio-relie.php'; } ?>
</div>
