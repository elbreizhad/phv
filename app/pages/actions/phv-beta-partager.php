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
    $db->prepare("UPDATE phv_beta SET partage_token = NULL, partage_at = NULL WHERE consultation_id = ? AND user_id = ?")->execute([$consultId, $userId]);
    flashSet('success', 'Partage retiré : le lien ne fonctionne plus.');
} elseif (!empty($contenu['ia']['a_verifier'])) {
    flashSet('error', "Le brouillon de l'IA doit d'abord être relu et validé avant d'être envoyé à la cliente.");
} else {
    $db->prepare("UPDATE phv_beta SET partage_token = COALESCE(partage_token, ?), partage_at = NOW() WHERE consultation_id = ? AND user_id = ?")
        ->execute([bin2hex(random_bytes(16)), $consultId, $userId]);
    flashSet('success', 'Programme validé : envoyez le lien à la cliente.');
}
redirect('phv-beta', ['id' => $consultId]);
