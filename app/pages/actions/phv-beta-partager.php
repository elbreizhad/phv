<?php
/**
 * Action : partager le PHV bêta avec la cliente (lien à jeton) ou retirer le partage.
 * Le partage vaut validation : impossible tant qu'un brouillon de l'IA reste « à vérifier ».
 */
require_once __DIR__ . '/../../data/phv-beta.php';

$db = getDB();
$userId = currentUserId();
$consultId = (int)getPost('consultation_id');
if (!phvBetaConsultation($db, $consultId, $userId)) {
    flashSet('error', 'Consultation introuvable.');
    redirect('consultations');
}
$contenu = phvBetaContenu($db, $consultId);
if ($contenu['nouveau']) {
    flashSet('error', "Enregistrez d'abord le PHV.");
} elseif (getPost('op') === 'retirer') {
    phvBetaRetirerPartage($db, $consultId, $userId);
    flashSet('success', 'Partage retiré : le lien ne fonctionne plus.');
} elseif (!empty($contenu['ia']['a_verifier'])) {
    flashSet('error', "Le brouillon de l'IA doit d'abord être relu et validé avant d'être envoyé au client.");
} elseif (getPost('op') === 'envoyer' && ($refus = phvBetaRefusExemples($contenu))) {
    flashSet('error', 'Pas envoyé : ' . $refus);
} elseif (getPost('op') === 'envoyer') {
    try {
        $erreur = phvBetaEnvoyer($db, $consultId, $userId);
    } catch (PDOException $e) {
        $erreur = 'relancez le déploiement pour activer cet envoi.';
    }
    flashSet($erreur === null ? 'success' : 'error', $erreur === null ? 'Programme envoyé au client par e-mail.' : 'Programme non envoyé : ' . $erreur);
} elseif (phvBetaVide($contenu)) {
    flashSet('error', 'Pas partagé : ' . PHV_MESSAGE_VIDE);
} elseif ($refus = phvBetaRefusExemples($contenu)) {
    flashSet('error', 'Pas partagé : ' . $refus);
} else {
    phvBetaPartager($db, $consultId, $userId);
    flashSet('success', 'Programme validé : envoyez le lien au client.');
}
redirect('phv-beta', ['id' => $consultId]);
