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
?>

<div class="page-header">
    <div>
        <h1><?= $isEdit ? 'Modifier le praticien' : 'Nouveau praticien' ?></h1>
        <p class="subtitle"><?= $isEdit ? e($editedUser['prenom'] . ' ' . $editedUser['nom']) : 'Créer un nouveau compte praticien' ?></p>
    </div>
    <a href="<?= url('admin-users') ?>" class="btn btn-secondary">Retour</a>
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
                    <p class="text-sm text-muted mt-1">Essentiel : catalogue officiel (recherche, ajout, alertes). Pro : + idées de produits pour la cliente. Premium : + IA (questions en séance, brouillon du PHV, suggestions de produits).</p>
                    <?php require_once __DIR__ . '/../data/ia.php'; if (iaCle() === null): ?>
                        <p class="text-sm text-muted mt-1">L'IA n'est pas encore configurée (aucune clé API) : voir <a href="<?= url('admin-ia') ?>">Administration &gt; IA</a>.</p>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <button type="submit" class="btn btn-primary mt-2"><?= $isEdit ? 'Enregistrer' : 'Créer le praticien' ?></button>
            </form>
        </div>
    </div>
</div>
