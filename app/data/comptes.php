<?php
/**
 * Comptes praticiens : mot de passe oublié et limitation des tentatives de
 * connexion.
 *
 * - Mot de passe oublié : un lien valable 1 heure, utilisable une seule fois.
 *   Seule l'empreinte (sha256) du jeton est gardée en base. La réponse est la
 *   même que l'adresse existe ou non (on ne révèle pas qui a un compte).
 * - Connexion : après 8 échecs en 15 minutes pour un identifiant, ou 30
 *   depuis une même adresse IP, la connexion est suspendue 15 minutes.
 * Tout est résilient tant que le déploiement n'a pas créé les colonnes.
 */

const COMPTE_RESET_DUREE = 3600;
const LOGIN_FENETRE_MIN = 15;
const LOGIN_MAX_IDENTIFIANT = 8;
const LOGIN_MAX_IP = 30;
const RESET_MAX_IP = 5;
const MDP_ORIGINE = 'naturo2026'; // écrit dans les scripts SQL du dépôt public : refusé

/** Ce qui ne va pas dans un nouveau mot de passe (null = accepté). */
function compteErreurMdp(string $mdp, ?string $confirmation = null): ?string
{
    if (mb_strlen($mdp) < 10 || mb_strlen($mdp) > 200) {
        return 'Le mot de passe doit faire au moins 10 caractères.';
    }
    if (strtolower($mdp) === MDP_ORIGINE) {
        return 'Ce mot de passe est public : choisissez-en un autre.';
    }
    if ($confirmation !== null && $mdp !== $confirmation) {
        return 'Les deux mots de passe ne sont pas identiques.';
    }
    return null;
}

function syncComptesSchema(PDO $db): array
{
    $msgs = [];
    $cols = $db->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('reset_hash', $cols, true)) {
        $db->exec("ALTER TABLE users ADD COLUMN reset_hash CHAR(64) NULL, ADD COLUMN reset_expire DATETIME NULL");
        $msgs[] = 'Colonnes users.reset_hash / reset_expire ajoutées (mot de passe oublié).';
    }
    if (!in_array('totp_cle', $cols, true)) {
        $db->exec("ALTER TABLE users ADD COLUMN totp_cle VARCHAR(64) NULL, ADD COLUMN totp_secours TEXT NULL, ADD COLUMN totp_dernier BIGINT NOT NULL DEFAULT 0");
        $msgs[] = 'Colonnes users.totp_* ajoutées (double authentification).';
    }
    $db->exec("CREATE TABLE IF NOT EXISTS login_tentatives (
        id INT AUTO_INCREMENT PRIMARY KEY,
        cle VARCHAR(120) NOT NULL,
        ip VARCHAR(45) NOT NULL,
        created_at DATETIME NOT NULL,
        INDEX idx_cle (cle, created_at),
        INDEX idx_ip (ip, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // ménage : les tentatives de plus d'un jour ne servent plus
    $db->exec("DELETE FROM login_tentatives WHERE created_at < NOW() - INTERVAL 1 DAY");
    $msgs[] = 'Comptes vérifiés (mot de passe oublié, tentatives de connexion).';
    return $msgs;
}

function compteIp(): string
{
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

function compteCle(string $prefixe, string $identifiant): string
{
    return $prefixe . ':' . hash('sha256', mb_strtolower(trim($identifiant)));
}

/** Nombre de tentatives récentes pour une clé (ou une IP si $parIp). */
function compteTentatives(PDO $db, string $valeur, bool $parIp, string $prefixe = 'login'): int
{
    try {
        $sql = $parIp
            ? "SELECT COUNT(*) FROM login_tentatives WHERE ip = ? AND cle LIKE ? AND created_at > NOW() - INTERVAL " . LOGIN_FENETRE_MIN . " MINUTE"
            : "SELECT COUNT(*) FROM login_tentatives WHERE cle = ? AND created_at > NOW() - INTERVAL " . LOGIN_FENETRE_MIN . " MINUTE";
        $st = $db->prepare($sql);
        $st->execute($parIp ? [$valeur, $prefixe . ':%'] : [$valeur]);
        return (int)$st->fetchColumn();
    } catch (PDOException $e) {
        return 0; // table pas encore créée
    }
}

function compteNoterTentative(PDO $db, string $cle): void
{
    try {
        $db->prepare("INSERT INTO login_tentatives (cle, ip, created_at) VALUES (?, ?, NOW())")->execute([$cle, compteIp()]);
    } catch (PDOException $e) {
    }
}

function loginBloque(PDO $db, string $identifiant): bool
{
    return compteTentatives($db, compteCle('login', $identifiant), false) >= LOGIN_MAX_IDENTIFIANT
        || compteTentatives($db, compteIp(), true, 'login') >= LOGIN_MAX_IP;
}

function loginEchec(PDO $db, string $identifiant): void
{
    compteNoterTentative($db, compteCle('login', $identifiant));
}

function loginReussi(PDO $db, string $identifiant): void
{
    try {
        $db->prepare("DELETE FROM login_tentatives WHERE cle = ?")->execute([compteCle('login', $identifiant)]);
    } catch (PDOException $e) {
    }
}

/** Adresse de base des liens envoyés par e-mail (jamais tirée de l'en-tête Host). */
function compteUrlBase(): string
{
    $h = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    $local = preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/', $h) === 1;
    if (defined('APP_URL_ABSOLUE') && APP_URL_ABSOLUE !== '' && !$local) {
        return rtrim(APP_URL_ABSOLUE, '/');
    }
    require_once __DIR__ . '/questionnaires.php';
    return appUrlAbsolue();
}

/**
 * Demande de réinitialisation : envoie le lien si un compte actif a cette
 * adresse e-mail ou cet identifiant. Renvoie false seulement si les demandes
 * depuis cette adresse IP sont trop nombreuses (pour le dire à l'écran).
 */
function compteDemanderReset(PDO $db, string $identifiant): bool
{
    require_once __DIR__ . '/email.php';
    $identifiant = trim($identifiant);
    if (compteTentatives($db, compteIp(), true, 'reset') >= RESET_MAX_IP) {
        return false;
    }
    compteNoterTentative($db, compteCle('reset', $identifiant));
    if ($identifiant === '' || mb_strlen($identifiant) > 190) {
        return true;
    }
    try {
        $st = $db->prepare("SELECT id, prenom, email, actif FROM users WHERE email = ? OR username = ? LIMIT 2");
        $st->execute([$identifiant, $identifiant]);
        $comptes = $st->fetchAll();
    } catch (PDOException $e) {
        return true;
    }
    if (count($comptes) !== 1) {
        return true; // aucun compte, ou identifiant ambigu
    }
    $u = $comptes[0];
    if ((isset($u['actif']) && !$u['actif']) || !emailAdresseValide((string)$u['email'])) {
        return true;
    }
    $jeton = bin2hex(random_bytes(32));
    try {
        $db->prepare("UPDATE users SET reset_hash = ?, reset_expire = ? WHERE id = ?")
            ->execute([hash('sha256', $jeton), date('Y-m-d H:i:s', time() + COMPTE_RESET_DUREE), $u['id']]);
    } catch (PDOException $e) {
        return true; // colonnes pas encore créées
    }
    $lien = compteUrlBase() . '/index.php?page=mot-de-passe&t=' . $jeton;
    emailEnvoyer((string)$u['email'], 'Choisir un nouveau mot de passe', emailGabarit('Nouveau mot de passe', [
        'Bonjour ' . $u['prenom'] . ',',
        'Vous avez demandé à changer votre mot de passe ' . APP_NAME . '. Ce lien est valable une heure et ne sert qu\'une fois.',
    ], ['texte' => 'Choisir mon mot de passe', 'url' => $lien], 'Si vous n\'êtes pas à l\'origine de cette demande, ignorez ce message : votre mot de passe ne change pas.'));
    return true;
}

/** Compte correspondant à un jeton valable (null sinon). */
function compteParJetonReset(PDO $db, string $jeton): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $jeton)) {
        return null;
    }
    try {
        $st = $db->prepare("SELECT id, prenom, username, email FROM users WHERE reset_hash = ? AND reset_expire > NOW() AND actif = 1");
        $st->execute([hash('sha256', $jeton)]);
        return $st->fetch() ?: null;
    } catch (PDOException $e) {
        return null;
    }
}

/** Applique le nouveau mot de passe (jeton consommé). Lève une exception si refusé. */
function compteAppliquerReset(PDO $db, string $jeton, string $mdp, string $confirmation): array
{
    $u = compteParJetonReset($db, $jeton);
    if (!$u) {
        throw new RuntimeException('Ce lien n\'est plus valable : demandez-en un nouveau.');
    }
    $erreur = compteErreurMdp($mdp, $confirmation);
    if ($erreur !== null) {
        throw new RuntimeException($erreur);
    }
    $st = $db->prepare("UPDATE users SET password_hash = ?, reset_hash = NULL, reset_expire = NULL WHERE id = ? AND reset_hash = ?");
    $st->execute([password_hash($mdp, PASSWORD_DEFAULT), $u['id'], hash('sha256', $jeton)]);
    if ($st->rowCount() !== 1) {
        throw new RuntimeException('Ce lien n\'est plus valable : demandez-en un nouveau.');
    }
    loginReussi($db, (string)$u['username']);
    loginReussi($db, (string)$u['email']);
    return $u;
}
