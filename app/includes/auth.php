<?php
/**
 * Système d'authentification simple
 */

function initSession(): void {
    if (session_status() === PHP_SESSION_NONE) {
        // Cookie de session : invisible du JavaScript, jamais envoyé par un
        // autre site lors d'un envoi de formulaire (protection CSRF), et
        // seulement en HTTPS quand l'appli est en HTTPS.
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        session_set_cookie_params(['path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => $https]);
        ini_set('session.use_strict_mode', '1');
        session_start();
    }
}

/** Compte actif correspondant à l'identifiant (ou l'e-mail) et au mot de passe, sinon null. */
function loginVerifier(string $username, string $password): ?array {
    $db = getDB();
    $stmt = $db->prepare('SELECT * FROM users WHERE username = ?');
    $stmt->execute([$username]);
    $user = $stmt->fetch();
    // Connexion possible aussi avec l'adresse e-mail (si un seul compte l'utilise)
    if (!$user && str_contains($username, '@')) {
        $stmt = $db->prepare('SELECT * FROM users WHERE email = ? LIMIT 2');
        $stmt->execute([$username]);
        $trouves = $stmt->fetchAll();
        $user = count($trouves) === 1 ? $trouves[0] : false;
    }
    if (!$user) {
        // même durée que pour un compte existant : le délai ne dit pas si le compte existe
        password_hash($password, PASSWORD_DEFAULT);
        return null;
    }
    if (!password_verify($password, $user['password_hash'])) {
        return null;
    }
    if (isset($user['actif']) && !$user['actif']) {
        return null;
    }
    return $user;
}

function loginOuvrir(array $user, bool $mdpAChanger = false): void {
    // Empêche la réutilisation d'un identifiant de session pré-connexion.
    session_regenerate_id(true);
    unset($_SESSION['totp_attente'], $_SESSION['totp_prepa'], $_SESSION['totp_secours'], $_SESSION['mdp_a_changer']);

    $_SESSION['user_id'] = $user['id'];
    $_SESSION['empreinte'] = sessionEmpreinte((string)$user['password_hash']);
    $_SESSION['user_nom'] = $user['nom'];
    $_SESSION['user_prenom'] = $user['prenom'];
    $_SESSION['user_username'] = $user['username'];
    $_SESSION['user_role'] = $user['role'] ?? 'praticien';
    if ($mdpAChanger) {
        $_SESSION['mdp_a_changer'] = true;
    }
}

function logout(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

function isLoggedIn(): bool {
    return isset($_SESSION['user_id']);
}

/** Repère du mot de passe gardé en session : s'il change, les autres appareils sont déconnectés. */
function sessionEmpreinte(string $hash): string {
    return hash('sha256', 'session|' . $hash);
}

/**
 * Relit le compte à chaque page : null si la session est encore valable, sinon la
 * raison (compte désactivé, mot de passe changé ailleurs). Le rôle est tenu à jour.
 */
function sessionRefusee(): ?string {
    $stmt = getDB()->prepare('SELECT * FROM users WHERE id = ?');
    $stmt->execute([currentUserId()]);
    $u = $stmt->fetch();
    if (!$u || (isset($u['actif']) && (int) $u['actif'] === 0)) {
        return "Votre compte a été désactivé. Contactez l'administrateur.";
    }
    $empreinte = sessionEmpreinte((string) $u['password_hash']);
    if (!isset($_SESSION['empreinte'])) {
        $_SESSION['empreinte'] = $empreinte; // session ouverte avant cette version
    } elseif (!hash_equals($empreinte, (string) $_SESSION['empreinte'])) {
        return 'Le mot de passe de ce compte a été changé : reconnectez-vous.';
    }
    $_SESSION['user_role'] = $u['role'] ?? 'praticien';
    return null;
}

function requireAuth(): void {
    if (!isLoggedIn()) {
        header('Location: ' . APP_URL . '/index.php?page=login');
        exit;
    }
    // Compte désactivé ou mot de passe changé ailleurs : accès perdu immédiatement,
    // pas seulement à la prochaine tentative de connexion.
    $refus = sessionRefusee();
    if ($refus !== null) {
        logout();
        session_start();
        flashSet('error', $refus);
        header('Location: ' . APP_URL . '/index.php?page=login');
        exit;
    }
}

function currentUserId(): int {
    return (int) ($_SESSION['user_id'] ?? 0);
}

function currentUserName(): string {
    return ($_SESSION['user_prenom'] ?? '') . ' ' . ($_SESSION['user_nom'] ?? '');
}

function isAdmin(): bool {
    return ($_SESSION['user_role'] ?? 'praticien') === 'admin';
}

function requireAdmin(): void {
    requireAuth();
    if (!isAdmin()) {
        flashSet('error', 'Accès réservé aux administrateurs.');
        header('Location: ' . APP_URL . '/index.php?page=dashboard');
        exit;
    }
}
