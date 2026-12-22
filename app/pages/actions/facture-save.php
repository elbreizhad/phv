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
$modePaiement = getPost('mode_paiement') ?: null;
$statut = getPost('statut', 'brouillon');
$notes = getPost('notes');
$mentionsLegales = getPost('mentions_legales');
$lignes = is_array($_POST['lignes'] ?? null) ? $_POST['lignes'] : [];

// Vérifier que le client appartient à l'utilisateur
$clientStmt = $db->prepare("SELECT id FROM clients WHERE id = ? AND user_id = ?");
$clientStmt->execute([$clientId, $userId]);
if (!$clientStmt->fetch()) {
    flashSet('error', 'Client invalide.');
    redirect('factures');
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
    $qte = max(0, (float) ($ligne['quantite'] ?? 1));
    $prix = max(0, (float) ($ligne['prix'] ?? 0));
    $lignesValides[] = [$description, $qte, $prix, round($qte * $prix, 2)];
    $montantHt += $qte * $prix;
}
$montantHt = round($montantHt, 2);
$montantTva = 0.0;
$montantTtc = $montantHt;

if (empty($lignesValides)) {
    flashSet('error', 'La facture doit contenir au moins une ligne.');
    redirect('facture-new', $factureId ? ['id' => $factureId] : []);
}
if ($dateFacture === '') {
    flashSet('error', 'La date de facture est obligatoire.');
    redirect('facture-new', $factureId ? ['id' => $factureId] : []);
}

try {
    $db->beginTransaction();

    if ($factureId) {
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
    if ($manqueFacture !== null) {
        flashSet('error', 'Facture gardée en brouillon. ' . $manqueFacture);
    } else {
        flashSet('success', getPost('facture_id') ? 'Facture modifiée.' : 'Facture créée avec succès.');
    }
    redirect('facture-view', ['id' => $factureId]);

} catch (Exception $e) {
    $db->rollBack();
    flashSet('error', "Erreur lors de l'enregistrement de la facture.");
    redirect('facture-new', getPost('facture_id') ? ['id' => (int) getPost('facture_id')] : []);
}
