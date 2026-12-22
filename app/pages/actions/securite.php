<?php
/** Actions de la page Sécurité : mot de passe et double authentification. */
require_once __DIR__ . '/../../data/double-auth.php';
if (!isLoggedIn()) {
    redirect('login');
}
$db = getDB();
$userId = currentUserId();
$cleEssais = compteCle('mdp', (string)$userId);
$st = $db->prepare("SELECT * FROM users WHERE id = ?");
$st->execute([$userId]);
$compte = $st->fetch();

$refuser = static function (string $message): void {
    flashSet('error', $message);
    redirect('securite');
};
// Le mot de passe actuel est redemandé : un ordinateur laissé ouvert ne suffit pas
$verifierMdp = static function () use ($db, $compte, $cleEssais, $refuser): void {
    if (compteTentatives($db, $cleEssais, false) >= LOGIN_MAX_IDENTIFIANT) {
        $refuser('Trop d\'essais : réessayez dans un quart d\'heure.');
    }
    if (!password_verify(getPost('mdp_actuel'), $compte['password_hash'])) {
        compteNoterTentative($db, $cleEssais);
        $refuser('Mot de passe actuel incorrect.');
    }
};

switch (getPost('action')) {
    case 'securite-mdp':
        $verifierMdp();
        $nouveau = getPost('mdp_nouveau');
        $erreur = compteErreurMdp($nouveau, getPost('mdp_confirme'));
        if ($erreur !== null) {
            $refuser($erreur);
        }
        if (password_verify($nouveau, $compte['password_hash'])) {
            $refuser('Choisissez un mot de passe différent de l\'actuel.');
        }
        $db->prepare("UPDATE users SET password_hash = ? WHERE id = ?")->execute([password_hash($nouveau, PASSWORD_DEFAULT), $userId]);
        unset($_SESSION['mdp_a_changer']);
        session_regenerate_id(true);
        flashSet('success', 'Mot de passe changé.');
        break;

    case 'securite-totp-preparer':
        $verifierMdp();
        $_SESSION['totp_prepa'] = totpNouvelleCle();
        break;

    case 'securite-totp-annuler':
        unset($_SESSION['totp_prepa']);
        break;

    case 'securite-totp-activer':
        $cle = (string)($_SESSION['totp_prepa'] ?? '');
        $intervalle = $cle !== '' ? totpIntervalle($cle, (string)getPost('code')) : null;
        if ($intervalle === null) {
            $refuser('Code incorrect : vérifiez que l\'heure de votre téléphone est réglée automatiquement, puis réessayez.');
        }
        $_SESSION['totp_secours'] = totpActiver($db, $userId, $cle, $intervalle);
        unset($_SESSION['totp_prepa']);
        flashSet('success', 'Double authentification activée.');
        break;

    case 'securite-totp-desactiver':
        $verifierMdp();
        totpDesactiver($db, $userId);
        flashSet('success', 'Double authentification désactivée.');
        break;
}
redirect('securite');
