<?php
/**
 * API JSON de la consultation bêta : enregistrement de l'état de la séance
 * (notes, mode, accord, repères, fiches retenues) et fiches suggérées.
 * Appelée par la page à chaque note ajoutée et régulièrement.
 */
require_once __DIR__ . '/../../data/ia.php';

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
    $base = [
        'ok' => true,
        'enregistre_a' => date('H:i'),
        'nb_notes' => count($etat['notes']),
        'consentement_at' => $etat['consentement_at'],
        'mode' => $etat['mode'],
        'suggestions' => consultBetaSuggestions($db, $consultation),
    ];

    // Un autre onglet a ajouté ou retiré des notes : la page se remet à jour
    if (isset($in['nb']) && (int)$in['nb'] !== count($etat['notes'])) {
        $base['notes'] = $etat['notes'];
    }

    // Traitements et antécédents des séances précédentes, recopiés dans la fiche du client
    if (($in['action'] ?? '') === 'sante_fiche') {
        santeAjouterFiche($db, $userId, (int)$consultation['client_id'], $consultId);
        consultBetaApiFin(200, $base);
    }

    // Questionnaires de la cliente (avant séance, suivi J+7 / J+21)
    $action = $in['action'] ?? '';
    if ($action === 'questionnaire_creer') {
        $type = ($in['type'] ?? '') === 'suivi' ? 'suivi' : 'avant';
        $existants = questPourSeance($db, $userId, (int)$consultation['client_id'], $consultId);
        if ($type === 'avant' && (!$existants['avant'] || $existants['avant']['expire'])) {
            questCreer($db, $userId, (int)$consultation['client_id'], $consultId, 'avant');
        } elseif ($type === 'suivi' && !$existants['suivis']) {
            $date = substr((string)$consultation['date_consultation'], 0, 10);
            foreach ([7, 21] as $j) {
                questCreer($db, $userId, (int)$consultation['client_id'], $consultId, 'suivi', $j, date('Y-m-d', strtotime("$date +$j days")));
            }
        }
    }
    $base['questionnaires'] = questPourSeance($db, $userId, (int)$consultation['client_id'], $consultId);

    // Questions suggérées par l'IA (Premium), sur demande
    if (($in['action'] ?? '') === 'questions') {
        $refus = !iaAcces($userId) ? "L'IA n'est pas disponible pour votre compte (formule Premium)." : iaRefusSeance($etat);
        if ($refus !== null) {
            consultBetaApiFin(200, $base + ['erreur_ia' => $refus]);
        }
        session_write_close(); // ne bloque pas les autres onglets pendant l'appel
        try {
            $questions = iaQuestions($userId, $consultation, $etat);
            consultBetaApiFin(200, $base + ['questions' => $questions]);
        } catch (RuntimeException $e) {
            consultBetaApiFin(200, $base + ['erreur_ia' => messageErreur($e)]);
        }
    }

    // Synthèse d'ouverture (séance précédente et suivi), sur demande
    if ($action === 'synthese') {
        $refus = !iaAcces($userId) ? "L'IA n'est pas disponible pour votre compte (formule Premium)." : iaRefusSeance($etat);
        $prec = consultBetaPrecedente($db, $userId, $consultation);
        if ($refus === null && !$prec) {
            $refus = 'Pas de séance précédente pour ce client.';
        }
        if ($refus !== null) {
            consultBetaApiFin(200, $base + ['erreur_ia' => $refus]);
        }
        session_write_close();
        try {
            consultBetaApiFin(200, $base + ['synthese' => iaSynthese($userId, $consultation, $prec)]);
        } catch (RuntimeException $e) {
            consultBetaApiFin(200, $base + ['erreur_ia' => messageErreur($e)]);
        }
    }

    // Relecture de la transcription par l'IA : corrections de mots mal reconnus
    if (($in['action'] ?? '') === 'corrections') {
        $refus = !iaAcces($userId) ? "L'IA n'est pas disponible pour votre compte (formule Premium)." : iaRefusSeance($etat);
        if ($refus !== null) {
            consultBetaApiFin(200, $base + ['erreur_ia' => $refus]);
        }
        $ids = array_values(array_filter(array_map('strval', (array)($in['ids'] ?? [])), 'strlen'));
        session_write_close();
        try {
            consultBetaApiFin(200, $base + ['corrections' => iaCorrections($db, $userId, $consultation, $etat, $ids)]);
        } catch (RuntimeException $e) {
            consultBetaApiFin(200, $base + ['erreur_ia' => messageErreur($e)]);
        }
    }

    consultBetaApiFin(200, $base);
} catch (PDOException $e) {
    consultBetaApiFin(500, ['ok' => false, 'erreur' => "Enregistrement impossible (base de données). Les notes restent gardées sur cet appareil."]);
}
