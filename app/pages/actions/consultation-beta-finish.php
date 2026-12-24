<?php
/**
 * Action « Rédiger le PHV » de la consultation bêta : reporte les fiches
 * retenues en séance dans le PHV bêta, puis ouvre celui-ci.
 * (Les notes sont déjà enregistrées par la page, juste avant l'envoi.)
 */
require_once __DIR__ . '/../../data/ia.php';

$db = getDB();
$userId = currentUserId();
$consultId = (int)getPost('consultation_id');

if (!phvBetaConsultation($db, $consultId, $userId)) {
    flashSet('error', 'Consultation introuvable.');
    redirect('consultations');
}

// La séance passe à l'étape « PHV » (elle sera « Terminée » une fois le PHV partagé)
$db->prepare("UPDATE consultations SET statut = 'phv' WHERE id = ? AND user_id = ? AND statut NOT IN ('phv', 'terminee')")->execute([$consultId, $userId]);

// Brouillon rédigé par l'IA (Premium)
if (getPost('ia') === '1') {
    $consultation = phvBetaConsultation($db, $consultId, $userId);
    $seance = consultBetaCharger($db, $consultId, $userId);
    $refus = !iaAccesBrouillon($userId) ? "Le brouillon par l'IA est compris dans les formules Pro et Premium." : iaRefusSeance($seance);
    if ($refus !== null) {
        flashSet('error', $refus);
        redirect('consultation-beta', ['id' => $consultId]);
    }
    session_write_close(); // l'appel peut durer une minute : ne bloque pas les autres onglets
    try {
        $brouillon = iaBrouillonPhv($db, $userId, $consultation, $seance);
        $erreur = null;
    } catch (RuntimeException $e) {
        $erreur = messageErreur($e);
    }
    session_start();
    if ($erreur !== null) {
        flashSet('error', $erreur);
        redirect('consultation-beta', ['id' => $consultId]);
    }
    $actuel = phvBetaContenu($db, $consultId);
    $brouillon['fiches'] = array_values(array_unique(array_merge($actuel['fiches'], $brouillon['fiches'])));
    if (!phvBetaVide($actuel)) {
        $brouillon['precedent'] = phvBetaGarder($actuel); // un PHV déjà commencé se retrouve d'un clic
    }
    phvBetaEnregistrer($db, $consultId, $userId, $brouillon);
    flashSet('success', "Brouillon rédigé par l'IA : relisez chaque section, vérifiez les points signalés, puis cochez « J'ai relu et validé ».");
    redirect('phv-beta', ['id' => $consultId]);
}

try {
    $seance = consultBetaCharger($db, $consultId, $userId);
    $n = consultBetaPreremplirPhv($db, $consultId, $userId, $seance['fiches_retenues']);
    flashSet('success', $n > 0
        ? "Notes enregistrées. PHV pré-rempli avec $n fiche" . ($n > 1 ? 's' : '') . ' retenue' . ($n > 1 ? 's' : '') . ' en séance : relisez et adaptez.'
        : 'Notes enregistrées.');
} catch (PDOException $e) {
    flashSet('error', "Le PHV n'a pas pu être pré-rempli (tables à créer : relancez le déploiement).");
    redirect('consultation-beta', ['id' => $consultId]);
}
redirect('phv-beta', ['id' => $consultId]);
