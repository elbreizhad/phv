<?php
/**
 * Tchat du site public, relayé sur Telegram (repris du site pertec.fr).
 *
 * Un visiteur ouvre la bulle, laisse son prénom, un moyen de le joindre et sa
 * question : un fil est créé et l'équipe reçoit une alerte Telegram. En
 * appuyant sur « Répondre » dans Telegram, la réponse s'affiche dans la bulle ;
 * si le visiteur a quitté le site, elle lui part par e-mail.
 *
 * Ce fichier ne dépend que d'une connexion PDO : il sert au site (bulle,
 * webhook) et à l'appli (Administration > Site public > Tchat).
 *
 * Confidentialité : Telegram ne reçoit que le prénom et le texte des
 * messages, jamais l'e-mail ni le téléphone (consultables dans l'appli).
 */

const TCHAT_EN_LIGNE = 45;        // s : le visiteur a la page ouverte s'il a interrogé son fil depuis
const TCHAT_DIRECT = 7200;        // s : après une réponse, la bulle affiche « en direct » pendant 2 h
const TCHAT_MESSAGE_MAX = 800;    // caractères par message du visiteur
const TCHAT_CONSERVATION = 6;     // mois de conservation des discussions
const TCHAT_COOKIE = 'NV_TCHAT';

/* ---------- Réglages (table site_reglages, remplis depuis l'appli) ---------- */

function tchatReglages(PDO $db): array
{
    static $cache = null;
    if ($cache === null) {
        try {
            $cache = $db->query("SELECT cle, valeur FROM site_reglages WHERE cle LIKE 'tchat_%' OR cle LIKE 'telegram_%'")->fetchAll(PDO::FETCH_KEY_PAIR);
        } catch (PDOException $e) {
            $cache = [];
        }
    }
    return [
        'actif'  => ($cache['tchat_actif'] ?? '') === '1',
        'token'  => trim((string) ($cache['telegram_token'] ?? '')),
        'chat'   => trim((string) ($cache['telegram_chat_id'] ?? '')),
        'secret' => (string) ($cache['telegram_secret'] ?? ''),
        'ia_site'  => ($cache['tchat_ia_site'] ?? '') === '1',   // l'assistant IA répond dans la bulle du site
        'ia_appli' => ($cache['tchat_ia_appli'] ?? '') === '1',  // … et dans la bulle d'aide de l'appli
        'appli'    => ($cache['tchat_appli'] ?? '') === '1',     // bulle d'aide affichée dans l'appli
    ];
}

function tchatReglageEcrire(PDO $db, string $cle, string $valeur): void
{
    $db->prepare("INSERT INTO site_reglages (cle, valeur) VALUES (?, ?) ON DUPLICATE KEY UPDATE valeur = VALUES(valeur)")
        ->execute([$cle, $valeur]);
}

/** La bulle s'affiche quand le tchat est activé et Telegram branché. */
function tchatDisponible(PDO $db): bool
{
    $r = tchatReglages($db);
    return $r['actif'] && $r['token'] !== '' && $r['chat'] !== '';
}

/* ---------- Telegram ---------- */

/** Appel à l'API Telegram : réponse décodée, ou null en cas d'échec. */
function telegramApi(string $token, string $methode, array $params = []): ?array
{
    if (!preg_match('/^\d+:[\w-]{20,}$/', $token) || !function_exists('curl_init')) {
        return null;
    }
    $ch = curl_init((getenv('TELEGRAM_API_BASE') ?: 'https://api.telegram.org') . '/bot' . $token . '/' . $methode);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($params),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_TIMEOUT => 6,
    ]);
    $brut = curl_exec($ch);
    curl_close($ch);
    $j = is_string($brut) ? json_decode($brut, true) : null;
    return is_array($j) ? $j : null;
}

/** Envoie un message à l'équipe. Retourne l'identifiant du message Telegram, ou 0. */
function telegramEnvoyer(PDO $db, string $texte, int $enReponseA = 0, ?array $r = null): int
{
    $r = $r ?? tchatReglages($db);
    if ($r['token'] === '' || $r['chat'] === '') {
        return 0;
    }
    $params = ['chat_id' => $r['chat'], 'text' => mb_substr($texte, 0, 4000), 'disable_web_page_preview' => 'true'];
    if ($enReponseA > 0) {
        $params['reply_parameters'] = json_encode(['message_id' => $enReponseA, 'allow_sending_without_reply' => true]);
    }
    $rep = telegramApi($r['token'], 'sendMessage', $params);
    if (!($rep['ok'] ?? false)) {
        error_log('Telegram : envoi impossible (' . ($rep['description'] ?? 'pas de réponse') . ')');
        return 0;
    }
    return (int) ($rep['result']['message_id'] ?? 0);
}

function telegramReagir(PDO $db, int $messageId, string $emoji): void
{
    $r = tchatReglages($db);
    if ($r['token'] !== '' && $r['chat'] !== '' && $messageId > 0) {
        telegramApi($r['token'], 'setMessageReaction', [
            'chat_id' => $r['chat'],
            'message_id' => $messageId,
            'reaction' => json_encode([['type' => 'emoji', 'emoji' => $emoji]]),
        ]);
    }
}

/** Branche les réponses : Telegram transmet les messages de l'équipe au webhook du site. */
function telegramBrancher(string $token, string $urlWebhook, string $secret): bool
{
    $rep = telegramApi($token, 'setWebhook', [
        'url' => $urlWebhook,
        'secret_token' => $secret,
        'allowed_updates' => json_encode(['message']),
        'drop_pending_updates' => 'true',
    ]);
    return (bool) ($rep['ok'] ?? false);
}

/**
 * Dernière discussion ouverte avec le bot (après /start).
 * Retourne ['id' => ..., 'nom' => ...] ou ['erreur' => explication pour l'administrateur].
 */
function telegramTrouverChat(string $token, string $urlWebhook = ''): array
{
    if (!preg_match('/^\d+:[\w-]{20,}$/', $token)) {
        return ['erreur' => 'La clé n\'a pas le bon format (attendu : 123456789:AAx…, sans espace ni guillemet). Recopiez-la depuis @BotFather.'];
    }
    if (!function_exists('curl_init')) {
        return ['erreur' => 'L\'extension PHP cURL n\'est pas active sur l\'hébergement : le site ne peut pas parler à Telegram.'];
    }
    $moi = telegramApi($token, 'getMe');
    if ($moi === null) {
        return ['erreur' => 'Le serveur du site n\'arrive pas à joindre api.telegram.org (connexion sortante bloquée par l\'hébergeur ?).'];
    }
    if (!($moi['ok'] ?? false)) {
        return ['erreur' => 'Telegram refuse cette clé (' . ($moi['description'] ?? 'clé invalide') . '). Recopiez-la depuis @BotFather.'];
    }
    $bot = (string) ($moi['result']['username'] ?? '');
    $info = telegramEtat($token) ?? [];
    $actuel = (string) ($info['url'] ?? '');
    if ($actuel !== '' && $actuel !== $urlWebhook) {
        // Ce bot sert déjà un autre site : le débrancher casserait l'autre tchat.
        return ['erreur' => 'Le bot @' . $bot . ' est déjà branché sur ' . (parse_url($actuel, PHP_URL_HOST) ?: $actuel)
            . '. Un bot ne peut servir qu\'un seul site : créez un bot dédié à NaturoVisio avec @BotFather (/newbot), puis mettez sa clé ici.'];
    }
    if ($actuel !== '') {
        telegramApi($token, 'deleteWebhook');
    }
    $rep = telegramApi($token, 'getUpdates', ['limit' => 50, 'allowed_updates' => json_encode([])]);
    if (!($rep['ok'] ?? false)) {
        return ['erreur' => 'Telegram n\'a pas donné les messages du bot @' . $bot . ' (' . ($rep['description'] ?? 'erreur inconnue') . '). Réessayez dans une minute.'];
    }
    foreach (array_reverse($rep['result'] ?? []) as $u) {
        $m = $u['message'] ?? $u['edited_message'] ?? $u['channel_post'] ?? $u['my_chat_member'] ?? null;
        $chat = $m['chat'] ?? null;
        if ($chat && isset($chat['id'])) {
            return ['id' => (string) $chat['id'], 'nom' => trim(($chat['first_name'] ?? '') . ' ' . ($chat['last_name'] ?? '')) ?: ($chat['title'] ?? '')];
        }
    }
    return ['erreur' => 'Le bot @' . $bot . ' n\'a reçu aucun message' . ($actuel !== '' ? ' depuis son débranchement' : '')
        . '. Dans Telegram, ouvrez bien t.me/' . $bot . ', envoyez-lui /start (ou « bonjour »), puis recliquez sur « Trouver » dans la minute.'];
}

function telegramEtat(string $token): ?array
{
    $rep = telegramApi($token, 'getWebhookInfo');
    return ($rep['ok'] ?? false) ? ($rep['result'] ?? []) : null;
}

/* ---------- Fils de discussion ---------- */

function tchatIdValide(string $id): bool
{
    return (bool) preg_match('/^[a-f0-9]{16}$/', $id);
}

function tchatCreer(PDO $db, string $prenom, string $email, string $telephone, string $page, string $ipHash): string
{
    $id = bin2hex(random_bytes(8));
    $db->prepare("INSERT INTO tchat_fils (id, prenom, email, telephone, page, ip_hash, vu_at) VALUES (?, ?, ?, ?, ?, ?, NOW())")
        ->execute([$id, $prenom, $email ?: null, $telephone ?: null, $page ?: null, $ipHash]);
    return $id;
}

function tchatFil(PDO $db, string $id): ?array
{
    if (!tchatIdValide($id)) {
        return null;
    }
    $s = $db->prepare("SELECT * FROM tchat_fils WHERE id = ?");
    $s->execute([$id]);
    return $s->fetch() ?: null;
}

/** Ajoute un message ('visiteur', 'equipe' ou 'ia'). */
function tchatAjouter(PDO $db, string $filId, string $de, string $texte): void
{
    $db->prepare("INSERT INTO tchat_messages (fil_id, de, texte) VALUES (?, ?, ?)")->execute([$filId, $de, $texte]);
    $maj = ['equipe' => ", equipe_at = NOW(), lu = 1", 'visiteur' => ", lu = 0"][$de] ?? '';
    $db->prepare("UPDATE tchat_fils SET maj_at = NOW()$maj WHERE id = ?")->execute([$filId]);
}

/** Fil d'aide d'un praticien dans l'appli (le plus récent). */
function tchatFilAppli(PDO $db, int $userId): ?array
{
    $s = $db->prepare("SELECT * FROM tchat_fils WHERE origine = 'appli' AND user_id = ? ORDER BY maj_at DESC LIMIT 1");
    $s->execute([$userId]);
    return $s->fetch() ?: null;
}

function tchatCreerAppli(PDO $db, int $userId, string $nom, string $email): string
{
    $id = bin2hex(random_bytes(8));
    $db->prepare("INSERT INTO tchat_fils (id, prenom, email, page, origine, user_id, vu_at) VALUES (?, ?, ?, NULL, 'appli', ?, NOW())")
        ->execute([$id, mb_substr($nom, 0, 60) ?: 'Praticien', $email ?: null, $userId]);
    return $id;
}

/** Adresse de l'appli (app.<domaine du site>), pour les e-mails des fils d'aide. */
function tchatLienAppli(): string
{
    $hote = (string) parse_url(siteUrl('/'), PHP_URL_HOST);
    return 'https://app.' . preg_replace('/^www\./', '', $hote);
}

function tchatMessages(PDO $db, string $filId): array
{
    $s = $db->prepare("SELECT de, texte, created_at FROM tchat_messages WHERE fil_id = ? ORDER BY id");
    $s->execute([$filId]);
    return $s->fetchAll();
}

function tchatVu(PDO $db, string $filId): void
{
    $db->prepare("UPDATE tchat_fils SET vu_at = NOW() WHERE id = ?")->execute([$filId]);
}

function tchatEnLigne(array $fil): bool
{
    return !empty($fil['vu_at']) && time() - strtotime($fil['vu_at']) <= TCHAT_EN_LIGNE;
}

/** Ce que la bulle reçoit : jamais les coordonnées du visiteur. */
function tchatPourVisiteur(PDO $db, array $fil): array
{
    return [
        'fil' => true,
        'messages' => array_map(fn($m) => ['de' => $m['de'], 'texte' => $m['texte'], 'h' => date('H:i', strtotime($m['created_at']))], tchatMessages($db, $fil['id'])),
        'direct' => !empty($fil['equipe_at']) && time() - strtotime($fil['equipe_at']) < TCHAT_DIRECT,
        'ia' => function_exists('tchatIaDisponible') && tchatIaDisponible($db, ($fil['origine'] ?? 'site') === 'appli' ? 'appli' : 'site'),
    ];
}

function tchatLierTg(PDO $db, int $messageId, string $filId): void
{
    if ($messageId > 0) {
        $db->prepare("INSERT IGNORE INTO tchat_tg (message_id, fil_id) VALUES (?, ?)")->execute([$messageId, $filId]);
    }
}

function tchatParTg(PDO $db, int $messageId): ?string
{
    $s = $db->prepare("SELECT fil_id FROM tchat_tg WHERE message_id = ?");
    $s->execute([$messageId]);
    return $s->fetchColumn() ?: null;
}

/** Fil le plus récemment actif (moins de 12 h), pour un message envoyé sans « Répondre ». */
function tchatDernierActif(PDO $db): ?array
{
    return $db->query("SELECT * FROM tchat_fils WHERE maj_at > (NOW() - INTERVAL 12 HOUR) ORDER BY maj_at DESC LIMIT 1")->fetch() ?: null;
}

/** Efface les discussions de plus de TCHAT_CONSERVATION mois (appelé de temps en temps). */
function tchatPurger(PDO $db): void
{
    $db->exec("DELETE FROM tchat_fils WHERE maj_at < (NOW() - INTERVAL " . TCHAT_CONSERVATION . " MONTH)");
    $db->exec("DELETE FROM tchat_tg WHERE created_at < (NOW() - INTERVAL " . TCHAT_CONSERVATION . " MONTH)");
}

/** Cookie signé qui relie le navigateur à son fil (le navigateur ne choisit jamais le fil). */
function tchatCookieValeur(string $filId, string $cle): string
{
    return $filId . '.' . substr(hash_hmac('sha256', 'tchat|' . $filId, $cle), 0, 32);
}

function tchatCookieFil(string $cle): ?string
{
    $v = (string) ($_COOKIE[TCHAT_COOKIE] ?? '');
    if (!preg_match('/^([a-f0-9]{16})\.([a-f0-9]{32})$/', $v, $m)) {
        return null;
    }
    return hash_equals(substr(hash_hmac('sha256', 'tchat|' . $m[1], $cle), 0, 32), $m[2]) ? $m[1] : null;
}
