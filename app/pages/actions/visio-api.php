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
        $poste = visioPoste($in['poste'] ?? '');
        $ici = (string)($s['poste_c'] ?? '');
        $navigateur = static fn(string $p): string => explode('.', $p)[0];
        if ($action === 'arrivee') {
            $autre = $poste !== '' && $ici !== '' && $navigateur($poste) !== $navigateur($ici);
            if ($autre && visioClientPresent($s)) {
                visioFin(409, ['ok' => false, 'erreur' => 'quelqu\'un y est déjà avec ce lien. Si c\'est vous sur un autre appareil, fermez-y la page, attendez quinze secondes']);
            }
            if ($autre && $s['admise']) { // autre appareil : le praticien refait entrer
                $db->prepare('UPDATE visio_salles SET admise = 0 WHERE id = ?')->execute([$sid]);
            }
            if ($poste !== '') {
                $db->prepare('UPDATE visio_salles SET poste_c = ? WHERE id = ?')->execute([$poste, $sid]);
            }
            $accord = isset($in['accord_transcription']) ? (int)!empty($in['accord_transcription']) : null; // null : question non posée
            $db->prepare("UPDATE visio_salles SET client_arrive_at = COALESCE(client_arrive_at, NOW()), client_vu_at = NOW(), accord_transcription = ?, accord_at = IF(? IS NULL, NULL, NOW()) WHERE id = ?")
                ->execute([$accord, $accord, $sid]);
            $db->prepare("DELETE FROM visio_signaux WHERE salle_id = ? AND created_at < NOW() - INTERVAL 1 DAY")->execute([$sid]);
            $dernier = (int)$db->query("SELECT COALESCE(MAX(id), 0) FROM visio_signaux WHERE salle_id = $sid")->fetchColumn();
            visioSignal($db, $sid, 'c', 'client_pret');
            $s = visioSalleParToken($db, (string)$in['t']);
            visioFin(200, ['ok' => true, 'etat' => visioEtat($s), 'dernier' => $dernier, 'ice' => visioIceServers()]);
        }
        if ($poste !== '' && $ici !== '' && $poste !== $ici) { // séance reprise dans un autre onglet
            visioFin(200, ['ok' => true, 'etat' => ['ailleurs' => true] + visioEtat($s), 'signaux' => []]);
        }
        if ($action === 'signal') {
            $type = (string)($in['type'] ?? '');
            if (!in_array($type, ['answer', 'ice', 'bye', 'rappel'], true)) {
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
    if (sessionRefusee() !== null || !empty($_SESSION['mdp_a_changer'])) {
        visioFin(401, ['ok' => false, 'erreur' => 'Session expirée : reconnectez-vous.']);
    }
    $userId = currentUserId();
    $consultId = (int)($in['consultation_id'] ?? 0);
    if (!phvBetaConsultation($db, $consultId, $userId)) {
        visioFin(404, ['ok' => false, 'erreur' => 'Consultation introuvable.']);
    }
    // Accès terminé : une visio en cours peut finir, pas en ouvrir une ni demander un règlement
    if (in_array($action, ['ouvrir', 'admettre', 'paiement'], true) && !isAdmin() && !hasActiveSubscription($userId)) {
        visioFin(403, ['ok' => false, 'erreur' => 'Votre accès est terminé : choisissez une formule pour ouvrir une visio.']);
    }
    if ($action === 'ouvrir') {
        require_once __DIR__ . '/../../data/formules.php';
        if (!formuleAuMoins($userId, 'pro')) {
            visioFin(403, ['ok' => false, 'erreur' => 'La visio intégrée est comprise dans les formules Pro et Premium.']);
        }
    }
    $s = visioSalle($db, $consultId, $userId, $action === 'ouvrir');
    if (!$s) {
        visioFin(404, ['ok' => false, 'erreur' => 'Aucune visio ouverte.']);
    }
    $sid = (int)$s['id'];
    // Un seul onglet, un seul appareil tient l'appel : sinon les deux se le reprennent sans fin
    $poste = visioPoste($in['poste'] ?? '');
    $tenu = $poste !== '' && !empty($s['poste_p']) && $s['poste_p'] !== $poste;
    if ($action === 'ouvrir' && $tenu && empty($in['prendre']) && $s['praticien_vu_at'] && time() - strtotime($s['praticien_vu_at']) < 10) {
        visioFin(200, ['ok' => true, 'ailleurs' => true]);
    }
    if ($tenu && in_array($action, ['poll', 'signal'], true)) {
        visioFin(200, ['ok' => true, 'etat' => ['ailleurs' => true] + visioEtat($s), 'signaux' => []]);
    }
    if ($poste !== '' && in_array($action, ['ouvrir', 'poll'], true)) {
        $db->prepare('UPDATE visio_salles SET poste_p = ?, praticien_vu_at = NOW() WHERE id = ?')->execute([$poste, $sid]);
    }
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
        case 'paiement':
            require_once __DIR__ . '/../../data/paiements.php';
            if (!payPraticienActif(payPraticien($db, $userId))) {
                visioFin(400, ['ok' => false, 'erreur' => 'Choisissez d\'abord vos moyens de paiement (Réglages › Moyens de paiement).']);
            }
            if ($deja = paySeanceReglee($db, $userId, $consultId)) {
                visioFin(400, ['ok' => false, 'erreur' => 'cette séance est déjà réglée (' . payEuros($deja) . '). Pour un supplément, faites une facture.']);
            }
            $montant = (int)round((float)str_replace(',', '.', (string)($in['montant'] ?? '0')) * 100);
            $libelle = 'Séance de naturopathie';
            if ($pid = (int)($in['prestation_id'] ?? 0)) {
                $st = $db->prepare("SELECT nom, tarif FROM prestations WHERE id = ? AND user_id = ?");
                $st->execute([$pid, $userId]);
                if ($pr = $st->fetch()) {
                    [$montant, $libelle] = [(int)round((float)$pr['tarif'] * 100), $pr['nom']];
                }
            }
            $st = $db->prepare("SELECT c.id, c.email FROM consultations co JOIN clients c ON c.id = co.client_id WHERE co.id = ? AND co.user_id = ?");
            $st->execute([$consultId, $userId]);
            $cl = $st->fetch() ?: [];
            try {
                paySeanceCreer($db, $userId, ['libelle' => $libelle, 'montant_cents' => $montant, 'contexte' => 'avant_visio',
                    'consultation_id' => $consultId, 'client_id' => $cl['id'] ?? null, 'email' => $cl['email'] ?? null]);
            } catch (RuntimeException $e) {
                visioFin(400, ['ok' => false, 'erreur' => messageErreur($e)]);
            }
            visioFin(200, ['ok' => true, 'etat' => visioEtat($s)]);
        case 'fiche':
            $f = visioFichePourCliente((string)($in['nom'] ?? ''));
            visioFin($f ? 200 : 404, $f ? ['ok' => true, 'fiche' => $f] : ['ok' => false, 'erreur' => 'Fiche introuvable.']);
        default: // poll
            visioFin(200, ['ok' => true, 'etat' => visioEtat($s), 'signaux' => visioSignaux($db, $sid, 'p', $depuis)]);
    }
} catch (PDOException $e) {
    visioFin(500, ['ok' => false, 'erreur' => 'Visio indisponible (base de données) : lancez le déploiement deux fois.']);
}
