<?php
/**
 * Bulle « Aide » de l'appli (JSON) : le praticien connecté écrit à l'équipe.
 * Même circuit que la bulle du site (includes/tchat.php du site) : alerte
 * Telegram, réponse de l'équipe dans la bulle ou par e-mail, et réponse
 * immédiate de l'assistant IA si elle est activée (Administration > Site public > Tchat).
 *
 * GET  : le fil du praticien (ou {fil:false})
 * POST : {texte} : ajoute un message (crée le fil au premier message)
 */
require_once __DIR__ . '/../data/site-public.php';
require_once __DIR__ . '/../data/formules.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function aideRepondre(int $code, array $donnees): void
{
    http_response_code($code);
    echo json_encode($donnees, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$dossierSite = siteDossierPublic();
if (!$dossierSite) {
    aideRepondre(503, ['erreur' => 'L\'aide n\'est pas disponible pour le moment.']);
}
require_once $dossierSite . '/includes/tchat-ia.php';

// Requêtes venant d'un autre site : refusées (pas de jeton dans l'appli, cookie SameSite)
$origine = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origine !== '') {
    $hote = parse_url($origine, PHP_URL_HOST) . (parse_url($origine, PHP_URL_PORT) ? ':' . parse_url($origine, PHP_URL_PORT) : '');
    if (strcasecmp($hote, $_SERVER['HTTP_HOST'] ?? '') !== 0) {
        aideRepondre(403, ['erreur' => 'Origine non autorisée.']);
    }
}

try {
    $db = getDB();
    $r = tchatReglages($db);
    if (!$r['appli'] && !isAdmin()) {
        aideRepondre(503, ['erreur' => 'L\'aide n\'est pas ouverte pour le moment.']);
    }
    $userId = (int) currentUserId();
    $fil = tchatFilAppli($db, $userId);

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        if (!$fil) {
            aideRepondre(200, ['fil' => false, 'ia' => tchatIaDisponible($db, 'appli')]);
        }
        tchatVu($db, $fil['id']);
        aideRepondre(200, tchatPourVisiteur($db, $fil));
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        aideRepondre(405, ['erreur' => 'Méthode non autorisée.']);
    }

    $entree = json_decode((string) file_get_contents('php://input'), true);
    $texte = is_array($entree) ? trim(mb_substr(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', '', (string) ($entree['texte'] ?? '')), 0, TCHAT_MESSAGE_MAX)) : '';
    if ($texte === '') {
        aideRepondre(400, ['erreur' => 'Message vide.']);
    }
    // 40 messages par heure et par praticien
    $n = $db->prepare("SELECT COUNT(*) FROM tchat_messages m JOIN tchat_fils f ON f.id = m.fil_id
                       WHERE f.user_id = ? AND f.origine = 'appli' AND m.de = 'visiteur' AND m.created_at > (NOW() - INTERVAL 1 HOUR)");
    $n->execute([$userId]);
    if ((int) $n->fetchColumn() >= 40) {
        aideRepondre(429, ['erreur' => 'Beaucoup de messages d\'un coup : l\'équipe vous répond dès que possible.']);
    }

    $nom = trim(currentUserName());
    $formule = formulesListe()[formuleDe($userId)] ?? '';
    if (!$fil) {
        $e = $db->prepare("SELECT email FROM users WHERE id = ?");
        $e->execute([$userId]);
        $filId = tchatCreerAppli($db, $userId, $nom, (string) $e->fetchColumn());
        if (random_int(1, 20) === 1) {
            tchatPurger($db);
        }
    } else {
        $filId = $fil['id'];
    }
    tchatAjouter($db, $filId, 'visiteur', $texte);
    tchatVu($db, $filId);
    $tgId = telegramEnvoyer($db, "🩺 Appli · $nom" . ($formule !== '' ? " (formule $formule)" : '') . " :\n\n$texte"
        . ($fil ? '' : "\n\n↩️ « Répondre » à ce message : votre réponse s'affiche dans la bulle Aide de l'appli (ou part par e-mail)."));
    tchatLierTg($db, $tgId, $filId);

    $fil = tchatFil($db, $filId);
    $rep = tchatIaRepondre($db, $fil, $formule !== '' ? "praticien abonné, formule $formule" : 'praticien');
    if ($rep !== null) {
        tchatLierTg($db, telegramEnvoyer($db, "🤖 L'assistant IA a répondu à $nom :\n\n$rep\n\n↩️ « Répondre » à ce message pour prendre le relais.", $tgId), $filId);
    }
    aideRepondre(200, tchatPourVisiteur($db, tchatFil($db, $filId)));
} catch (Throwable $e) {
    error_log('Aide (tchat appli) : ' . $e->getMessage());
    aideRepondre(500, ['erreur' => 'Le message n\'est pas parti. Réessayez dans un instant.']);
}
