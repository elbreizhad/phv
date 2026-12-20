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

function login(string $username, string $password): bool {
    $db = getDB();
    // Résilient si la migration (role/actif) n'a pas encore été jouée.
    try {
        $stmt = $db->prepare('SELECT id, username, password_hash, nom, prenom, role, actif FROM users WHERE username = ?');
        $stmt->execute([$username]);
    } catch (PDOException $e) {
        $stmt = $db->prepare('SELECT id, username, password_hash, nom, prenom FROM users WHERE username = ?');
        $stmt->execute([$username]);
    }
    $user = $stmt->fetch();
    // Connexion possible aussi avec l'adresse e-mail (si un seul compte l'utilise)
    if (!$user && str_contains($username, '@')) {
        try {
            $stmt = $db->prepare('SELECT id, username, password_hash, nom, prenom, role, actif FROM users WHERE email = ? LIMIT 2');
            $stmt->execute([$username]);
            $trouves = $stmt->fetchAll();
            $user = count($trouves) === 1 ? $trouves[0] : false;
        } catch (PDOException $e) {
            $user = false;
        }
    }

    if (!$user || !password_verify($password, $user['password_hash'])) {
        return false;
    }
    if (isset($user['actif']) && !$user['actif']) {
        return false;
    }

    // Empêche la réutilisation d'un identifiant de session pré-connexion.
    session_regenerate_id(true);

    $_SESSION['user_id'] = $user['id'];
    $_SESSION['user_nom'] = $user['nom'];
    $_SESSION['user_prenom'] = $user['prenom'];
    $_SESSION['user_username'] = $user['username'];
    $_SESSION['user_role'] = $user['role'] ?? 'praticien';
    return true;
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

function requireAuth(): void {
    if (!isLoggedIn()) {
        header('Location: ' . APP_URL . '/index.php?page=login');
        exit;
    }
    // Un compte désactivé par un administrateur perd l'accès immédiatement,
    // pas seulement à la prochaine tentative de connexion.
    try {
        $stmt = getDB()->prepare('SELECT actif FROM users WHERE id = ?');
        $stmt->execute([currentUserId()]);
        $actif = $stmt->fetchColumn();
        if ($actif === false || (int) $actif === 0) {
            logout();
            session_start();
            flashSet('error', "Votre compte a été désactivé. Contactez l'administrateur.");
            header('Location: ' . APP_URL . '/index.php?page=login');
            exit;
        }
    } catch (PDOException $e) {
        // Colonne pas encore migrée : on laisse passer.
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

/**
 * Créer le hash du mot de passe par défaut (à exécuter une fois)
 */
function createDefaultUser(): void {
    $db = getDB();
    $hash = password_hash('naturo2026', PASSWORD_DEFAULT);
    $stmt = $db->prepare('UPDATE users SET password_hash = ? WHERE username = ?');
    $stmt->execute([$hash, 'praticien']);
}
