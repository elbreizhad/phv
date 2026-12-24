<?php
/**
 * Action admin : créer ou modifier un compte praticien
 */
$db = getDB();

$userId = (int) getPost('user_id');
// Saisie refusée : le formulaire garde ce qui était écrit (sauf le mot de passe)
$refuser = static function (string $message) use ($userId): void {
    saisieGarder('admin-user');
    flashSet('error', $message);
    redirect('admin-user-edit', $userId ? ['id' => $userId] : []);
};
$prenom = trim(getPost('prenom'));
$nom = trim(getPost('nom'));
$username = trim(getPost('username'));
$email = trim(getPost('email'));
$telephone = trim(getPost('telephone'));
$role = getPost('role') === 'admin' ? 'admin' : 'praticien';
$password = getPost('password');

if ($prenom === '' || $nom === '' || $username === '') {
    $refuser('Prénom, nom et identifiant sont obligatoires.');
}

// Un administrateur ne peut pas changer son propre rôle (évite de se
// retrouver sans accès à l'admin par erreur).
if ($userId === currentUserId()) {
    $currentRoleStmt = $db->prepare("SELECT role FROM users WHERE id = ?");
    $currentRoleStmt->execute([$userId]);
    $role = $currentRoleStmt->fetchColumn() ?: $role;
}

if ($password !== '') {
    require_once __DIR__ . '/../../data/comptes.php';
    $erreurMdp = compteErreurMdp((string)$password);
    if ($erreurMdp !== null) {
        $refuser($erreurMdp);
    }
}

// Identifiant unique
$dupCheck = $db->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
$dupCheck->execute([$username, $userId ?: 0]);
if ($dupCheck->fetch()) {
    $refuser('Cet identifiant est déjà utilisé par un autre compte.');
}

// L'e-mail sert à se connecter : un seul compte par adresse
if ($email !== '') {
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $refuser('L\'adresse e-mail n\'est pas valide.');
    }
    $dupCheck = $db->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
    $dupCheck->execute([$email, $userId ?: 0]);
    if ($dupCheck->fetch()) {
        $refuser('Cette adresse e-mail est déjà utilisée par un autre compte.');
    }
}

if ($userId) {
    $check = $db->prepare("SELECT id FROM users WHERE id = ?");
    $check->execute([$userId]);
    if (!$check->fetch()) {
        flashSet('error', 'Praticien introuvable.');
        redirect('admin-users');
    }

    if ($password !== '') {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        if ($userId === currentUserId()) {
            $_SESSION['empreinte'] = sessionEmpreinte($hash); // on ne se déconnecte pas soi-même
        }
        $stmt = $db->prepare("UPDATE users SET prenom = ?, nom = ?, username = ?, email = ?, telephone = ?, role = ?, password_hash = ? WHERE id = ?");
        $stmt->execute([$prenom, $nom, $username, $email ?: null, $telephone ?: null, $role, $hash, $userId]);
    } else {
        $stmt = $db->prepare("UPDATE users SET prenom = ?, nom = ?, username = ?, email = ?, telephone = ?, role = ? WHERE id = ?");
        $stmt->execute([$prenom, $nom, $username, $email ?: null, $telephone ?: null, $role, $userId]);
    }
    if (getPost('totp_retirer') === '1') {
        require_once __DIR__ . '/../../data/double-auth.php';
        totpDesactiver($db, $userId);
    }
    flashSet('success', 'Praticien modifié.');
} else {
    if ($password === '') {
        $refuser('Un mot de passe est requis pour créer un compte.');
    }
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $db->prepare("INSERT INTO users (prenom, nom, username, email, telephone, role, password_hash, actif) VALUES (?, ?, ?, ?, ?, ?, ?, 1)");
    $stmt->execute([$prenom, $nom, $username, $email ?: null, $telephone ?: null, $role, $hash]);
    $newId = (int) $db->lastInsertId();
    flashSet('success', "Praticien créé. Identifiants à lui transmettre :\nIdentifiant : $username\nMot de passe : $password\n\nIl n'a pas encore d'abonnement : utilisez « Offrir l'essai » ci-dessous ou donnez-lui un code d'essai.");
}

// Formule (Essentiel / Pro / Premium = accès IA), si les colonnes existent (créées au déploiement)
try {
    $cible = $userId ?: ($newId ?? 0);
    if ($cible) {
        require_once __DIR__ . '/../../data/formules.php';
        formuleEnregistrer($db, $cible, (string)getPost('formule', 'pro'));
    }
} catch (PDOException $e) {
}

redirect('admin-users');
