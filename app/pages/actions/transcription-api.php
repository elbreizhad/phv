<?php
/**
 * Transcription d'un morceau audio de la séance (Mistral Voxtral).
 * Reçoit un WAV (passage de parole) + la piste et l'heure de début ;
 * renvoie le texte horodaté. Rien n'est conservé sur le serveur.
 */
require_once __DIR__ . '/../../data/transcription.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function transFin(int $code, array $data): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    transFin(405, ['ok' => false, 'erreur' => 'Méthode non autorisée.']);
}
// En-tête impossible à poser depuis un formulaire d'un autre site (CSRF)
if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'phv-consultation-beta') {
    transFin(403, ['ok' => false, 'erreur' => 'Requête refusée.']);
}

$db = getDB();
$userId = currentUserId();
$consultId = (int)($_POST['consultation_id'] ?? 0);
$piste = (string)($_POST['piste'] ?? '');
$debutMs = (int)($_POST['debut'] ?? 0);

if (!in_array($piste, ['naturo', 'cliente', 'salle'], true)) {
    transFin(400, ['ok' => false, 'erreur' => 'Piste inconnue.']);
}
if (!voxAcces($userId)) {
    transFin(403, ['ok' => false, 'erreur' => "La transcription Voxtral n'est pas activée pour votre compte."]);
}
$f = $_FILES['audio'] ?? null;
if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
    transFin(400, ['ok' => false, 'erreur' => 'Morceau audio manquant.']);
}
if ($f['size'] > 4 * 1024 * 1024) {
    transFin(413, ['ok' => false, 'erreur' => 'Morceau audio trop long.']);
}

try {
    // Page « Tester Voxtral » : un morceau dicté par la praticienne elle-même, hors séance
    if (($_POST['test'] ?? '') === '1') {
        $duree = voxDureeWav($f['tmp_name']);
        if ($duree < 0.3 || $duree > 60) {
            transFin(400, ['ok' => false, 'erreur' => 'Durée du morceau invalide.']);
        }
        $t0 = microtime(true);
        $res = voxTranscrire($db, $userId, null, $f['tmp_name'], $duree);
        transFin(200, ['ok' => true, 'piste' => $piste, 'debut' => $debutMs, 'segments' => $res['segments'], 'modele' => $res['modele'],
            'duree' => round($duree, 1), 'mistral_ms' => (int)round((microtime(true) - $t0) * 1000)]);
    }
    $consultation = phvBetaConsultation($db, $consultId, $userId);
    if (!$consultation) {
        transFin(404, ['ok' => false, 'erreur' => 'Consultation introuvable.']);
    }
    $seance = consultBetaCharger($db, $consultId, $userId);
    if (($seance['mode'] ?? '') !== 'transcription' || empty($seance['consentement_at'])) {
        transFin(403, ['ok' => false, 'erreur' => "Transcription non autorisée : mode Transcription et accord du client nécessaires."]);
    }
    require_once __DIR__ . '/../../data/visio.php';
    if (visioTranscriptionRefusee($db, $consultId, $userId)) {
        transFin(403, ['ok' => false, 'erreur' => "le client n'a pas accepté la transcription : rien n'est transcrit."]);
    }
    $duree = voxDureeWav($f['tmp_name']);
    if ($duree < 0.3 || $duree > 60) {
        transFin(400, ['ok' => false, 'erreur' => 'Durée du morceau invalide.']);
    }
    $res = voxTranscrire($db, $userId, $consultId, $f['tmp_name'], $duree);
    transFin(200, ['ok' => true, 'piste' => $piste, 'debut' => $debutMs, 'segments' => $res['segments'], 'modele' => $res['modele']]);
} catch (RuntimeException $e) {
    transFin(502, ['ok' => false, 'erreur' => messageErreur($e)]);
} catch (PDOException $e) {
    transFin(500, ['ok' => false, 'erreur' => 'Tables absentes : lancez le déploiement (deux fois).']);
} finally {
    if (!empty($f['tmp_name']) && is_file($f['tmp_name'])) {
        @unlink($f['tmp_name']);
    }
}
