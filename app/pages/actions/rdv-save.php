<?php
/**
 * Action: Sauvegarder un rendez-vous
 */
$db = getDB();
$userId = currentUserId();

$rdvId = (int)getPost('rdv_id');
$clientId = getPost('client_id') ?: null;
$typeRdv = getPost('type_rdv', 'premiere_consultation');
$titre = getPost('titre') ?: (RDV_TYPES[$typeRdv]['label'] ?? 'Rendez-vous');
$dateRdv = getPost('date_rdv');
$heureDebut = getPost('heure_debut');
$heureFin = getPost('heure_fin');
$dureeMinutes = (int)getPost('duree_minutes', 60);
$tarif = getPost('tarif') ?: null;
$notes = getPost('notes');
$couleur = RDV_TYPES[$typeRdv]['couleur'] ?? '#4a6741';
$visioEnabled = (bool)getPost('visio_enabled', false);

// Générer lien visio si c'est une téléconsultation
$visioRoomId = null;
$visioPassword = null;
if ($visioEnabled || $typeRdv === 'visio') {
    $visioEnabled = true;
    $visioRoomId = 'phv-' . bin2hex(random_bytes(8));
    $visioPassword = strtoupper(bin2hex(random_bytes(3)));
}

// Si client sélectionné, vérifier qu'il appartient au praticien et utiliser
// son nom comme titre ; sinon on ignore le client fourni (ne doit pas
// pouvoir rattacher un RDV au client d'un autre praticien).
if ($clientId) {
    $clientStmt = $db->prepare("SELECT nom, prenom FROM clients WHERE id = ? AND user_id = ?");
    $clientStmt->execute([$clientId, $userId]);
    $client = $clientStmt->fetch();
    if ($client) {
        $titre = $client['prenom'] . ' ' . $client['nom'];
    } else {
        $clientId = null;
    }
}

// Calcul heure fin si pas fournie
if (!$heureFin && $heureDebut && $dureeMinutes) {
    $debut = strtotime($heureDebut);
    $fin = $debut + ($dureeMinutes * 60);
    $heureFin = date('H:i', $fin);
}

if ($dateRdv === '' || $heureDebut === '') {
    flashSet('error', "La date et l'heure de début du rendez-vous sont obligatoires.");
    redirect('agenda', $dateRdv ? ['date' => $dateRdv] : []);
}
if ($heureFin && strtotime($heureFin) <= strtotime($heureDebut)) {
    flashSet('error', "L'heure de fin doit être après l'heure de début.");
    redirect('agenda', ['date' => $dateRdv]);
}

// Chevauchement avec un autre rendez-vous non annulé du même praticien :
// on enregistre quand même (cas volontaire possible) mais on prévient.
$overlapStmt = $db->prepare("
    SELECT titre, heure_debut FROM rendez_vous
    WHERE user_id = ? AND date_rdv = ? AND id != ? AND statut != 'annule'
      AND heure_debut < ? AND heure_fin > ?
    LIMIT 1
");
$overlapStmt->execute([$userId, $dateRdv, $rdvId, $heureFin, $heureDebut]);
$overlap = $overlapStmt->fetch();

if ($rdvId) {
    // Mise à jour
    if ($visioEnabled) {
        // Vérifier si visio existe déjà
        $checkStmt = $db->prepare("SELECT visio_room_id FROM rendez_vous WHERE id = ? AND user_id = ?");
        $checkStmt->execute([$rdvId, $userId]);
        $existing = $checkStmt->fetch();
        if ($existing && $existing['visio_room_id']) {
            // Garder l'ancien lien visio
            $visioRoomId = $existing['visio_room_id'];
            $visioPassword = null; // Ne pas écraser
        }
    }

    $stmt = $db->prepare("
        UPDATE rendez_vous SET
            client_id = ?, titre = ?, type_rdv = ?, date_rdv = ?,
            heure_debut = ?, heure_fin = ?, duree_minutes = ?,
            tarif = ?, notes = ?, couleur = ?,
            visio_enabled = ?,
            visio_room_id = COALESCE(?, visio_room_id),
            visio_password = COALESCE(?, visio_password),
            updated_at = NOW()
        WHERE id = ? AND user_id = ?
    ");
    $stmt->execute([
        $clientId, $titre, $typeRdv, $dateRdv,
        $heureDebut, $heureFin, $dureeMinutes,
        $tarif, $notes, $couleur,
        $visioEnabled, $visioRoomId, $visioPassword,
        $rdvId, $userId
    ]);
    flashSet('success', 'Rendez-vous modifié avec succès.');
} else {
    // Création
    $stmt = $db->prepare("
        INSERT INTO rendez_vous (user_id, client_id, titre, type_rdv, date_rdv, heure_debut, heure_fin, duree_minutes, tarif, notes, couleur, visio_enabled, visio_room_id, visio_password)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $userId, $clientId, $titre, $typeRdv, $dateRdv,
        $heureDebut, $heureFin, $dureeMinutes, $tarif, $notes, $couleur,
        $visioEnabled, $visioRoomId, $visioPassword
    ]);
    flashSet('success', 'Rendez-vous créé avec succès.');
}

if ($overlap) {
    flashSet('warning', 'Rendez-vous enregistré, mais attention : il chevauche « ' . $overlap['titre'] . ' » (' . substr($overlap['heure_debut'], 0, 5) . ').');
}

redirect('agenda', ['date' => $dateRdv]);
