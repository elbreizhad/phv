<?php
// Ouvre une consultation au bon endroit : écran de séance (bêta), trame V2,
// ou étape courante du questionnaire classique.
$db = getDB();
$consultId = (int) getGet('id');
$userId = currentUserId();

$stmt = $db->prepare("SELECT * FROM consultations WHERE id = ? AND user_id = ?");
$stmt->execute([$consultId, $userId]);
$c = $stmt->fetch();

if (!$c) {
    redirect('dashboard');
}
try {
    $st = $db->prepare("SELECT 1 FROM consultation_beta WHERE consultation_id = ? AND user_id = ?");
    $st->execute([$consultId, $userId]);
    if ($st->fetchColumn()) {
        redirect('consultation-beta', ['id' => $consultId]);
    }
} catch (PDOException $e) {
    // table de la consultation bêta pas encore créée
}
$etape = max(1, (int) ($c['current_step'] ?? 1));
if (($c['trame_version'] ?? 'v1') === 'v2') {
    redirect('consultation-v2', ['id' => $consultId, 'step' => min(15, $etape)]);
}
redirect('consultation-step' . min(6, $etape), ['id' => $consultId]);
