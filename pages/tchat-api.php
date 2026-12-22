<?php
/**
 * Bulle de discussion du site (JSON).
 *
 * GET                         : messages du fil de ce navigateur (cookie signé)
 * POST {action: 'ouvrir'}     : prénom, joindre (e-mail ou téléphone), texte, ok, site (piège), jeton
 * POST {action: 'envoyer'}    : texte, ajouté au fil et transmis à l'équipe sur Telegram
 */
require_once __DIR__ . '/../includes/tchat-ia.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');

/** Réponse immédiate de l'assistant IA, montrée aussi à l'équipe sous l'alerte Telegram. */
function tchatAvecIa(PDO $db, string $filId, int $tgId): void
{
    $fil = tchatFil($db, $filId);
    $rep = $fil ? tchatIaRepondre($db, $fil) : null;
    if ($rep !== null) {
        tchatLierTg($db, telegramEnvoyer($db, "🤖 L'assistant IA a répondu à {$fil['prenom']} :\n\n$rep\n\n↩️ « Répondre » à ce message pour prendre le relais.", $tgId), $filId);
    }
}

function tchatRepondre(int $code, array $donnees): void
{
    http_response_code($code);
    echo json_encode($donnees, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// Requêtes venant d'un autre site : refusées.
$origine = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origine !== '') {
    $hote = parse_url($origine, PHP_URL_HOST) . (parse_url($origine, PHP_URL_PORT) ? ':' . parse_url($origine, PHP_URL_PORT) : '');
    if (strcasecmp($hote, $_SERVER['HTTP_HOST'] ?? '') !== 0) {
        tchatRepondre(403, ['erreur' => 'Origine non autorisée.']);
    }
}

try {
    $db = db();
    if (!tchatDisponible($db) && !apercuAdmin()) {
        tchatRepondre(503, ['erreur' => 'La discussion n\'est pas ouverte pour le moment.']);
    }
    $cle = 'nv-tchat|' . SITE_DB_PASS . '|' . SITE_DB_NAME;
    $filId = tchatCookieFil($cle);
    $fil = $filId ? tchatFil($db, $filId) : null;
    $methode = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($methode === 'GET') {
        if (!$fil) {
            tchatRepondre(200, ['fil' => false, 'jeton' => formJeton()]);
        }
        tchatVu($db, $fil['id']);
        tchatRepondre(200, tchatPourVisiteur($db, $fil));
    }
    if ($methode !== 'POST') {
        tchatRepondre(405, ['erreur' => 'Méthode non autorisée.']);
    }

    $entree = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($entree)) {
        tchatRepondre(400, ['erreur' => 'Requête invalide.']);
    }
    $texte = trim(mb_substr(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', '', (string) ($entree['texte'] ?? '')), 0, TCHAT_MESSAGE_MAX));
    $ip = ipHash();

    // Limite : 40 messages par heure et par visiteur
    $n = $db->prepare("SELECT COUNT(*) FROM tchat_messages m JOIN tchat_fils f ON f.id = m.fil_id
                       WHERE f.ip_hash = ? AND m.de = 'visiteur' AND m.created_at > (NOW() - INTERVAL 1 HOUR)");
    $n->execute([$ip]);
    if ((int) $n->fetchColumn() >= 40) {
        tchatRepondre(429, ['erreur' => 'Beaucoup de messages d\'un coup : nous vous répondons dès que possible.']);
    }

    if (($entree['action'] ?? '') === 'ouvrir') {
        $merci = ['fil' => true, 'messages' => [], 'direct' => false];
        // Robot : on fait comme si tout allait bien, rien n'est enregistré
        if (!empty($entree['site']) || !formJetonValide((string) ($entree['jeton'] ?? ''))) {
            tchatRepondre(200, $merci);
        }
        $propre = fn($v, int $max) => trim(mb_substr(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', is_scalar($v) ? (string) $v : ''), 0, $max));
        $prenom = $propre($entree['prenom'] ?? '', 60);
        $joindre = $propre($entree['joindre'] ?? '', 120);
        $email = filter_var($joindre, FILTER_VALIDATE_EMAIL) ? $joindre : '';
        $chiffres = preg_replace('/[^0-9+]/', '', $joindre);
        $telephone = $email === '' && preg_match('/^\+?[0-9]{9,15}$/', $chiffres) ? $joindre : '';
        if ($prenom === '') {
            tchatRepondre(400, ['erreur' => 'Indiquez votre prénom.', 'champ' => 'prenom']);
        }
        if ($email === '' && $telephone === '') {
            tchatRepondre(400, ['erreur' => 'Indiquez un e-mail ou un numéro de téléphone valide.', 'champ' => 'joindre']);
        }
        if ($texte === '') {
            tchatRepondre(400, ['erreur' => 'Écrivez votre question.', 'champ' => 'texte']);
        }
        if (empty($entree['ok'])) {
            tchatRepondre(400, ['erreur' => 'Merci de cocher la case d\'accord.', 'champ' => 'ok']);
        }
        // 3 nouvelles discussions par heure et par visiteur
        $n = $db->prepare("SELECT COUNT(*) FROM tchat_fils WHERE ip_hash = ? AND created_at > (NOW() - INTERVAL 1 HOUR)");
        $n->execute([$ip]);
        if ((int) $n->fetchColumn() >= 3) {
            tchatRepondre(429, ['erreur' => 'Votre message est déjà parti : nous vous répondons dès que possible.']);
        }
        $page = preg_match('#^/[a-z0-9/-]{0,190}$#', (string) ($entree['page'] ?? '')) ? (string) $entree['page'] : '';
        $filId = tchatCreer($db, $prenom, $email, $telephone, $page, $ip);
        tchatAjouter($db, $filId, 'visiteur', $texte);
        setcookie(TCHAT_COOKIE, tchatCookieValeur($filId, $cle), [
            'expires' => time() + 86400 * 30, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS']),
        ]);
        if (random_int(1, 20) === 1) {
            tchatPurger($db);
        }
        $tgId = telegramEnvoyer($db, "💬 $prenom pose une question" . ($page !== '' ? " (page $page)" : '') . " :\n\n$texte"
            . "\n\n↩️ Appuyez longuement sur ce message, « Répondre » : $prenom verra votre réponse dans la bulle du site."
            . "\nCoordonnées : appli > Administration > Site public > Tchat");
        tchatLierTg($db, $tgId, $filId);
        tchatAvecIa($db, $filId, $tgId);
        tchatRepondre(200, tchatPourVisiteur($db, tchatFil($db, $filId)));
    }

    // Message suivant dans un fil existant
    if (!$fil) {
        tchatRepondre(200, ['fil' => false, 'jeton' => formJeton()]);
    }
    if ($texte === '') {
        tchatRepondre(400, ['erreur' => 'Message vide.']);
    }
    tchatAjouter($db, $fil['id'], 'visiteur', $texte);
    tchatVu($db, $fil['id']);
    $tgId = telegramEnvoyer($db, "💬 {$fil['prenom']} : $texte");
    tchatLierTg($db, $tgId, $fil['id']);
    tchatAvecIa($db, $fil['id'], $tgId);
    tchatRepondre(200, tchatPourVisiteur($db, tchatFil($db, $fil['id'])));
} catch (Throwable $e) {
    error_log('Tchat : ' . $e->getMessage());
    tchatRepondre(500, ['erreur' => 'Le message n\'est pas parti. Réessayez dans un instant.']);
}
