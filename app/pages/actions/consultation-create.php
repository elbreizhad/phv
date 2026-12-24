<?php
/**
 * Création d'une consultation : toujours l'écran de séance (notes, repères,
 * alertes, fiches) puis le PHV. Les anciens questionnaires (classique et
 * détaillé) restent ouverts pour les consultations déjà commencées, mais on
 * n'en crée plus.
 */
$db = getDB();
$userId = currentUserId();

$clientId = (int) getPost('client_id');
$motif = getPost('motif');
$motifCategorie = getPost('motif_categorie') ?: null;
$typeSeance = getPost('type_seance') === 'suivi' ? 'suivi' : 'premiere';
$dateConsultation = dateSaisie(getPost('date_consultation')) ? getPost('date_consultation') : date('Y-m-d');
$rdvId = (int) getPost('rdv_id');

// Le client doit appartenir au praticien connecté
$clientCheck = $db->prepare("SELECT id FROM clients WHERE id = ? AND user_id = ?");
$clientCheck->execute([$clientId, $userId]);
if (!$clientCheck->fetch()) {
    flashSet('error', 'Client invalide.');
    redirect('clients');
}

require_once __DIR__ . '/../../data/consultation-beta.php';
try {
    syncConsultationBetaSchema($db); // au cas où le déploiement n'a pas encore créé la table
} catch (PDOException $e) {
    flashSet('error', "L'écran de séance n'est pas encore disponible : relancez le déploiement, puis réessayez.");
    redirect('client-view', ['id' => $clientId]);
}

// Le rendez-vous a déjà sa séance : on l'ouvre, jamais une deuxième
require_once __DIR__ . '/../../data/agenda.php';
if ($rdvId && ($dejaSeance = rdvSeance($db, $rdvId, (int)$userId, $clientId))) {
    redirect('consultation-beta', ['id' => $dejaSeance]);
}

// Retour arrière puis nouvel envoi : la séance créée il y a un instant, encore vide, est rouverte
if (!$rdvId) {
    $st = $db->prepare("SELECT c.id FROM consultations c JOIN consultation_beta b ON b.consultation_id = c.id
        WHERE c.user_id = ? AND c.client_id = ? AND DATE(c.date_consultation) = ? AND COALESCE(c.motif, '') = ? AND c.statut = 'en_cours'
          AND c.created_at > NOW() - INTERVAL 30 MINUTE AND COALESCE(JSON_LENGTH(b.notes), 0) = 0 ORDER BY c.id DESC LIMIT 1");
    $st->execute([$userId, $clientId, $dateConsultation, $motif]);
    if ($recente = (int)$st->fetchColumn()) {
        redirect('consultation-beta', ['id' => $recente]);
    }
}

$db->beginTransaction();
try {
    $stmt = $db->prepare("INSERT INTO consultations (client_id, user_id, motif, motif_categorie, date_consultation, type_seance, statut, current_step) VALUES (?, ?, ?, ?, ?, ?, 'en_cours', 1)");
    $stmt->execute([$clientId, $userId, $motif, $motifCategorie, $dateConsultation, $typeSeance]);
    $consultId = (int) $db->lastInsertId();
    consultBetaCreer($db, $consultId, $userId);
    // Démarrée depuis un rendez-vous de l'agenda : on les relie
    if ($rdvId) {
        $db->prepare("UPDATE rendez_vous SET consultation_id = ? WHERE id = ? AND user_id = ? AND client_id = ? AND consultation_id IS NULL")
            ->execute([$consultId, $rdvId, $userId, $clientId]);
    }
    $db->commit();
    if ($rdvId) {
        require_once __DIR__ . '/../../data/paiements.php';
        payRelierSeance($db, (int)$userId, $consultId);
    }
} catch (PDOException $e) {
    $db->rollBack();
    flashSet('error', 'Création de la consultation impossible. Réessayez.');
    redirect('client-view', ['id' => $clientId]);
}

redirect('consultation-beta', ['id' => $consultId]);
