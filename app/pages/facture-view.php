<?php
/**
 * Vue détaillée d'une facture
 */
$db = getDB();
$userId = currentUserId();
$factureId = (int)getGet('id');

// Récupérer la facture
$stmt = $db->prepare("
    SELECT f.*, c.nom AS client_nom, c.prenom AS client_prenom, c.adresse AS client_adresse, c.email AS client_email, c.telephone AS client_tel
    FROM factures f
    JOIN clients c ON f.client_id = c.id
    WHERE f.id = ? AND f.user_id = ?
");
$stmt->execute([$factureId, $userId]);
$facture = $stmt->fetch();

if (!$facture) {
    flashSet('error', 'Facture non trouvée.');
    redirect('factures');
}

// Récupérer les lignes
$lignesStmt = $db->prepare("SELECT * FROM facture_lignes WHERE facture_id = ?");
$lignesStmt->execute([$factureId]);
$lignes = $lignesStmt->fetchAll();

// Paramètres praticien
$settingsStmt = $db->prepare("SELECT * FROM user_settings WHERE user_id = ?");
$settingsStmt->execute([$userId]);
$settings = $settingsStmt->fetch() ?: [];

// Règlement en ligne (lien envoyé à la cliente)
require_once __DIR__ . '/../data/paiements.php';
require_once __DIR__ . '/../data/factures.php';
$payLien = null;
$payActif = false;
try {
    $payLien = paySeanceLiee($db, $userId, 'facture_id', $factureId);
    $payActif = payPraticienActif(payPraticien($db, $userId));
} catch (PDOException $e) {
}

// Info praticien
$userStmt = $db->prepare("SELECT * FROM users WHERE id = ?");
$userStmt->execute([$userId]);
$praticien = $userStmt->fetch();
$emetteur = factureEmetteur($db, $userId);
$estAvoir = (float)$facture['montant_ttc'] < 0;
$avoir = $estAvoir ? null : factureAvoirDe($db, $factureId);
$brouillon = $facture['statut'] === 'brouillon' && empty($lectureSeule);
$pretAEmettre = $brouillon && factureRefusEmission($facture) === null;
$aEncaisser = (in_array($facture['statut'], ['envoyee', 'en_retard'], true) && empty($lectureSeule)) || $pretAEmettre;
?>

<div class="page-header">
    <div>
        <h1><?= $estAvoir ? 'Avoir' : 'Facture' ?> <?= e(factureNumeroAffiche($facture['numero_facture'])) ?></h1>
        <p class="subtitle">
            <?php [$fLib, $fBadge] = factureStatutAffiche($facture); ?><span class="badge <?= $fBadge ?>"><?= e($fLib) ?></span>
        </p>
    </div>
    <div class="d-flex gap-1 flex-wrap">
        <a href="<?= url('factures') ?>" class="btn btn-secondary">Retour</a>
        <a href="<?= url('facture-export', ['id' => $factureId]) ?>" class="btn btn-outline" target="_blank">Imprimer / PDF</a>
        <?php if ($facture['statut'] === 'brouillon' && empty($lectureSeule)): ?>
            <a href="<?= url('facture-new', ['id' => $factureId]) ?>" class="btn <?= $pretAEmettre ? 'btn-secondary' : 'btn-primary' ?>">Modifier</a>
            <?php if ($pretAEmettre): ?>
            <form method="POST" style="display: inline;" onsubmit="return confirm('Une fois émise, la facture reçoit son numéro et ne pourra plus être modifiée ni supprimée. Continuer ?');">
                <input type="hidden" name="action" value="facture-emettre">
                <input type="hidden" name="facture_id" value="<?= $factureId ?>">
                <button type="submit" class="btn btn-primary">Émettre la facture</button>
            </form>
            <?php endif; ?>
            <form method="POST" style="display: inline;" onsubmit="return confirm('Supprimer ce brouillon de facture ?');">
                <input type="hidden" name="action" value="facture-delete">
                <input type="hidden" name="facture_id" value="<?= $factureId ?>">
                <button type="submit" class="btn btn-danger">Supprimer</button>
            </form>
        <?php endif; ?>
        <?php if (!$estAvoir && !$avoir && in_array($facture['statut'], ['envoyee', 'en_retard', 'payee'], true) && empty($lectureSeule)): ?>
            <form method="POST" style="display: inline;" onsubmit="return confirm('<?= $facture['statut'] === 'payee' ? 'Établir un avoir ? À faire si vous remboursez le client : le montant sera retiré de vos encaissements du jour.' : 'Annuler cette facture ? Un avoir est établi, avec son propre numéro : une facture émise ne se supprime pas.' ?>');">
                <input type="hidden" name="action" value="facture-avoir">
                <input type="hidden" name="facture_id" value="<?= $factureId ?>">
                <button type="submit" class="btn btn-secondary"><?= $facture['statut'] === 'payee' ? 'Rembourser (avoir)' : 'Annuler (avoir)' ?></button>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="page-body animate-in">
    <?php if ($avoir || ($estAvoir && !empty($facture['avoir_de']))): ?>
    <div class="alert alert-info mb-2"><span><?= $avoir ? 'Cette facture est annulée par l\'avoir' : 'Cet avoir annule' ?>
        <a href="<?= url('facture-view', ['id' => $avoir ? $avoir['id'] : $facture['avoir_de']]) ?>"><?= $avoir ? e($avoir['numero_facture']) : 'cette facture' ?></a>.</span></div>
    <?php endif; ?>
    <?php if ($aEncaisser): ?>
    <div class="card mb-2" id="encaisser">
        <div class="card-header"><h3>Encaisser</h3></div>
        <div class="card-body">
            <form method="POST" class="d-flex gap-1 flex-wrap" style="align-items:flex-end">
                <input type="hidden" name="action" value="facture-payer">
                <input type="hidden" name="retour" value="facture-view">
                <input type="hidden" name="facture_id" value="<?= $factureId ?>">
                <div><label class="form-label" for="enc-mode">Moyen de paiement</label>
                    <select name="mode_paiement" id="enc-mode" class="form-control" required style="width:auto">
                        <option value="">Choisir…</option>
                        <?php foreach (MODES_PAIEMENT as $k => $l): ?><option value="<?= $k ?>" <?= $facture['mode_paiement'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                    </select></div>
                <div><label class="form-label" for="enc-date">Payée le</label>
                    <input type="date" name="date_paiement" id="enc-date" class="form-control" required value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" style="width:auto"></div>
                <button type="submit" class="btn btn-success">Marquer comme payée</button>
            </form>
            <?php if ($pretAEmettre): ?><p class="text-sm text-muted" style="margin:.6rem 0 0">Déjà payée ? Ce bouton l'émet et la marque payée : elle ne sera plus modifiable.</p><?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
    <?php if ($payLien || ($payActif && in_array($facture['statut'], ['brouillon', 'envoyee', 'en_retard'], true))): ?>
    <div class="card mb-2">
        <div class="card-header"><h3>Règlement en ligne</h3></div>
        <div class="card-body">
            <?php if ($payLien && $payLien['statut'] !== 'annule'): ?>
                <?= payBlocLien($payLien, $facture['client_email'] ?: null, ['retour' => 'facture-view', 'facture_id' => $factureId]) ?>
            <?php elseif ($payActif && in_array($facture['statut'], ['brouillon', 'envoyee', 'en_retard'], true)): ?>
                <form method="POST" class="d-flex gap-1" style="flex-wrap:wrap;align-items:center">
                    <input type="hidden" name="action" value="paiement-demander">
                    <input type="hidden" name="facture_id" value="<?= $factureId ?>">
                    <input type="hidden" name="retour" value="facture-view">
                    <span>Envoyez au client un lien pour régler <?= e(payEuros((int)round((float)$facture['montant_ttc'] * 100))) ?> avec les moyens que vous proposez.</span>
                    <button type="submit" class="btn btn-primary btn-sm">Créer le lien de règlement</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
    <div class="card">
        <div class="card-body">
            <!-- En-tête facture -->
            <div class="facture-header" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 2rem; margin-bottom: 2rem;">
                <div class="facture-from">
                    <h4 style="color: var(--sage-700); margin-bottom: 0.5rem;"><?= e(trim((string)($settings['nom_cabinet'] ?? '')) ?: trim($praticien['prenom'] . ' ' . $praticien['nom'])) ?></h4>
                    <p class="text-sm text-muted">
                        <?php if (trim((string)($settings['nom_cabinet'] ?? '')) !== ''): ?><?= e($praticien['prenom'] . ' ' . $praticien['nom']) ?><br><?php endif; ?>
                        <?= nl2br(e($emetteur['adresse'])) ?><br>
                        <?php if ($emetteur['telephone']): ?>Tel: <?= e($emetteur['telephone']) ?><br><?php endif; ?>
                        <?php if ($emetteur['email']): ?>Email: <?= e($emetteur['email']) ?><br><?php endif; ?>
                        <?php if ($emetteur['siret']): ?>SIRET: <?= e($emetteur['siret']) ?><?php endif; ?>
                    </p>
                </div>
                <div class="facture-to" style="text-align: right;">
                    <h4 style="color: var(--text-muted); margin-bottom: 0.5rem;">Facturé à</h4>
                    <p>
                        <strong><?= e($facture['client_prenom'] . ' ' . $facture['client_nom']) ?></strong><br>
                        <?php if ($facture['client_adresse']): ?><?= nl2br(e($facture['client_adresse'])) ?><br><?php endif; ?>
                        <?php if ($facture['client_email']): ?><?= e($facture['client_email']) ?><br><?php endif; ?>
                        <?php if ($facture['client_tel']): ?><?= e($facture['client_tel']) ?><?php endif; ?>
                    </p>
                </div>
            </div>

            <!-- Infos facture -->
            <div class="facture-info" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 1rem; padding: 1rem; background: var(--cream-50); border-radius: var(--radius-sm); margin-bottom: 2rem;">
                <div>
                    <span class="text-sm text-muted">N° Facture</span><br>
                    <strong><?= e(factureNumeroAffiche($facture['numero_facture'])) ?></strong>
                </div>
                <div>
                    <span class="text-sm text-muted">Date d'émission</span><br>
                    <strong><?= formatDate($facture['date_facture']) ?></strong>
                </div>
                <div>
                    <span class="text-sm text-muted">Date d'échéance</span><br>
                    <strong><?= formatDate($facture['date_echeance']) ?></strong>
                </div>
                <div>
                    <span class="text-sm text-muted">Mode de paiement</span><br>
                    <strong><?= MODES_PAIEMENT[$facture['mode_paiement']] ?? '-' ?></strong>
                </div>
            </div>

            <!-- Lignes -->
            <div style="overflow-x:auto"><table class="table" style="margin-bottom: 2rem;">
                <thead>
                    <tr>
                        <th>Description</th>
                        <th style="text-align: right;">Quantité</th>
                        <th style="text-align: right;">Prix unitaire</th>
                        <th style="text-align: right;">Montant</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($lignes as $ligne): ?>
                    <tr>
                        <td><?= e($ligne['description']) ?></td>
                        <td style="text-align: right;"><?= number_format($ligne['quantite'], 2, ',', ' ') ?></td>
                        <td style="text-align: right;"><?= number_format($ligne['prix_unitaire'], 2, ',', ' ') ?> €</td>
                        <td style="text-align: right;"><strong><?= number_format($ligne['montant'], 2, ',', ' ') ?> €</strong></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>

            <!-- Totaux -->
            <div style="display: flex; justify-content: flex-end;">
                <div style="width: 300px; max-width: 100%;">
<?php if ($facture['montant_tva'] > 0): ?>
                    <div class="total-row" style="display: flex; justify-content: space-between; padding: 0.5rem 0;">
                        <span>Total HT</span>
                        <span><?= number_format($facture['montant_ht'], 2, ',', ' ') ?> €</span>
                    </div>
<?php endif; ?>
                    <?php if ($facture['montant_tva'] > 0): ?>
                    <div class="total-row" style="display: flex; justify-content: space-between; padding: 0.5rem 0;">
                        <span>TVA (<?= $facture['taux_tva'] ?>%)</span>
                        <span><?= number_format($facture['montant_tva'], 2, ',', ' ') ?> €</span>
                    </div>
                    <?php endif; ?>
                    <div class="total-row" style="display: flex; justify-content: space-between; padding: 1rem 0; border-top: 2px solid var(--sage-300); margin-top: 0.5rem; font-size: 1.3rem; font-weight: 700; color: var(--sage-700);">
                        <span><?= $facture['montant_tva'] > 0 ? 'Total TTC' : 'Total' ?></span>
                        <span><?= number_format($facture['montant_ttc'], 2, ',', ' ') ?> €</span>
                    </div>
                </div>
            </div>

            <?php if ($facture['statut'] === 'payee' && $facture['date_paiement']): ?>
            <div class="alert alert-success mt-2">
                <strong><?= $estAvoir ? 'Remboursé' : 'Payée' ?> le <?= formatDate($facture['date_paiement']) ?></strong>
                <?php if ($facture['reference_paiement']): ?> - Réf: <?= e($facture['reference_paiement']) ?><?php endif; ?>
            </div>
            <?php endif; ?>

            <?php if ($facture['notes']): ?>
            <div style="margin-top: 2rem; padding: 1rem; background: var(--sage-50); border-radius: var(--radius-sm);">
                <strong>Notes :</strong><br>
                <?= nl2br(e($facture['notes'])) ?>
            </div>
            <?php endif; ?>

            <?php if ($facture['mentions_legales']): ?>
            <div style="margin-top: 1rem; padding-top: 1rem; border-top: 1px solid var(--cream-200); font-size: 0.8rem; color: var(--text-muted);">
                <?= nl2br(e($facture['mentions_legales'])) ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>
