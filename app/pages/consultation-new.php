<?php
$db = getDB();
$userId = currentUserId();
$clientId = (int) getGet('client_id');

// Récupérer le client
$stmt = $db->prepare('SELECT * FROM clients WHERE id = ? AND user_id = ?');
$stmt->execute([$clientId, $userId]);
$client = $stmt->fetch();

if (!$client) {
    $clientsStmt = $db->prepare('SELECT id, prenom, nom FROM clients WHERE user_id = ? ORDER BY nom, prenom');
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
            <form method="POST" action="<?= url('consultation-new') ?>">
                <input type="hidden" name="action" value="consultation-create">
                <input type="hidden" name="client_id" value="<?= $clientId ?>">

                <div class="form-group">
                    <label class="form-label">Type de séance <span class="required">*</span></label>
                    <div class="d-flex gap-1">
                        <label class="form-check">
                            <input type="radio" name="type_seance" value="premiere" <?= $nbConsult === 0 ? 'checked' : '' ?>>
                            <label>Première séance (~1h15)</label>
                        </label>
                        <label class="form-check" style="margin-left: 1.5rem;">
                            <input type="radio" name="type_seance" value="suivi" <?= $nbConsult > 0 ? 'checked' : '' ?>>
                            <label>Séance de suivi (~45min)</label>
                        </label>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Déroulé de la séance <span class="required">*</span></label>
                    <div class="parcours-choix">
                        <label class="parcours-option">
                            <input type="radio" name="parcours" value="classique" checked>
                            <span><strong>Consultation classique</strong><small>Le questionnaire, étape par étape, puis la synthèse et le PHV.</small></span>
                        </label>
                        <label class="parcours-option">
                            <input type="radio" name="parcours" value="beta">
                            <span><strong>Consultation bêta</strong> <em class="parcours-beta">BÊTA</em><small>Un écran pour la séance : notes rapides, repères de l'anamnèse, alertes de sécurité et fiches suggérées, puis le PHV bêta.</small></span>
                        </label>
                    </div>
                </div>
                <style>
                .parcours-choix{display:grid;grid-template-columns:1fr 1fr;gap:.75rem}
                @media(max-width:600px){.parcours-choix{grid-template-columns:1fr}}
                .parcours-option{display:flex;gap:.6rem;align-items:flex-start;border:1px solid #d9e0d6;border-radius:10px;padding:.75rem;cursor:pointer}
                .parcours-option:has(input:checked){border-color:var(--primary,#2d5a3d);background:#f3f8f1}
                .parcours-option input{margin-top:.25rem}
                .parcours-option small{display:block;color:#6b7280;margin-top:.2rem;line-height:1.35}
                .parcours-beta{font-style:normal;font-size:.68rem;font-weight:700;background:#fff1e3;color:#8a3a0f;border-radius:999px;padding:.05rem .45rem}
                </style>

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
                    <p class="form-hint">Aide à orienter les questions du bilan systémique</p>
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
