<?php
$db = getDB();
$userId = currentUserId();
$clientId = (int) getGet('client_id');

// Récupérer le client
$stmt = $db->prepare('SELECT * FROM clients WHERE id = ? AND user_id = ? AND archive_at IS NULL');
$stmt->execute([$clientId, $userId]);
$client = $stmt->fetch();

if (!$client) {
    $clientsStmt = $db->prepare('SELECT id, prenom, nom FROM clients WHERE user_id = ? AND archive_at IS NULL ORDER BY nom, prenom');
    $clientsStmt->execute([$userId]);
    $clientsList = $clientsStmt->fetchAll();
    ?>
    <div class="page-header">
        <div>
            <h1>Nouvelle consultation</h1>
            <p class="subtitle">Pour quel client ?</p>
        </div>
        <a href="<?= url('consultations') ?>" class="btn btn-secondary">Retour</a>
    </div>
    <div class="page-body animate-in">
        <div class="card" style="max-width: 700px;">
            <div class="card-body">
                <?php if (empty($clientsList)): ?>
                    <p class="text-muted">Vous n'avez pas encore de client. Créez d'abord sa fiche, puis démarrez la consultation depuis celle-ci.</p>
                    <a href="<?= url('client-new') ?>" class="btn btn-primary">Créer un client</a>
                <?php else: ?>
                    <form method="GET" action="<?= APP_URL ?>/index.php">
                        <input type="hidden" name="page" value="consultation-new">
                        <div class="form-group">
                            <label class="form-label">Client <span class="required">*</span></label>
                            <select name="client_id" class="form-control" required>
                                <option value="">Sélectionner un client...</option>
                                <?php foreach ($clientsList as $c): ?>
                                    <option value="<?= (int) $c['id'] ?>"><?= e($c['nom'] . ' ' . $c['prenom']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-actions" style="display:flex;gap:.75rem;">
                            <button type="submit" class="btn btn-primary">Continuer</button>
                            <a href="<?= url('client-new') ?>" class="btn btn-outline">Nouveau client</a>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php
    return;
}

// Rendez-vous qui a déjà sa séance (visio préparée) : on l'ouvre, jamais une deuxième
require_once __DIR__ . '/../data/agenda.php';
if ((int)getGet('rdv_id') && ($dejaSeance = rdvSeance($db, (int)getGet('rdv_id'), (int)$userId, $clientId))) {
    redirect('consultation-beta', ['id' => $dejaSeance]);
}
$seanceDuJour = (int)getGet('rdv_id') ? null : rdvSeanceDuJour($db, (int)$userId, $clientId);

$nbC = $db->prepare("SELECT COUNT(*) FROM consultations WHERE client_id = ? AND user_id = ?");
$nbC->execute([$clientId, $userId]);
$nbConsult = (int) $nbC->fetchColumn();
?>

<div class="page-header">
    <div>
        <h1>Nouvelle consultation</h1>
        <p class="subtitle">Pour <?= e($client['prenom'] . ' ' . $client['nom']) ?></p>
    </div>
    <a href="<?= url('client-view', ['id' => $clientId]) ?>" class="btn btn-secondary">Retour</a>
</div>

<div class="page-body animate-in">
    <div class="card" style="max-width: 700px;">
        <div class="card-body">
            <?php if ($seanceDuJour): ?>
            <div class="alert alert-info mb-2"><span>Ce client a déjà une séance prête pour son rendez-vous de <?= e(substr($seanceDuJour['heure_debut'], 0, 5)) ?> aujourd'hui : <a href="<?= url('consultation-beta', ['id' => $seanceDuJour['id']]) ?>">l'ouvrir</a>. Ci-dessous, vous en créez une autre.</span></div>
            <?php endif; ?>
            <form method="POST" action="<?= url('consultation-new') ?>">
                <input type="hidden" name="action" value="consultation-create">
                <input type="hidden" name="client_id" value="<?= $clientId ?>">
                <input type="hidden" name="rdv_id" value="<?= (int)getGet('rdv_id') ?>">

                <div class="form-group">
                    <label class="form-label">Type de séance <span class="required">*</span></label>
                    <div class="d-flex gap-1">
                        <label class="form-check">
                            <input type="radio" name="type_seance" value="premiere" <?= $nbConsult === 0 ? 'checked' : '' ?>>
                            <span class="form-check-label">Première séance (~1h15)</span>
                        </label>
                        <label class="form-check" style="margin-left: 1.5rem;">
                            <input type="radio" name="type_seance" value="suivi" <?= $nbConsult > 0 ? 'checked' : '' ?>>
                            <span class="form-check-label">Séance de suivi (~45min)</span>
                        </label>
                    </div>
                </div>


                <div class="form-group">
                    <label class="form-label">Date de consultation <span class="required">*</span></label>
                    <input type="date" name="date_consultation" class="form-control" value="<?= date('Y-m-d') ?>" required style="max-width: 250px;">
                </div>

                <div class="form-group">
                    <label class="form-label">Catégorie du motif</label>
                    <select name="motif_categorie" class="form-control" id="motifCategorie">
                        <option value="">Sélectionner...</option>
                        <?php foreach (MOTIF_CATEGORIES as $key => $label): ?>
                            <option value="<?= $key ?>"><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="form-hint">Aide à proposer les fiches et les repères utiles pendant la séance</p>
                </div>

                <div class="form-group">
                    <label class="form-label">Motif de consultation <span class="required">*</span></label>
                    <textarea name="motif" class="form-control" rows="4" required placeholder="Décrivez le motif de la consultation tel que formulé par le client..."></textarea>
                    <p class="form-hint">Prenez environ 10 minutes pour explorer le motif avec le client</p>
                </div>

                <div class="d-flex justify-between" style="margin-top: 2rem;">
                    <a href="<?= url('client-view', ['id' => $clientId]) ?>" class="btn btn-secondary">Annuler</a>
                    <button type="submit" class="btn btn-terra btn-lg">Démarrer la consultation</button>
                </div>
            </form>
        </div>
    </div>
</div>
