<?php
/**
 * Réponses de l'équipe depuis Telegram (repris de pertec.fr).
 *
 * Telegram appelle cette adresse à chaque message écrit au bot (branché depuis
 * l'appli : Administration > Site public > Tchat). Seuls les appels portant le
 * secret partagé et venant de la discussion de l'équipe sont pris en compte.
 * « Répondre » sur une alerte : la réponse va au visiteur concerné ; sans
 * « Répondre », à la discussion la plus récente (l'équipe en est prévenue).
 */
require_once __DIR__ . '/../includes/tchat.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Robots-Tag: noindex');

function webhookFin(): void
{
    echo '{"ok":true}';
    exit;
}

$db = db();
$r = tchatReglages($db);
if ($r['secret'] === '' || !hash_equals($r['secret'], (string) ($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? ''))) {
    http_response_code(403);
    exit;
}

$maj = json_decode((string) file_get_contents('php://input'), true);
$msg = is_array($maj) ? ($maj['message'] ?? null) : null;
if (!is_array($msg) || (string) ($msg['chat']['id'] ?? '') !== $r['chat']) {
    webhookFin(); // quelqu'un d'autre que l'équipe : ignoré
}

$monId = (int) ($msg['message_id'] ?? 0);
$texte = trim((string) ($msg['text'] ?? ''));
$repondA = (int) ($msg['reply_to_message']['message_id'] ?? 0);

if ($texte === '') {
    telegramEnvoyer($db, 'Seuls les messages texte s\'affichent sur le site.', $monId);
    webhookFin();
}
if ($texte[0] === '/') {
    telegramEnvoyer($db, "Pour répondre à un visiteur : appuyez longuement sur son message, puis « Répondre ». Votre réponse s'affiche dans la bulle du site.", $monId);
    webhookFin();
}

// À quel visiteur ?
$filId = $repondA ? tchatParTg($db, $repondA) : null;
$devine = false;
if (!$filId) {
    $dernier = tchatDernierActif($db);
    $filId = $dernier['id'] ?? null;
    $devine = true;
}
$fil = $filId ? tchatFil($db, $filId) : null;
if (!$fil) {
    telegramEnvoyer($db, 'Je ne sais pas à quel visiteur l\'envoyer. Appuyez longuement sur son message, puis « Répondre ».', $monId);
    webhookFin();
}
tchatAjouter($db, $fil['id'], 'equipe', mb_substr($texte, 0, 2000));
tchatLierTg($db, $monId, $fil['id']);
$prenom = $fil['prenom'];

if (tchatEnLigne($fil)) {
    // Le visiteur a le site ouvert : il voit la réponse dans la bulle
    telegramReagir($db, $monId, '👍');
    if ($devine) {
        $info = telegramEnvoyer($db, "→ envoyé à $prenom (discussion la plus récente). Pour quelqu'un d'autre, utilisez « Répondre » sur son message.", $monId);
        tchatLierTg($db, $info, $fil['id']);
    }
    webhookFin();
}

// Le visiteur a quitté le site : il verra la réponse en revenant ; s'il a laissé un e-mail, elle lui part aussi par e-mail
if (!empty($fil['email'])) {
    $appli = ($fil['origine'] ?? 'site') === 'appli';
    $lien = $appli ? tchatLienAppli() : siteUrl($fil['page'] ?: '/');
    $ok = @mail(
        $fil['email'],
        '=?UTF-8?B?' . base64_encode('NaturoVisio vous a répondu') . '?=',
        "Bonjour $prenom,\n\n$texte\n\nL'équipe NaturoVisio\n\n" . ($appli
            ? "Vous retrouvez la discussion dans la bulle « Aide » de l'appli ($lien), ou répondez à cet e-mail.\n"
            : "Vous pouvez continuer la discussion depuis la bulle en bas de l'écran, sur $lien (avec le même navigateur), ou répondre à cet e-mail.\n"),
        "From: " . SITE_MAIL_FROM . "\r\n" . (defined('SITE_CONTACT') ? "Reply-To: " . SITE_CONTACT . "\r\n" : '') . "Content-Type: text/plain; charset=UTF-8"
    );
    $info = telegramEnvoyer($db, $ok
        ? "📧 $prenom n'est plus " . ($appli ? "dans l'appli" : 'sur le site') . " : votre réponse lui est aussi partie par e-mail."
        : "⚠️ $prenom n'est plus " . ($appli ? "dans l'appli" : 'sur le site') . " et l'e-mail n'est pas parti. Ses coordonnées : appli > Site public > Tchat.", $monId);
} else {
    $info = telegramEnvoyer($db, "📵 $prenom n'est plus sur le site. Il verra votre réponse s'il revient ; son numéro est dans l'appli (Site public > Tchat).", $monId);
}
tchatLierTg($db, $info, $fil['id']);
webhookFin();
