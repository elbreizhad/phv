<?php
/** Deuxième étape de la connexion : code à 6 chiffres (page publique, après le mot de passe). */
require_once __DIR__ . '/../data/double-auth.php';
header('Cache-Control: no-store');
if ((int)($_SESSION['totp_attente']['expire'] ?? 0) < time()) {
    unset($_SESSION['totp_attente']);
    redirect('login');
}
$flash = flashGet();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Code de connexion - <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
</head>
<body>
<div class="login-page">
    <div class="login-card animate-in">
        <div class="brand">
            <h1><img src="<?= APP_URL ?>/assets/img/logo.svg" alt="NaturoVisio" width="250" height="42"></h1>
            <div class="leaf-accent"></div>
            <p>Encore une étape</p>
        </div>
        <?php if ($flash): ?><div class="alert alert-<?= e($flash['type']) ?>" role="alert"><?= e($flash['message']) ?></div><?php endif; ?>
        <form method="POST" action="<?= url('double-auth') ?>">
            <input type="hidden" name="action" value="totp-verifier">
            <div class="form-group">
                <label class="form-label" for="code">Code à 6 chiffres</label>
                <input type="text" id="code" name="code" class="form-control" required autofocus autocomplete="one-time-code" maxlength="12" style="font-size:1.4rem;letter-spacing:.15em;text-align:center">
                <p class="form-hint">Ouvrez votre appli d'authentification. Téléphone indisponible ? Saisissez un de vos codes de secours.</p>
            </div>
            <button type="submit" class="btn btn-primary btn-block btn-lg">Se connecter</button>
        </form>
        <p class="text-center text-sm" style="margin-top:1rem"><a href="<?= url('login') ?>">Revenir au début</a></p>
        <?= liensLegaux() ?>
    </div>
</div>
</body>
</html>
