<?php
/**
 * Signalisation de la visio (JSON). Deux côtés :
 *  - la cliente, identifiée par le jeton de son lien (sans compte) ;
 *  - la praticienne, connectée, propriétaire de la consultation.
 * Ne transporte que de courts messages de mise en relation ; l'image, le son
 * et le texte transcrit passent directement d'un navigateur à l'autre.
 */
require_once __DIR__ . '/../../data/consultation-beta.php';
require_once __DIR__ . '/../../data/visio.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function visioFin(int $code, array $data): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'phv-visio') {
    visioFin(403, ['ok' => false, 'erreur' => 'Requête refusée.']);
}
$raw = (string)file_get_contents('php://input');
if (strlen($raw) > 200000) {
    visioFin(413, ['ok' => false, 'erreur' => 'Message trop long.']);
}
$in = json_decode($raw, true);
if (!is_array($in)) {
    visioFin(400, ['ok' => false, 'erreur' => 'Données illisibles.']);
}
$action = (string)($in['action'] ?? '');
$depuis = max(0, (int)($in['depuis'] ?? 0));
$db = getDB();

try {
    // ---------- côté cliente ----------
    if (isset($in['t'])) {
        $s = visioSalleParToken($db, (string)$in['t']);
        if (!$s) {
            visioFin(404, ['ok' => false, 'erreur' => 'Lien expiré ou inconnu.']);
        }
        if ($s['statut'] === 'terminee') {
            visioFin(200, ['ok' => true, 'etat' => visioEtat($s), 'signaux' => []]);
        }
        $sid = (int)$s['id'];
        if ($action === 'arrivee') {
            $accord = !empty($in['accord_transcription']) ? 1 : 0;
            $db->prepare("UPDATE visio_salles SET client_arrive_at = COALESCE(client_arrive_at, NOW()), client_vu_at = NOW(), accord_transcription = ?, accord_at = NOW() WHERE id = ?")
                ->execute([$accord, $sid]);
            $db->prepare("DELETE FROM visio_signaux WHERE salle_id = ? AND created_at < NOW() - INTERVAL 1 DAY")->execute([$sid]);
            $dernier = (int)$db->query("SELECT COALESCE(MAX(id), 0) FROM visio_signaux WHERE salle_id = $sid")->fetchColumn();
            visioSignal($db, $sid, 'c', 'client_pret');
            $s = visioSalleParToken($db, (string)$in['t']);
            visioFin(200, ['ok' => true, 'etat' => visioEtat($s), 'dernier' => $dernier, 'ice' => visioIceServers()]);
        }
        if ($action === 'signal') {
            $type = (string)($in['type'] ?? '');
            if (!in_array($type, ['answer', 'ice', 'bye'], true)) {
                visioFin(400, ['ok' => false, 'erreur' => 'Type inconnu.']);
            }
            visioSignal($db, $sid, 'c', $type, $in['contenu'] ?? null);
            visioFin(200, ['ok' => true]);
        }
        // poll
        if ($s['client_arrive_at']) {
            $db->prepare("UPDATE visio_salles SET client_vu_at = NOW() WHERE id = ?")->execute([$sid]);
        }
        visioFin(200, ['ok' => true, 'etat' => visioEtat($s), 'signaux' => $s['admise'] ? visioSignaux($db, $sid, 'c', $depuis) : []]);
    }

    // ---------- côté praticienne ----------
    if (!isLoggedIn()) {
        visioFin(401, ['ok' => false, 'erreur' => 'Session expirée : reconnectez-vous.']);
    }
    $userId = currentUserId();
    $consultId = (int)($in['consultation_id'] ?? 0);
    if (!phvBetaConsultation($db, $consultId, $userId)) {
        visioFin(404, ['ok' => false, 'erreur' => 'Consultation introuvable.']);
    }
    $s = visioSalle($db, $consultId, $userId, $action === 'ouvrir');
    if (!$s) {
        visioFin(404, ['ok' => false, 'erreur' => 'Aucune visio ouverte.']);
    }
    $sid = (int)$s['id'];
    switch ($action) {
        case 'ouvrir':
            $dernier = (int)$db->query("SELECT COALESCE(MAX(id), 0) FROM visio_signaux WHERE salle_id = $sid")->fetchColumn();
            visioFin(200, ['ok' => true, 'url' => visioUrlClient($s['token']), 'etat' => visioEtat($s), 'ice' => visioIceServers(), 'dernier' => $dernier]);
        case 'admettre':
            $db->prepare("UPDATE visio_salles SET admise = 1 WHERE id = ?")->execute([$sid]);
            $s['admise'] = 1;
            visioFin(200, ['ok' => true, 'etat' => visioEtat($s)]);
        case 'signal':
            $type = (string)($in['type'] ?? '');
            if (!in_array($type, ['offer', 'ice', 'bye'], true)) {
                visioFin(400, ['ok' => false, 'erreur' => 'Type inconnu.']);
            }
            visioSignal($db, $sid, 'p', $type, $in['contenu'] ?? null);
            visioFin(200, ['ok' => true]);
        case 'terminer':
            $db->prepare("UPDATE visio_salles SET statut = 'terminee' WHERE id = ?")->execute([$sid]);
            $db->prepare("DELETE FROM visio_signaux WHERE salle_id = ?")->execute([$sid]);
            visioFin(200, ['ok' => true]);
        case 'fiche':
            $f = visioFichePourCliente((string)($in['nom'] ?? ''));
            visioFin($f ? 200 : 404, $f ? ['ok' => true, 'fiche' => $f] : ['ok' => false, 'erreur' => 'Fiche introuvable.']);
        default: // poll
            visioFin(200, ['ok' => true, 'etat' => visioEtat($s), 'signaux' => visioSignaux($db, $sid, 'p', $depuis)]);
    }
} catch (PDOException $e) {
    visioFin(500, ['ok' => false, 'erreur' => 'Visio indisponible (base de données) : lancez le déploiement deux fois.']);
}
