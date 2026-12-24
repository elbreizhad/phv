<?php
/**
 * Suppression d'une consultation (cascade sur reponses, synthese, phv).
 */
$db = getDB();
$userId = currentUserId();
$consultId = (int) getPost('consultation_id');
$returnTo = getPost('return_to', 'dashboard');

if (!$consultId) { redirect('dashboard'); }

$stmt = $db->prepare('SELECT id, client_id FROM consultations WHERE id = ? AND user_id = ?');
$stmt->execute([$consultId, $userId]);
$consult = $stmt->fetch();
if (!$consult) { redirect('dashboard'); }

try { // les suivis à 7 et 21 jours pas encore partis n'ont plus de raison d'être
    $db->prepare("DELETE FROM questionnaires_cliente WHERE consultation_id = ? AND user_id = ? AND type = 'suivi' AND envoye_at IS NULL AND rempli_at IS NULL")->execute([$consultId, $userId]);
} catch (PDOException $e) {
    // table créée à la prochaine mise à niveau
}
$db->prepare('DELETE FROM consultations WHERE id = ? AND user_id = ?')->execute([$consultId, $userId]);

flashSet('success', 'Consultation supprimée.');

if ($returnTo === 'client-view') {
    redirect('client-view', ['id' => $consult['client_id']]);
} else {
    redirect($returnTo);
}
