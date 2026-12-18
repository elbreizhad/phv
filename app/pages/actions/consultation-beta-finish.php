<?php
/**
 * Action « Rédiger le PHV » de la consultation bêta : reporte les fiches
 * retenues en séance dans le PHV bêta, puis ouvre celui-ci.
 * (Les notes sont déjà enregistrées par la page, juste avant l'envoi.)
 */
require_once __DIR__ . '/../../data/consultation-beta.php';

$db = getDB();
$userId = currentUserId();
$consultId = (int)getPost('consultation_id');

if (!phvBetaConsultation($db, $consultId, $userId)) {
    flashSet('error', 'Consultation introuvable.');
    redirect('consultations');
}

try {
    $seance = consultBetaCharger($db, $consultId, $userId);
    $n = consultBetaPreremplirPhv($db, $consultId, $userId, $seance['fiches_retenues']);
    flashSet('success', $n > 0
        ? "Notes enregistrées. PHV bêta pré-rempli avec $n fiche" . ($n > 1 ? 's' : '') . ' retenue' . ($n > 1 ? 's' : '') . ' en séance : relisez et adaptez.'
        : 'Notes enregistrées.');
} catch (PDOException $e) {
    flashSet('error', "Le PHV bêta n'a pas pu être pré-rempli (tables à créer : relancez le déploiement).");
    redirect('consultation-beta', ['id' => $consultId]);
}
redirect('phv-beta', ['id' => $consultId]);
