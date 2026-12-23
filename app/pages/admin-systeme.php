<?php
/**
 * Administration - Système (déploiement)
 */
?>

<div class="page-header">
    <div>
        <?= adminRetour() ?>
        <h1>Mise à jour et sauvegardes</h1>
        <p class="subtitle">Réservé aux administrateurs</p>
    </div>
</div>

<div class="page-body animate-in">
    <div class="card">
        <div class="card-header">
            <h3>Mise à jour du site</h3>
        </div>
        <div class="card-body">
            <p class="text-muted mb-2">Télécharge la dernière version du site depuis GitHub et l'installe. Vos données (base de données, exports) ne sont pas affectées.</p>
            <form method="POST" onsubmit="return confirm('Actualiser le site depuis GitHub ?');">
                <input type="hidden" name="action" value="site-update">
                <button type="submit" class="btn btn-primary">Actualiser le site</button>
            </form>
        </div>
    </div>
</div>
<?php
require_once __DIR__ . '/../data/sauvegardes.php';
require_once __DIR__ . '/../data/automatismes.php';
$sauvegardes = sauvegardeListe();
$emportee = autoEtat(getDB(), 'sauvegarde_telechargee')['maj_at'] ?? null;
$emporteeVieille = !$emportee || strtotime($emportee) < time() - 30 * 86400;
?>
<div class="page-body" style="padding-top:0">
    <div class="card" id="sauvegardes">
        <div class="card-header">
            <h3>Sauvegardes de la base</h3>
            <form method="POST"><input type="hidden" name="action" value="sauvegarde-creer"><button type="submit" class="btn btn-outline btn-sm">Sauvegarder maintenant</button></form>
        </div>
        <div class="card-body">
            <p style="margin-top:0">Une copie est faite chaque jour où l'appli est utilisée, et avant chaque déploiement. Les <?= SAUVEGARDE_GARDER ?> dernières sont gardées sur le serveur.
                <?= $sauvegardes ? 'Dernière : <strong>' . date('d/m/Y à H:i', $sauvegardes[0]['date']) . '</strong>.' : '<strong>Aucune pour l\'instant.</strong>' ?></p>
            <div class="alert alert-<?= $emporteeVieille ? 'warning' : 'success' ?>">
                <?= $emportee ? 'Dernière copie téléchargée le ' . date('d/m/Y', strtotime($emportee)) . '.' : 'Aucune copie téléchargée.' ?>
                <?= $emporteeVieille ? 'Téléchargez-en une par mois : si le serveur est perdu, ses copies le sont aussi.' : '' ?>
            </div>
            <?php if ($sauvegardes): ?>
            <form method="POST">
                <input type="hidden" name="action" value="sauvegarde-telecharger">
                <div class="form-group">
                    <label class="form-label" for="svNom">Copie à télécharger</label>
                    <select id="svNom" name="nom" class="form-control">
                        <?php foreach ($sauvegardes as $s): ?><option value="<?= e($s['nom']) ?>"><?= date('d/m/Y à H:i', $s['date']) ?> (<?= number_format(max(0.1, $s['taille'] / 1048576), 1, ',', ' ') ?> Mo)</option><?php endforeach; ?>
                    </select>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="svP1">Phrase secrète (12 caractères ou plus)</label>
                        <input type="password" id="svP1" name="phrase" class="form-control" minlength="12" required autocomplete="new-password">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="svP2">Encore une fois</label>
                        <input type="password" id="svP2" name="phrase2" class="form-control" minlength="12" required autocomplete="new-password">
                    </div>
                </div>
                <p class="text-sm text-muted">Le fichier est un ZIP chiffré, à ouvrir avec 7-Zip (Windows) ou Keka (Mac). <strong>Sans la phrase secrète, il est illisible, même pour nous.</strong> Les photos envoyées par les praticiens n'y sont pas.</p>
                <button type="submit" class="btn btn-primary">Télécharger la copie chiffrée</button>
            </form>
            <?php endif; ?>
            <p class="text-sm text-muted" style="margin-bottom:0">RGPD : un dossier effacé reste dans les copies du serveur jusqu'à leur remplacement (<?= SAUVEGARDE_GARDER ?> copies). Supprimez aussi vos anciennes copies téléchargées.</p>
        </div>
    </div>
</div>
