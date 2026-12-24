<?php
/**
 * Action: Créer une facture ou modifier un brouillon
 */
require_once __DIR__ . '/../../data/factures.php';
$db = getDB();
$userId = currentUserId();

$clientId = (int)getPost('client_id');
$consultationId = getPost('consultation_id') ?: null;
$numeroFacture = factureNumeroProvisoire(); // numéro définitif à l'émission
$dateFacture = getPost('date_facture');
$dateEcheance = getPost('date_echeance') ?: null;
$modePaiement = isset(MODES_PAIEMENT[getPost('mode_paiement')]) ? getPost('mode_paiement') : null;
$statut = getPost('statut', 'brouillon');
$notes = getPost('notes');
$mentionsLegales = getPost('mentions_legales');
$lignes = is_array($_POST['lignes'] ?? null) ? $_POST['lignes'] : [];

// Vérifier que le client appartient à l'utilisateur
$clientStmt = $db->prepare("SELECT id FROM clients WHERE id = ? AND user_id = ?");
$clientStmt->execute([$clientId, $userId]);
if (!$clientStmt->fetch()) {
    saisieGarder('facture');
    flashSet('error', 'Choisissez un client.');
    redirect('facture-new', (int)getPost('facture_id') ? ['id' => (int)getPost('facture_id')] : []);
}

// Vérifier que la consultation (si fournie) appartient aussi à l'utilisateur
if ($consultationId) {
    $consultCheck = $db->prepare("SELECT id FROM consultations WHERE id = ? AND user_id = ?");
    $consultCheck->execute([$consultationId, $userId]);
    if (!$consultCheck->fetch()) {
        $consultationId = null;
    }
}

$factureId = (int) getPost('facture_id');
if ($factureId) {
    $existing = $db->prepare("SELECT statut FROM factures WHERE id = ? AND user_id = ?");
    $existing->execute([$factureId, $userId]);
    $existingStatut = $existing->fetchColumn();
    if ($existingStatut === false) {
        flashSet('error', 'Facture non trouvée.');
        redirect('factures');
    }
    if ($existingStatut !== 'brouillon') {
        flashSet('error', 'Une facture émise ne peut plus être modifiée.');
        redirect('facture-view', ['id' => $factureId]);
    }
}

if (!in_array($statut, ['brouillon', 'envoyee'], true)) {
    $statut = 'brouillon';
}

// Émettre demande une identité complète : sinon la saisie est gardée en brouillon
$manqueFacture = $statut === 'brouillon' ? null : factureManque($db, $userId);
if ($manqueFacture !== null) {
    $statut = 'brouillon';
}

// Les totaux sont recalculés ici à partir des lignes : on ne fait pas
// confiance aux montants calculés par le navigateur.
$lignesValides = [];
$montantHt = 0.0;
foreach ($lignes as $ligne) {
    if (!is_array($ligne)) {
        continue;
    }
    $description = trim($ligne['description'] ?? '');
    if ($description === '') {
        continue;
    }
    $qte = min(9999, max(0, round((float)str_replace(',', '.', (string)($ligne['quantite'] ?? 1)), 2)));
    $prix = min(99999, max(0, round((float)str_replace(',', '.', (string)($ligne['prix'] ?? 0)), 2)));
    $montant = round($qte * $prix, 2);
    $lignesValides[] = [mb_substr($description, 0, 255), $qte, $prix, $montant];
    $montantHt += $montant; // somme des montants affichés
}
$montantHt = round($montantHt, 2);
$montantTva = 0.0;
$montantTtc = $montantHt;

$refus = !$lignesValides ? 'il faut au moins une ligne' : ($montantHt > 9999999 ? 'le total est trop élevé'
    : (!dateSaisie($dateFacture) ? "la date de facture n'est pas valide"
    : ($statut !== 'brouillon' && $dateFacture > date('Y-m-d') ? 'une facture ne peut pas être émise avec une date future'
    : ($statut !== 'brouillon' && $montantTtc <= 0 ? 'une facture à 0 € ne peut pas être émise, enregistrez-la en brouillon'
    : ($dateEcheance !== null && (!dateSaisie($dateEcheance) || $dateEcheance < $dateFacture) ? "l'échéance doit être le jour de la facture ou après" : '')))));
if ($refus !== '') {
    saisieGarder('facture');
    flashSet('error', "Facture non enregistrée : $refus. Votre saisie est gardée.");
    redirect('facture-new', $factureId ? ['id' => $factureId] : []);
}

try {
    $db->beginTransaction();

    if ($factureId) {
        // émise entre-temps dans un autre onglet : elle ne se modifie plus
        $st = $db->prepare('SELECT statut FROM factures WHERE id = ? AND user_id = ? FOR UPDATE');
        $st->execute([$factureId, $userId]);
        if ($st->fetchColumn() !== 'brouillon') {
            $db->rollBack();
            flashSet('error', "Cette facture vient d'être émise ailleurs : elle ne peut plus être modifiée.");
            redirect('facture-view', ['id' => $factureId]);
        }
        $db->prepare("
            UPDATE factures SET client_id = ?, consultation_id = ?, date_facture = ?, date_echeance = ?,
                montant_ht = ?, montant_tva = ?, montant_ttc = ?, statut = ?, mode_paiement = ?, notes = ?, mentions_legales = ?
            WHERE id = ? AND user_id = ?
        ")->execute([
            $clientId, $consultationId, $dateFacture, $dateEcheance,
            $montantHt, $montantTva, $montantTtc, $statut, $modePaiement, $notes, $mentionsLegales,
            $factureId, $userId
        ]);
        $db->prepare("DELETE FROM facture_lignes WHERE facture_id = ?")->execute([$factureId]);
    } else {
        $stmt = $db->prepare("
            INSERT INTO factures (user_id, client_id, consultation_id, numero_facture, date_facture, date_echeance, montant_ht, taux_tva, montant_tva, montant_ttc, statut, mode_paiement, notes, mentions_legales)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $userId, $clientId, $consultationId, $numeroFacture, $dateFacture, $dateEcheance,
            $montantHt, 0, $montantTva, $montantTtc, $statut, $modePaiement, $notes, $mentionsLegales
        ]);
        $factureId = (int) $db->lastInsertId();
    }

    // Émise : elle reçoit maintenant son numéro définitif, à la suite des précédentes
    if ($statut !== 'brouillon') {
        factureAttribuerNumero($db, $factureId, $userId);
    }

    $ligneStmt = $db->prepare("INSERT INTO facture_lignes (facture_id, description, quantite, prix_unitaire, montant) VALUES (?, ?, ?, ?, ?)");
    foreach ($lignesValides as [$description, $qte, $prix, $montant]) {
        $ligneStmt->execute([$factureId, $description, $qte, $prix, $montant]);
    }

    $db->commit();
    require_once __DIR__ . '/../../data/paiements.php';
    $recu = payReglementRecu($db, $userId, $factureId);
    if ($manqueFacture !== null) {
        flashSet('error', 'Facture gardée en brouillon. ' . $manqueFacture);
    } else {
        $st = $db->prepare('SELECT date_facture FROM factures WHERE id = ?');
        $st->execute([$factureId]);
        $dateEmise = (string)$st->fetchColumn();
        flashSet('success', (getPost('facture_id') ? 'Facture modifiée.' : 'Facture créée.')
            . ($dateEmise !== $dateFacture ? ' Elle est datée du ' . formatDate($dateEmise) . ' : une facture ne peut pas porter une date plus ancienne que la précédente.' : '')
            . ($recu ? ' Le client a déjà réglé ' . payEuros((int)$recu['montant_cents']) . ' pour cette séance' . ($statut !== 'brouillon' ? ' : elle est marquée payée.' : ' : elle sera marquée payée quand vous l\'émettrez.') : ''));
    }
    redirect('facture-view', ['id' => $factureId]);

} catch (Exception $e) {
    $db->rollBack();
    error_log('Facture : ' . $e->getMessage());
    saisieGarder('facture');
    flashSet('error', "Erreur lors de l'enregistrement de la facture.");
    redirect('facture-new', getPost('facture_id') ? ['id' => (int) getPost('facture_id')] : []);
}
