<?php
/**
 * Administration - Créer / modifier un praticien
 */
$db = getDB();
$userId = (int) getGet('id');

$editedUser = null;
if ($userId) {
    $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $editedUser = $stmt->fetch();
    if (!$editedUser) {
        flashSet('error', 'Praticien introuvable.');
        redirect('admin-users');
    }
}
$isEdit = $editedUser !== null;
if ($repris = saisieReprise('admin-user')) { // saisie refusée : on garde ce qui était écrit
    $editedUser = array_intersect_key($repris, array_flip(['prenom', 'nom', 'username', 'email', 'telephone', 'role'])) + ($editedUser ?? [])
        + ($isEdit ? [] : ['ia_premium' => 0]);
    if (isset($repris['formule']) && array_key_exists('ia_premium', $editedUser)) {
        $editedUser['ia_premium'] = $repris['formule'] === 'premium' ? 1 : 0;
        $editedUser['formule'] = $repris['formule'];
    }
}
?>

<div class="page-header">
    <div>
        <?= reglagesLienRetour(url('admin-users'), 'Praticiens') ?>
        <h1><?= $isEdit ? 'Modifier le praticien' : 'Nouveau praticien' ?></h1>
        <p class="subtitle"><?= $isEdit ? e($editedUser['prenom'] . ' ' . $editedUser['nom']) : 'Créer un nouveau compte praticien' ?></p>
    </div>
</div>

<div class="page-body animate-in">
    <div class="card" style="max-width: 640px;">
        <div class="card-body">
            <form method="POST">
                <input type="hidden" name="action" value="admin-user-save">
                <input type="hidden" name="user_id" value="<?= $userId ?>">

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Prénom <span class="required">*</span></label>
                        <input type="text" name="prenom" class="form-control" required value="<?= e($editedUser['prenom'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Nom <span class="required">*</span></label>
                        <input type="text" name="nom" class="form-control" required value="<?= e($editedUser['nom'] ?? '') ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Identifiant de connexion <span class="required">*</span></label>
                    <input type="text" name="username" class="form-control" required value="<?= e($editedUser['username'] ?? '') ?>">
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" class="form-control" value="<?= e($editedUser['email'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Téléphone</label>
                        <input type="text" name="telephone" class="form-control" value="<?= e($editedUser['telephone'] ?? '') ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Rôle</label>
                    <select name="role" class="form-control" <?= $isEdit && $editedUser['id'] == currentUserId() ? 'disabled' : '' ?>>
                        <option value="praticien" <?= ($editedUser['role'] ?? 'praticien') === 'praticien' ? 'selected' : '' ?>>Praticien</option>
                        <option value="admin" <?= ($editedUser['role'] ?? '') === 'admin' ? 'selected' : '' ?>>Administrateur</option>
                    </select>
                    <?php if ($isEdit && $editedUser['id'] == currentUserId()): ?>
                        <input type="hidden" name="role" value="<?= e($editedUser['role']) ?>">
                        <p class="text-sm text-muted mt-1">Vous ne pouvez pas changer votre propre rôle.</p>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label class="form-label"><?= $isEdit ? 'Nouveau mot de passe' : 'Mot de passe' ?> <?= $isEdit ? '' : '<span class="required">*</span>' ?></label>
                    <input type="password" name="password" class="form-control" <?= $isEdit ? '' : 'required' ?> placeholder="<?= $isEdit ? 'Laisser vide pour ne pas changer' : '' ?>" autocomplete="new-password">
                </div>

                <?php if (!empty($editedUser['totp_cle'])): ?>
                <div class="form-group">
                    <label style="display:flex;gap:.5rem;align-items:flex-start"><input type="checkbox" name="totp_retirer" value="1" style="width:20px;height:20px"> <span>Retirer la double authentification (téléphone et codes de secours perdus). Assurez-vous d'abord que la demande vient bien de cette personne.</span></label>
                </div>
                <?php endif; ?>

                <?php if (array_key_exists('ia_premium', $editedUser ?? ['ia_premium' => 0])):
                    require_once __DIR__ . '/../data/formules.php';
                    $formuleActuelle = !empty($editedUser['ia_premium']) ? 'premium' : (($editedUser['formule'] ?? '') === 'essentiel' ? 'essentiel' : 'pro');
                ?>
                <div class="form-group">
                    <label class="form-label">Formule</label>
                    <select name="formule" class="form-control">
                        <?php foreach (formulesListe() as $fk => $fl): ?>
                            <option value="<?= $fk ?>" <?= $formuleActuelle === $fk ? 'selected' : '' ?>><?= e($fl) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="text-sm text-muted mt-1">Essentiel : dossiers, séances, PHV, factures. Pro : + page publique, réservation, visio, brouillon du PHV par l'IA, assistant de la bibliothèque et import de PDF. Premium : + IA pendant la séance (questions suggérées, relecture, synthèse) et suggestions de produits.</p>
                    <?php require_once __DIR__ . '/../data/ia.php'; if (iaCle() === null): ?>
                        <p class="text-sm text-muted mt-1">L'IA n'est pas encore configurée (aucune clé API) : voir <a href="<?= url('admin-ia') ?>">Administration &gt; IA</a>.</p>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <button type="submit" class="btn btn-primary mt-2"><?= $isEdit ? 'Enregistrer' : 'Créer le praticien' ?></button>
            </form>
        </div>
    </div>

    <?php if ($isEdit && ($editedUser['role'] !== 'admin' || $userId !== currentUserId())): ?>
    <div class="card" style="max-width: 640px; margin-top: 1.5rem;">
        <div class="card-header"><h3>Accès au compte</h3></div>
        <div class="card-body" style="display:grid;gap:1.2rem;">
            <?php if ($editedUser['role'] !== 'admin'):
                $st = $db->prepare('SELECT * FROM subscriptions WHERE user_id = ?');
                $st->execute([$userId]);
                $abo = $st->fetch() ?: null;
                $fini = $abo && $abo['date_fin'] && $abo['date_fin'] < date('Y-m-d'); ?>
            <p style="margin:0"><?= !$abo ? 'Aucun abonnement.' : e(['essai' => 'Essai', 'actif' => 'Abonnement', 'annule' => 'Abonnement annulé'][$abo['statut']] ?? 'Accès') . ($abo['date_fin'] ? ($fini ? ' terminé le ' : ' jusqu\'au ') . formatDate($abo['date_fin']) : ' sans date de fin') . '.' ?></p>
            <?php if (!empty($abo['stripe_client'])): ?><p style="margin:0"><a href="https://dashboard.stripe.com/<?= ($abo['stripe_mode'] ?? '') === 'reel' ? '' : 'test/' ?>customers/<?= e(rawurlencode($abo['stripe_client'])) ?>" target="_blank" rel="noopener">Ouvrir dans Stripe</a></p><?php endif; ?>
            <form method="POST" style="display:flex;gap:.6rem;align-items:flex-end;flex-wrap:wrap;" onsubmit="return confirm('Accorder ' + this.jours.value + ' jours d\'essai ? Cela remplace l\'accès actuel.');">
                <input type="hidden" name="action" value="admin-user-grant-trial">
                <input type="hidden" name="user_id" value="<?= $userId ?>">
                <div><label class="form-label" for="uJours">Essai offert (jours)</label>
                    <input type="number" id="uJours" name="jours" value="30" min="1" max="365" class="form-control" style="width:110px"></div>
                <button type="submit" class="btn btn-outline">Offrir l'essai</button>
            </form>
            <?php endif; ?>
            <?php if ($userId !== currentUserId()): ?>
            <form method="POST" onsubmit="return confirm('<?= $editedUser['actif'] ? 'Désactiver' : 'Réactiver' ?> ce compte ?');">
                <input type="hidden" name="action" value="admin-user-toggle">
                <input type="hidden" name="user_id" value="<?= $userId ?>">
                <button type="submit" class="btn <?= $editedUser['actif'] ? 'btn-danger' : 'btn-outline' ?>"><?= $editedUser['actif'] ? 'Désactiver le compte' : 'Réactiver le compte' ?></button>
            </form>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
</div>
