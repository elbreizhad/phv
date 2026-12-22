<?php
/** Sécurité du compte : mot de passe et double authentification. */
require_once __DIR__ . '/../data/double-auth.php';
$st = getDB()->prepare("SELECT * FROM users WHERE id = ?");
$st->execute([currentUserId()]);
$compte = $st->fetch();
$impose = !empty($_SESSION['mdp_a_changer']);
$dispo = array_key_exists('totp_cle', $compte);
$active = $dispo && !empty($compte['totp_cle']);
$prepa = $active ? '' : (string)($_SESSION['totp_prepa'] ?? '');
$codes = $_SESSION['totp_secours'] ?? [];
unset($_SESSION['totp_secours']);
$restants = count(json_decode((string)($compte['totp_secours'] ?? ''), true) ?: []);
?>
<div class="page-header">
    <div>
        <h1>Sécurité</h1>
        <p class="subtitle">Votre mot de passe et la double authentification</p>
    </div>
    <?php if (!$impose): ?><a href="<?= url('parametres') ?>" class="btn btn-secondary">Paramètres</a><?php endif; ?>
</div>

<div class="page-body animate-in" style="max-width:760px">
    <?php if ($impose): ?>
    <div class="alert alert-warning" role="alert">Vous utilisez le mot de passe d'origine, connu de tous. Choisissez le vôtre pour continuer.</div>
    <?php endif; ?>

    <?php if ($codes): ?>
    <div class="card mb-2" style="border-left:4px solid var(--terra-500)">
        <div class="card-header"><h3>Vos codes de secours</h3></div>
        <div class="card-body">
            <p style="margin-top:0"><strong>Notez-les maintenant : ils ne seront plus affichés.</strong> Chacun remplace une fois le code du téléphone, si vous le perdez.</p>
            <ul style="columns:2;font-family:monospace;font-size:1.1rem;list-style:none;padding:0;margin:0"><?php foreach ($codes as $c): ?><li style="padding:.2rem 0"><?= e($c) ?></li><?php endforeach; ?></ul>
        </div>
    </div>
    <?php endif; ?>

    <div class="card mb-2">
        <div class="card-header"><h3>Mot de passe</h3></div>
        <div class="card-body">
            <form method="POST" action="<?= url('securite') ?>">
                <input type="hidden" name="action" value="securite-mdp">
                <div class="form-group">
                    <label class="form-label" for="mdpA">Mot de passe actuel</label>
                    <input type="password" id="mdpA" name="mdp_actuel" class="form-control" required autocomplete="current-password">
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="mdpN">Nouveau mot de passe</label>
                        <input type="password" id="mdpN" name="mdp_nouveau" class="form-control" minlength="10" required autocomplete="new-password">
                        <p class="form-hint">Au moins 10 caractères.</p>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="mdpC">Encore une fois</label>
                        <input type="password" id="mdpC" name="mdp_confirme" class="form-control" minlength="10" required autocomplete="new-password">
                    </div>
                </div>
                <button type="submit" class="btn btn-primary">Changer le mot de passe</button>
            </form>
        </div>
    </div>

    <?php if (!$impose && $dispo): ?>
    <div class="card">
        <div class="card-header"><h3>Double authentification</h3><span class="badge <?= $active ? 'badge-success' : 'badge-warning' ?>"><?= $active ? 'Active' : 'Inactive' ?></span></div>
        <div class="card-body">
        <?php if ($active): ?>
            <p style="margin-top:0">Un code de votre téléphone est demandé à chaque connexion. Codes de secours restants : <strong><?= $restants ?></strong>.</p>
            <p class="text-sm text-muted">Pour changer de téléphone ou obtenir de nouveaux codes de secours, désactivez-la puis réactivez-la.</p>
            <form method="POST" action="<?= url('securite') ?>" onsubmit="return confirm('Désactiver la double authentification ?')">
                <input type="hidden" name="action" value="securite-totp-desactiver">
                <div class="form-group">
                    <label class="form-label" for="mdpD">Mot de passe actuel</label>
                    <input type="password" id="mdpD" name="mdp_actuel" class="form-control" required autocomplete="current-password">
                </div>
                <button type="submit" class="btn btn-outline">Désactiver</button>
            </form>
        <?php elseif ($prepa !== ''): ?>
            <ol style="margin-top:0;padding-left:1.2rem">
                <li>Installez une appli d'authentification sur votre téléphone (Google Authenticator, Microsoft Authenticator, 2FAS…).</li>
                <li>Dans l'appli, ajoutez un compte et scannez ce code :</li>
            </ol>
            <div id="totpQr" data-adresse="<?= e(totpAdresse($prepa, (string)$compte['username'])) ?>" role="img" aria-label="QR code à scanner avec l'appli d'authentification" style="width:220px;margin:0 auto 1rem"></div>
            <p class="text-sm">Impossible de scanner ? Saisissez cette clé dans l'appli : <code style="word-break:break-all"><?= e(trim(chunk_split($prepa, 4, ' '))) ?></code></p>
            <form method="POST" action="<?= url('securite') ?>">
                <input type="hidden" name="action" value="securite-totp-activer">
                <div class="form-group">
                    <label class="form-label" for="codeT">Code à 6 chiffres affiché par l'appli</label>
                    <input type="text" id="codeT" name="code" class="form-control" inputmode="numeric" maxlength="7" required autocomplete="one-time-code">
                </div>
                <button type="submit" class="btn btn-primary">Activer</button>
            </form>
            <form method="POST" action="<?= url('securite') ?>" style="margin-top:.5rem"><input type="hidden" name="action" value="securite-totp-annuler"><button type="submit" class="btn btn-secondary btn-sm">Annuler</button></form>
            <script src="<?= APP_URL ?>/assets/js/qrcode.js"></script>
            <script>
            (()=>{const z=document.getElementById('totpQr'),q=qrcode(0,'M');q.addData(z.dataset.adresse);q.make();z.innerHTML=q.createSvgTag({scalable:true,margin:4});})();
            </script>
        <?php else: ?>
            <p style="margin-top:0">En plus du mot de passe, un code à 6 chiffres de votre téléphone est demandé à la connexion. Même si quelqu'un trouve votre mot de passe, il n'entre pas dans vos dossiers.<?= isAdmin() ? ' <strong>Fortement conseillé pour un compte administrateur.</strong>' : '' ?></p>
            <form method="POST" action="<?= url('securite') ?>">
                <input type="hidden" name="action" value="securite-totp-preparer">
                <div class="form-group">
                    <label class="form-label" for="mdpP">Mot de passe actuel</label>
                    <input type="password" id="mdpP" name="mdp_actuel" class="form-control" required autocomplete="current-password">
                </div>
                <button type="submit" class="btn btn-primary">Mettre en place</button>
            </form>
        <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <?php if (!$impose && !isAdmin()): ?>
    <div class="card mt-2" id="supprimer-compte">
        <div class="card-header"><h3>Supprimer mon compte</h3></div>
        <div class="card-body">
            <p style="margin-top:0">Votre compte, vos dossiers clients, vos PHV, vos factures et vos photos sont effacés, et votre abonnement est résilié tout de suite. <strong>C'est définitif.</strong></p>
            <p><strong>Exportez d'abord vos données :</strong> vous devez garder vos factures 10 ans. Les liens déjà envoyés à vos clients ne fonctionneront plus.</p>
            <p><a href="<?= url('export-complet') ?>" class="btn btn-outline">Tout exporter (fichier ZIP)</a></p>
            <details>
                <summary style="cursor:pointer;padding:.5rem 0">J'ai exporté mes données, je veux supprimer mon compte</summary>
                <form method="POST" action="<?= url('securite') ?>" style="margin-top:.75rem">
                    <input type="hidden" name="action" value="compte-supprimer">
                    <div class="form-group">
                        <label class="form-label" for="mdpS">Mot de passe actuel</label>
                        <input type="password" id="mdpS" name="mdp_actuel" class="form-control" required autocomplete="current-password">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="confS">Écrivez SUPPRIMER pour confirmer</label>
                        <input type="text" id="confS" name="confirmation" class="form-control" required autocomplete="off">
                    </div>
                    <button type="submit" class="btn btn-danger" onclick="return confirm('Supprimer définitivement votre compte et tous vos dossiers ?')">Supprimer définitivement</button>
                </form>
            </details>
        </div>
    </div>
    <?php endif; ?>
</div>
