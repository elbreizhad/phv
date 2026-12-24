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

// Visio intégrée : le lien de la cliente se prépare depuis le rendez-vous
// (action rdv-visio), rattaché à sa consultation.
if ($typeRdv === 'visio') {
    $visioEnabled = true;
}
$typeRdv = isset(RDV_TYPES[$typeRdv]) ? $typeRdv : 'suivi';

// Lieu choisi dans le formulaire (absent : ancien formulaire resté ouvert)
require_once __DIR__ . '/../../data/agenda.php';
require_once __DIR__ . '/../../data/reservation-suite.php';
require_once __DIR__ . '/../../data/formules.php';
$lieuRdv = isset(RESA_LIEUX[getPost('lieu_rdv')]) ? getPost('lieu_rdv') : null;
if (!formuleAuMoins($userId, 'pro')) { // pas de visio dans cette formule
    $visioEnabled = false;
    $typeRdv = $typeRdv === 'visio' ? 'suivi' : $typeRdv;
}
if ($lieuRdv === 'visio' && !formuleAuMoins($userId, 'pro')) {
    $lieuRdv = 'cabinet';
}
if ($lieuRdv !== null) {
    $visioEnabled = $lieuRdv === 'visio';
    if ($lieuRdv === 'telephone' && $typeRdv !== 'autre') {
        $typeRdv = 'telephone';
        $couleur = RDV_TYPES['telephone']['couleur'] ?? $couleur;
    }
}
$lieuTexte = $lieuRdv === null ? null : ($lieuRdv === 'cabinet' ? resaAdresseCabinet($db, $userId) : RESA_LIEUX[$lieuRdv]);

// Séance choisie parmi celles du praticien (même retirée depuis)
$prestation = null;
if ((int)getPost('prestation_id')) {
    $st = $db->prepare('SELECT id, nom FROM prestations WHERE id = ? AND user_id = ?');
    $st->execute([(int)getPost('prestation_id'), $userId]);
    $prestation = $st->fetch() ?: null;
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

$heureValide = static fn(string $h): bool => preg_match('/^([01]\d|2[0-3]):[0-5]\d(:\d\d)?$/', $h) === 1;
$tarif = nombreSaisi((string)$tarif, 0, 99999);
$refus = !dateSaisie($dateRdv) || !$heureValide($heureDebut) ? "la date et l'heure de début sont obligatoires"
    : ($heureFin && (!$heureValide($heureFin) || strtotime($heureFin) <= strtotime($heureDebut)) ? "l'heure de fin doit être après l'heure de début (et avant minuit)"
    : ($tarif === false ? "le tarif n'est pas valide" : (mb_strlen($titre) > 200 ? 'le titre est trop long' : '')));
if ($refus !== '') {
    saisieGarder('rdv');
    flashSet('error', "Rendez-vous non enregistré : $refus.");
    redirect('agenda', dateSaisie($dateRdv) ? ['date' => $dateRdv] : []);
}
if ($heureFin) {
    $dureeMinutes = max(5, (int)((strtotime($heureFin) - strtotime($heureDebut)) / 60)); // l'heure de fin fait foi
}

// Chevauchement avec un autre rendez-vous non annulé du même praticien :
// on enregistre quand même (cas volontaire possible) mais on prévient.
$overlapStmt = $db->prepare("
    SELECT titre, heure_debut FROM rendez_vous
    WHERE user_id = ? AND date_rdv = ? AND id != ? AND statut NOT IN ('annule', 'no_show')
      AND heure_debut < ? AND heure_fin > ?
    LIMIT 1
");
$overlapStmt->execute([$userId, $dateRdv, $rdvId, $heureFin, $heureDebut]);
$overlap = $overlapStmt->fetch();

// Rendez-vous déplacé ?
$ancien = null;
if ($rdvId) {
    $st = $db->prepare('SELECT * FROM rendez_vous WHERE id = ? AND user_id = ?');
    $st->execute([$rdvId, $userId]);
    if (!($ancien = $st->fetch())) {
        flashSet('error', 'Rendez-vous introuvable.');
        redirect('agenda');
    }
}
$deplace = $ancien && ($ancien['date_rdv'] !== $dateRdv || substr((string)$ancien['heure_debut'], 0, 5) !== substr($heureDebut, 0, 5));

// Annulé puis enregistré à une date à venir : il a de nouveau lieu
$replanifie = $ancien && $ancien['statut'] === 'annule' && strtotime("$dateRdv $heureDebut") >= time();

if ($rdvId) {
    // Mise à jour
    $stmt = $db->prepare("
        UPDATE rendez_vous SET
            client_id = ?, titre = ?, type_rdv = ?, date_rdv = ?,
            heure_debut = ?, heure_fin = ?, duree_minutes = ?,
            tarif = ?, notes = ?, couleur = ?,
            visio_enabled = ?,
            updated_at = NOW()
        WHERE id = ? AND user_id = ?
    ");
    $stmt->execute([
        $clientId, $titre, $typeRdv, $dateRdv,
        $heureDebut, $heureFin, $dureeMinutes,
        $tarif, $notes, $couleur,
        (int)$visioEnabled,
        $rdvId, $userId
    ]);
    if ($replanifie) {
        $db->prepare("UPDATE rendez_vous SET statut = 'planifie', rappel_envoye = 0, rappel_essais = 0 WHERE id = ? AND user_id = ? AND statut = 'annule'")->execute([$rdvId, $userId]);
        try {
            $db->prepare("UPDATE rendez_vous SET resa_etat = 'confirmee' WHERE id = ? AND user_id = ? AND resa_etat IN ('annulee', 'refusee') AND client_id IS NOT NULL")->execute([$rdvId, $userId]);
        } catch (PDOException $e) {
            // colonnes de la réservation créées à la prochaine mise à niveau
        }
    }
    flashSet('success', $replanifie ? 'Rendez-vous replanifié : il a de nouveau lieu.' : 'Rendez-vous modifié avec succès.');
    $rdvEnregistre = $rdvId;
} else {
    // Création
    $stmt = $db->prepare("
        INSERT INTO rendez_vous (user_id, client_id, titre, type_rdv, date_rdv, heure_debut, heure_fin, duree_minutes, tarif, notes, couleur, visio_enabled)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $userId, $clientId, $titre, $typeRdv, $dateRdv,
        $heureDebut, $heureFin, $dureeMinutes, $tarif, $notes, $couleur,
        (int)$visioEnabled
    ]);
    flashSet('success', 'Rendez-vous créé avec succès.');
    $rdvEnregistre = (int)$db->lastInsertId();
}

// Séance et lieu (colonnes de la réservation en ligne)
try {
    if (isset($_POST['prestation_id'])) {
        $db->prepare('UPDATE rendez_vous SET prestation_id = ?, prestation_nom = ? WHERE id = ? AND user_id = ?')
            ->execute([$prestation['id'] ?? null, $prestation['nom'] ?? null, $rdvEnregistre, $userId]);
    }
    if ($lieuTexte !== null) {
        $db->prepare('UPDATE rendez_vous SET lieu = ?, resa_lieu = IF(resa_token IS NULL, resa_lieu, ?) WHERE id = ? AND user_id = ?')
            ->execute([$lieuTexte, $lieuRdv, $rdvEnregistre, $userId]);
    }
} catch (PDOException $e) {
    // colonnes créées à la prochaine mise à niveau
}

// Déplacé : le rappel repart pour la nouvelle date, la séance préparée suit
if ($deplace) {
    try {
        $db->prepare("UPDATE rendez_vous SET rappel_envoye = 0, rappel_essais = 0, statut = IF(statut IN ('termine', 'no_show') AND ? >= NOW(), 'planifie', statut) WHERE id = ? AND user_id = ?")
            ->execute([$dateRdv . ' ' . $heureDebut, $rdvEnregistre, $userId]);
    } catch (PDOException $e) {
        error_log('Rappel du rendez-vous déplacé : ' . $e->getMessage());
    }
    if (!empty($ancien['consultation_id'])) {
        $db->prepare("UPDATE consultations SET date_consultation = ? WHERE id = ? AND user_id = ? AND DATE(date_consultation) = ? AND statut <> 'terminee'")
            ->execute([$dateRdv, (int)$ancien['consultation_id'], $userId, $ancien['date_rdv']]);
    }
}
// Visio : lien toujours prêt et valable jusqu'au lendemain de la date en cours
if ($clientId && $visioEnabled && formuleAuMoins($userId, 'pro')) {
    try {
        $stR = $db->prepare("SELECT * FROM rendez_vous WHERE id = ? AND user_id = ?");
        $stR->execute([$rdvEnregistre, $userId]);
        $rdvLu = $stR->fetch();
        if ($rdvLu && ($replanifie || !rdvVisioFaite($db, $rdvLu))) {
            rdvPreparerVisio($db, $rdvLu, $userId);
        }
    } catch (Throwable $e) {
        error_log('Visio du rendez-vous : ' . $e->getMessage());
    }
}
if (($deplace || $replanifie) && $clientId && getPost('envoyer_confirmation') !== '1') {
    flashSet('warning', ($replanifie ? 'Rendez-vous replanifié' : 'Rendez-vous déplacé') . ". Le client n'a pas été prévenu : pensez à l'avertir.");
}

// Confirmation par e-mail à la cliente (avec le lien de visio si besoin)
if (getPost('envoyer_confirmation') === '1' && $clientId && !empty($rdvEnregistre)) {
    require_once __DIR__ . '/../../data/agenda.php';
    require_once __DIR__ . '/../../data/formules.php';
    try {
        $msgConf = rdvEnvoyerConfirmation($db, (int)$rdvEnregistre, $userId, (bool)$rdvId);
    } catch (Throwable $e) {
        $msgConf = "La confirmation n'a pas pu être envoyée (relancez le déploiement si la visio vient d'être mise à jour).";
    }
    flashSet(str_starts_with($msgConf, 'Confirmation envoyée') ? 'success' : 'warning', 'Rendez-vous enregistré. ' . $msgConf);
}

// Rendez-vous fixé depuis une demande de la page publique : elle est classée
$demandeClassee = false;
if (!$rdvId && $clientId && (int)getPost('demande_id')) {
    require_once __DIR__ . '/../../data/demandes.php';
    demandeRelier($db, (int)$userId, (int)getPost('demande_id'), (int)$clientId);
    require_once __DIR__ . '/../../data/paiements.php';
    payRelierDemande($db, (int)$userId, (int)getPost('demande_id'), $rdvEnregistre, (int)$clientId);
    $demandeClassee = demandeClasser($db, (int)$userId, (int)getPost('demande_id'));
}
if ($demandeClassee && !empty($_SESSION['flash'])) {
    $_SESSION['flash']['message'] .= ' La demande est classée dans « Traitées ».';
}

if ($overlap) {
    // s'ajoute au message déjà prévu (« client pas prévenu », « confirmation non envoyée »…)
    flashSet('warning', rtrim((string)($_SESSION['flash']['message'] ?? 'Rendez-vous enregistré.')) . ' Attention : il chevauche « ' . $overlap['titre'] . ' » (' . substr($overlap['heure_debut'], 0, 5) . ').');
}

redirect('agenda', ['date' => $dateRdv]);
