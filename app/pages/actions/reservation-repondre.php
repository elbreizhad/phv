<?php
/** Action : accepter ou refuser un rendez-vous demandé en ligne (Demandes de RDV, agenda, tableau de bord). */
require_once __DIR__ . '/../../data/reservation-suite.php';

$db = getDB();
$resa = resaDuPraticien($db, (int)currentUserId(), (int)getPost('rdv_id'));
$versAgenda = $page === 'agenda';
if (!$resa || $resa['statut'] !== 'planifie') {
    flashSet('error', 'Ce rendez-vous a déjà été traité ou annulé.');
} elseif ($action === 'resa-refuser') {
    resaAnnuler($db, $resa, 'praticien');
    flashSet('success', emailPret() ? 'Rendez-vous refusé, le client est prévenu par e-mail. Le créneau est de nouveau libre.' : 'Rendez-vous refusé. L\'envoi d\'e-mails n\'est pas configuré : prévenez le client.');
} else {
    // Réservation dont le premier traitement n'a pas eu lieu (page fermée trop tôt)
    $db->prepare("UPDATE rendez_vous SET resa_etat = 'attente' WHERE id = ? AND resa_etat = 'nouvelle'")->execute([(int)$resa['id']]);
    $envoi = resaConfirmer($db, $resa);
    flashSet(str_starts_with($envoi, 'Confirmation envoyée') ? 'success' : 'warning', 'Rendez-vous du ' . resaQuand($resa) . ' accepté. ' . $envoi);
}
redirect($versAgenda ? 'agenda' : 'demandes', $versAgenda && $resa ? ['date' => $resa['date_rdv']] : []);
