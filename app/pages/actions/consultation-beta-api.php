<?php
/**
 * API JSON de la consultation bêta : enregistrement de l'état de la séance
 * (notes, mode, accord, repères, fiches retenues) et fiches suggérées.
 * Appelée par la page à chaque note ajoutée et régulièrement.
 */
require_once __DIR__ . '/../../data/consultation-beta.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function consultBetaApiFin(int $code, array $data): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    consultBetaApiFin(405, ['ok' => false, 'erreur' => 'Méthode non autorisée.']);
}
// En-tête impossible à poser depuis un formulaire d'un autre site : protège
// contre les requêtes intersites (CSRF).
if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'phv-consultation-beta') {
    consultBetaApiFin(403, ['ok' => false, 'erreur' => 'Requête refusée.']);
}

$in = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($in)) {
    consultBetaApiFin(400, ['ok' => false, 'erreur' => 'Données illisibles.']);
}

$db = getDB();
$userId = currentUserId();
$consultId = (int)($in['consultation_id'] ?? 0);

try {
    $consultation = phvBetaConsultation($db, $consultId, $userId);
    if (!$consultation) {
        consultBetaApiFin(404, ['ok' => false, 'erreur' => 'Consultation introuvable.']);
    }
    $etat = consultBetaEnregistrer($db, $consultId, $userId, $in);
    consultBetaApiFin(200, [
        'ok' => true,
        'enregistre_a' => date('H:i'),
        'nb_notes' => count($etat['notes']),
        'consentement_at' => $etat['consentement_at'],
        'suggestions' => consultBetaSuggestions($db, $consultation),
    ]);
} catch (PDOException $e) {
    consultBetaApiFin(500, ['ok' => false, 'erreur' => "Enregistrement impossible (base de données). Les notes restent gardées sur cet appareil."]);
}
