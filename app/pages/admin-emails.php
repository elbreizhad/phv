<?php
/**
 * Administration - E-mails : adresse d'envoi, Brevo ou mail() de
 * l'hébergement, adresse qui reçoit les avis, envoi d'un message de test.
 */
require_once __DIR__ . '/../data/email.php';
require_once __DIR__ . '/../data/automatismes.php';
require_once __DIR__ . '/../data/comptes.php';

$cfg = emailConfig();
$cleMasquee = $cfg['brevo_cle'] !== '' ? substr($cfg['brevo_cle'], 0, 6) . '…' . substr($cfg['brevo_cle'], -4) : '';
$cronUrl = '';
try {
    $cronUrl = compteUrlBase() . '/index.php?page=automatismes&cle=' . autoCleCron();
} catch (RuntimeException $e) {
}
$autoDernier = autoEtat(getDB(), 'dernier_passage');
$autoCr = autoEtat(getDB(), 'dernier_compte_rendu');
$autoCr = $autoCr ? (json_decode((string)$autoCr['valeur'], true) ?: []) : [];
$moi = '';
try {
    $st = getDB()->prepare("SELECT email FROM users WHERE id = ?");
    $st->execute([currentUserId()]);
    $moi = (string)$st->fetchColumn();
} catch (PDOException $e) {
}
?>

<div class="page-header">
    <div>
        <?= adminRetour() ?>
        <h1>E-mails</h1>
        <p class="subtitle">Bienvenue, mot de passe oublié, confirmation de rendez-vous, avis d'inscription</p>
    </div>
</div>

<div class="page-body animate-in">
    <div class="card mb-2">
        <div class="card-header"><h3>État</h3></div>
        <div class="card-body">
            <p style="margin:0">
                <span class="badge <?= emailPret() ? 'badge-success' : 'badge-warning' ?>"><?= emailPret() ? 'Envoi prêt' : 'Envoi non configuré' ?></span>
                <span class="badge badge-info" style="margin-left:.35rem"><?= $cfg['transport'] === 'brevo' ? 'Brevo' : 'mail() de l\'hébergement' ?></span>
            </p>
            <p class="text-sm" style="margin:.75rem 0 0">Tant que l'envoi n'est pas configuré, l'appli fonctionne mais n'envoie aucun e-mail (le mot de passe oublié ne peut pas être réinitialisé seul : faites-le dans « Praticiens »).</p>
        </div>
    </div>

    <form method="POST" action="<?= url('admin-emails') ?>" autocomplete="off">
        <input type="hidden" name="action" value="admin-emails-save">
        <div class="card mb-2">
            <div class="card-header"><h3>Envoi</h3></div>
            <div class="card-body">
                <div class="form-group">
                    <label class="form-label">Méthode d'envoi</label>
                    <label style="display:flex;gap:.5rem;align-items:flex-start;margin:.3rem 0;cursor:pointer">
                        <input type="radio" name="transport" value="brevo" <?= $cfg['transport'] === 'brevo' ? 'checked' : '' ?> style="margin-top:.2rem">
                        <span><strong>Brevo</strong> (conseillé) — gratuit jusqu'à 300 e-mails par jour, les messages arrivent bien en boîte de réception. Créez un compte sur brevo.com, validez votre domaine naturovisio.fr (Expéditeurs, domaines), puis créez une clé API (SMTP &amp; API).</span>
                    </label>
                    <label style="display:flex;gap:.5rem;align-items:flex-start;margin:.3rem 0;cursor:pointer">
                        <input type="radio" name="transport" value="mail" <?= $cfg['transport'] === 'mail' ? 'checked' : '' ?> style="margin-top:.2rem">
                        <span><strong>mail() de l'hébergement</strong> — rien à créer, mais les messages finissent plus souvent dans les indésirables. L'adresse d'envoi doit exister chez votre hébergeur.</span>
                    </label>
                </div>
                <div class="form-group">
                    <label class="form-label">Clé API Brevo</label>
                    <input type="password" name="brevo_cle" class="form-control" placeholder="<?= $cleMasquee !== '' ? e('Enregistrée : ' . $cleMasquee . ' (laisser vide pour la garder)') : 'xkeysib-…' ?>" autocomplete="new-password">
                    <p class="form-hint">Elle reste sur le serveur (config/email.php), jamais affichée en entier. <?php if ($cleMasquee !== ''): ?><label style="cursor:pointer"><input type="checkbox" name="brevo_cle_effacer" value="1"> effacer la clé</label><?php endif; ?></p>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Adresse d'envoi</label>
                        <input type="email" name="expediteur" class="form-control" value="<?= e($cfg['expediteur']) ?>" placeholder="bonjour@naturovisio.fr">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Nom affiché</label>
                        <input type="text" name="nom_expediteur" class="form-control" value="<?= e($cfg['nom_expediteur']) ?>" maxlength="70">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Réponses à (facultatif)</label>
                        <input type="email" name="repondre_a" class="form-control" value="<?= e($cfg['repondre_a']) ?>">
                        <p class="form-hint">Pour les messages de l'appli. Ceux d'un praticien à son client ont toujours son adresse en réponse.</p>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Avis d'inscription à</label>
                        <input type="email" name="admin_notif" class="form-control" value="<?= e($cfg['admin_notif']) ?>">
                        <p class="form-hint">Reçoit un message à chaque nouveau compte praticien.</p>
                    </div>
                </div>
            </div>
        </div>
        <div class="d-flex gap-1 mb-2">
            <button type="submit" class="btn btn-primary">Enregistrer</button>
        </div>
    </form>

    <form method="POST" action="<?= url('admin-emails') ?>">
        <input type="hidden" name="action" value="admin-emails-save">
        <input type="hidden" name="test" value="1">
        <div class="card mb-2">
            <div class="card-header"><h3>Message de test</h3></div>
            <div class="card-body">
                <div class="d-flex gap-1" style="flex-wrap:wrap">
                    <input type="email" name="test_a" class="form-control" value="<?= e($moi) ?>" style="max-width:360px" required>
                    <button type="submit" class="btn btn-secondary" <?= emailPret() ? '' : 'disabled' ?>>Envoyer un test</button>
                </div>
                <p class="form-hint">Enregistrez d'abord les réglages. Pensez à regarder dans les indésirables.</p>
            </div>
        </div>
    </form>
    <div class="card mb-2">
        <div class="card-header"><h3>Envois automatiques</h3></div>
        <div class="card-body">
            <p class="text-sm" style="margin-top:0">Rappels la veille des rendez-vous et questionnaires de suivi J+7 / J+21, au nom de chaque praticien (qui peut les couper dans ses Réglages). Envoyés entre 8 h et 21 h.</p>
            <p class="text-sm">Dernier passage : <strong><?= $autoDernier ? e(date('d/m/Y à H:i', strtotime($autoDernier['maj_at']))) : 'jamais' ?></strong>
                <?php if ($autoCr): ?> — <?= (int)($autoCr['rappels'] ?? 0) ?> rappel(s), <?= (int)($autoCr['suivis'] ?? 0) ?> suivi(s), <?= (int)($autoCr['liens'] ?? 0) ?> lien(s) créé(s)<?= !empty($autoCr['echecs']) ? ', <strong>' . (int)$autoCr['echecs'] . ' échec(s)</strong>' : '' ?><?php endif; ?></p>
            <?php if ($cronUrl): ?>
            <div class="form-group">
                <label class="form-label">Adresse pour la tâche planifiée (cron) de l'hébergeur</label>
                <input type="text" class="form-control" readonly value="<?= e($cronUrl) ?>" onclick="this.select()">
                <p class="form-hint">Conseillé : dans le panneau de l'hébergeur (Tâches planifiées / Cron), appelez cette adresse <strong>toutes les heures</strong>, par exemple <code>curl -s "adresse" &gt; /dev/null</code>. Sans cela, l'appli fait le tour elle-même quand quelqu'un l'utilise (au plus toutes les 30 minutes). Gardez cette adresse pour vous.</p>
            </div>
            <?php endif; ?>
            <form method="POST" action="<?= url('admin-emails') ?>">
                <input type="hidden" name="action" value="admin-emails-save">
                <input type="hidden" name="lancer_auto" value="1">
                <button type="submit" class="btn btn-secondary" <?= emailPret() ? '' : 'disabled' ?>>Lancer maintenant</button>
            </form>
        </div>
    </div>
</div>

