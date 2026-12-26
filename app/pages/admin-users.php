<?php
/**
 * Administration - Liste des praticiens
 */
$db = getDB();

$users = $db->query("
    SELECT u.*, s.statut AS abo_statut, s.date_fin AS abo_fin,
        (SELECT COUNT(*) FROM clients c WHERE c.user_id = u.id) AS nb_clients
    FROM users u
    LEFT JOIN subscriptions s ON s.user_id = u.id
    ORDER BY u.id
")->fetchAll();

/** État affiché à droite du nom : [texte, à surveiller]. */
function adminEtatPraticien(array $u): array
{
    if (!$u['actif']) {
        return ['Désactivé', true];
    }
    if ($u['role'] === 'admin') {
        return ['Admin', false];
    }
    $statut = $u['abo_statut'] ?? 'aucun';
    if (in_array($statut, ['essai', 'actif'], true)) {
        if ($u['abo_fin'] && $u['abo_fin'] < date('Y-m-d')) {
            return ['Expiré', true];
        }
        return [$statut === 'essai' ? 'Essai' : 'Actif', false];
    }
    return [['expire' => 'Expiré', 'annule' => 'Annulé'][$statut] ?? 'Sans accès', true];
}
?>
<div class="ios">
    <?= adminRetour() ?>
    <h1>Praticiens</h1>
    <div class="ios-groupe">
        <a class="ios-ligne ios-action" href="<?= url('admin-user-edit') ?>">Nouveau praticien</a>
        <a class="ios-ligne ios-action" href="<?= url('admin-codes') ?>">Envoyer un lien d'essai</a>
    </div>
    <h2><?= count($users) ?> compte<?= count($users) > 1 ? 's' : '' ?></h2>
    <div class="ios-groupe">
        <?php foreach ($users as $u): [$etat, $alerte] = adminEtatPraticien($u); ?>
        <a class="ios-ligne" href="<?= url('admin-user-edit', ['id' => $u['id']]) ?>">
            <span class="ios-nom"><?= e(trim($u['prenom'] . ' ' . $u['nom'])) ?><small><?= e($u['email'] ?: $u['username']) ?></small><small><?= (int)$u['nb_clients'] ?> client<?= $u['nb_clients'] > 1 ? 's' : '' ?><?= in_array($etat, ['Essai', 'Actif'], true) && $u['abo_fin'] ? ' · jusqu\'au ' . formatDate($u['abo_fin']) : '' ?></small></span><span class="ios-val<?= $alerte ? ' ios-alerte' : '' ?>"><?= e($etat) ?></span><i class="ios-fl"></i></a>
        <?php endforeach; ?>
    </div>
    <p class="ios-note">Touchez un nom pour modifier le compte, offrir un essai ou le désactiver.</p>
</div>
