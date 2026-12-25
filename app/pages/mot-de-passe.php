<?php
/**
 * Mot de passe oublié (page publique) :
 *  - sans jeton : demande du lien (même réponse que le compte existe ou non) ;
 *  - avec jeton (?t=…) : choix du nouveau mot de passe.
 */
require_once __DIR__ . '/../data/comptes.php';
require_once __DIR__ . '/../data/email.php';

header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer'); // le jeton est dans l'adresse

$db = getDB();
$jeton = (string)($_POST['t'] ?? $_GET['t'] ?? '');
$etat = 'demande';
$erreur = '';
$compte = null;

if (empty($_SESSION['mdp_jeton'])) {
    $_SESSION['mdp_jeton'] = bin2hex(random_bytes(16));
}
$formOk = $_SERVER['REQUEST_METHOD'] === 'POST' && hash_equals($_SESSION['mdp_jeton'], (string)getPost('jeton_form'));

if ($jeton !== '') {
    $compte = compteParJetonReset($db, $jeton);
    $etat = $compte ? 'choix' : 'invalide';
    if ($compte && $formOk && getPost('action') === 'mdp-choisir') {
        try {
            compteAppliquerReset($db, $jeton, (string)getPost('password'), (string)getPost('password2'));
            flashSet('success', 'Mot de passe changé : connectez-vous avec le nouveau.');
            redirect('login');
        } catch (RuntimeException $e) {
            $erreur = messageErreur($e);
        }
    }
} elseif ($formOk && getPost('action') === 'mdp-demander') {
    $etat = compteDemanderReset($db, (string)getPost('identifiant')) ? 'envoye' : 'trop';
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>Mot de passe oublié - <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
</head>
<body>
<div class="login-page">
    <div class="login-card animate-in">
        <div class="brand">
            <h1><img src="<?= APP_URL ?>/assets/img/logo.svg" alt="NaturoVisio" width="250" height="42"></h1>
            <div class="leaf-accent"></div>
            <p><?= $etat === 'choix' ? 'Choisir un nouveau mot de passe' : 'Mot de passe oublié' ?></p>
        </div>

        <?php if ($erreur): ?><div class="alert alert-error" role="alert"><?= e($erreur) ?></div><?php endif; ?>

        <?php if ($etat === 'envoye'): ?>
            <div class="alert alert-success" role="status">Si un compte correspond, un e-mail vient de partir avec un lien valable une heure. Pensez à regarder dans les indésirables.</div>
            <p class="text-sm text-center"><a href="<?= url('login') ?>">Retour à la connexion</a></p>
        <?php elseif ($etat === 'trop'): ?>
            <div class="alert alert-error" role="alert">Trop de demandes depuis cette connexion : réessayez dans un quart d'heure.</div>
            <p class="text-sm text-center"><a href="<?= url('login') ?>">Retour à la connexion</a></p>
        <?php elseif ($etat === 'invalide'): ?>
            <div class="alert alert-error" role="alert">Ce lien n'est plus valable (il sert une seule fois, pendant une heure).</div>
            <p class="text-sm text-center"><a href="<?= url('mot-de-passe') ?>">Recevoir un nouveau lien</a></p>
        <?php elseif ($etat === 'choix'): ?>
            <form method="POST" action="<?= url('mot-de-passe') ?>">
                <input type="hidden" name="action" value="mdp-choisir">
                <input type="hidden" name="jeton_form" value="<?= e($_SESSION['mdp_jeton']) ?>">
                <input type="hidden" name="t" value="<?= e($jeton) ?>">
                <p class="text-sm">Compte : <strong><?= e($compte['username']) ?></strong></p>
                <div class="form-group">
                    <label class="form-label" for="mdp1">Nouveau mot de passe</label>
                    <input type="password" id="mdp1" name="password" class="form-control" minlength="10" required autocomplete="new-password" autofocus>
                    <p class="form-hint">Au moins 10 caractères.</p>
                </div>
                <div class="form-group">
                    <label class="form-label" for="mdp2">Encore une fois</label>
                    <input type="password" id="mdp2" name="password2" class="form-control" minlength="10" required autocomplete="new-password">
                </div>
                <button type="submit" class="btn btn-primary btn-block btn-lg">Enregistrer</button>
            </form>
        <?php else: ?>
            <?php if (!emailPret()): ?>
                <div class="alert alert-warning">L'envoi d'e-mails n'est pas encore en place : écrivez-nous pour réinitialiser votre mot de passe.</div>
            <?php endif; ?>
            <form method="POST" action="<?= url('mot-de-passe') ?>">
                <input type="hidden" name="action" value="mdp-demander">
                <input type="hidden" name="jeton_form" value="<?= e($_SESSION['mdp_jeton']) ?>">
                <div class="form-group">
                    <label class="form-label" for="ident">Votre adresse e-mail ou identifiant</label>
                    <input type="text" id="ident" name="identifiant" class="form-control" required autocomplete="username" autofocus>
                </div>
                <button type="submit" class="btn btn-primary btn-block btn-lg">Recevoir un lien</button>
            </form>
            <p class="text-sm text-center" style="margin-top:1rem"><a href="<?= url('login') ?>">Retour à la connexion</a></p>
        <?php endif; ?>
        <?= liensLegaux() ?>
    </div>
</div>
</body>
</html>
