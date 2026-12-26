<?php
/**
 * Administration - Inviter à essayer : créer un lien d'essai, l'envoyer
 * (copie, WhatsApp, e-mail) et suivre qui l'a utilisé.
 */
require_once __DIR__ . '/../data/formules.php';
require_once __DIR__ . '/../data/email.php';
$db = getDB();
$noms = formulesListe();
$requete = "SELECT tc.*,
        (SELECT GROUP_CONCAT(CONCAT(pu.prenom, ' ', pu.nom) SEPARATOR ', ')
         FROM subscriptions s JOIN users pu ON pu.id = s.user_id
         WHERE s.source = CONCAT('code:', tc.code)) AS utilise_par
    FROM trial_codes tc";

/** État du lien : [texte, en orange]. */
function adminEtatEssai(array $c): array
{
    if (!$c['actif']) {
        return ['Désactivé', false];
    }
    if ((int) $c['usage_count'] >= (int) $c['usage_max']) {
        return ['Utilisé', false];
    }
    if ($c['expires_at'] !== null && $c['expires_at'] < date('Y-m-d')) {
        return ['Expiré', true];
    }
    return [(int) $c['usage_max'] > 1 ? $c['usage_count'] . ' sur ' . $c['usage_max'] : 'En attente', false];
}
$jours = static fn(array $c): string => $c['duree_jours'] . ' jour' . ($c['duree_jours'] > 1 ? 's' : '');

$voir = null;
if ($idVoir = (int) getGet('voir')) {
    $st = $db->prepare($requete . ' WHERE tc.id = ?');
    $st->execute([$idVoir]);
    $voir = $st->fetch() ?: null;
}

if ($voir):
    $refus = essaiRefus($voir);
    $lien = essaiLien($voir['code']);
    [$etat, $alerte] = adminEtatEssai($voir);
    $nom = $voir['invite_prenom'] ?: ($voir['usage_max'] > 1 ? 'Lien pour ' . $voir['usage_max'] . ' personnes' : 'Lien d\'essai');
?>
<div class="ios">
    <?= reglagesLienRetour(url('admin-codes'), 'Inviter à essayer') ?>
    <h1><?= e($nom) ?></h1>

    <?php if (!$refus): ?>
    <div class="ios-groupe">
        <?= reglagesChamp('', 'Lien', $lien, 'readonly id="es-lien" onclick="this.select()"') ?>
        <button type="button" class="ios-ligne ios-action" data-copier="es-lien">Copier le lien</button>
        <a class="ios-ligne ios-action" href="<?= e($lien) ?>" target="_blank" rel="noopener">Voir ce que la personne verra</a>
    </div>

    <h2>Message prêt à envoyer</h2>
    <form method="POST" action="<?= url('admin-codes', ['voir' => $voir['id']]) ?>">
        <input type="hidden" name="action" value="admin-code-envoyer">
        <input type="hidden" name="code_id" value="<?= (int) $voir['id'] ?>">
        <div class="ios-groupe">
            <label class="ios-ligne ios-champ ios-haut"><span>Modifiez-le si vous voulez</span><textarea name="message" id="es-message" rows="21" maxlength="3000"><?= e(essaiMessage($voir)) ?></textarea></label>
            <button type="button" class="ios-ligne ios-action" data-copier="es-message">Copier le message</button>
            <a class="ios-ligne ios-action" id="es-whatsapp" href="https://wa.me/?text=<?= rawurlencode(essaiMessage($voir)) ?>" target="_blank" rel="noopener noreferrer">Envoyer par WhatsApp</a>
        </div>
        <h2>Ou par e-mail</h2>
        <?php if (emailPret()): ?>
        <div class="ios-groupe">
            <?= reglagesChamp('email', 'E-mail', (string) $voir['invite_email'], 'required maxlength="190" autocomplete="off" placeholder="prenom@exemple.fr"', 'email') ?>
            <button type="submit" class="ios-ligne ios-action"><?= $voir['envoye_at'] ? 'Renvoyer l\'e-mail' : 'Envoyer l\'e-mail' ?></button>
        </div>
        <p class="ios-note"><?= $voir['envoye_at'] ? 'Envoyé le ' . date('d/m/Y à H:i', strtotime($voir['envoye_at'])) . '.' : 'Le message ci-dessus part avec un bouton « Commencer mon essai ».' ?></p>
        <?php else: ?>
        <div class="ios-groupe"><a class="ios-ligne ios-action" href="<?= url('admin-emails') ?>">Configurer l'envoi d'e-mails</a></div>
        <?php endif; ?>
    </form>
    <?php endif; ?>

    <h2>Détails</h2>
    <div class="ios-groupe">
        <div class="ios-ligne"><span class="ios-nom">État</span><span class="ios-val<?= $alerte ? ' ios-alerte' : '' ?>"><?= e($etat) ?></span></div>
        <?php if ($voir['utilise_par']): ?><div class="ios-ligne"><span class="ios-nom">Utilisé par</span><span class="ios-val"><?= e($voir['utilise_par']) ?></span></div><?php endif; ?>
        <div class="ios-ligne"><span class="ios-nom">Essai</span><span class="ios-val"><?= e($jours($voir) . (essaiFormule($voir) !== '' ? ', ' . $noms[essaiFormule($voir)] : '')) ?></span></div>
        <div class="ios-ligne"><span class="ios-nom">Lien valable jusqu'au</span><span class="ios-val"><?= $voir['expires_at'] ? formatDate($voir['expires_at']) : 'Sans limite' ?></span></div>
        <div class="ios-ligne"><span class="ios-nom">Code</span><span class="ios-val"><?= e($voir['code']) ?></span></div>
    </div>
    <?php if ($voir['usage_count'] < $voir['usage_max']): ?>
    <form method="POST" class="ios-groupe">
        <input type="hidden" name="action" value="admin-code-toggle">
        <input type="hidden" name="code_id" value="<?= (int) $voir['id'] ?>">
        <button type="submit" class="ios-ligne ios-action"><?= $voir['actif'] ? 'Désactiver ce lien' : 'Réactiver ce lien' ?></button>
    </form>
    <?php endif; ?>
</div>
<script>
document.querySelectorAll('[data-copier]').forEach(function (b) {
    b.addEventListener('click', function () {
        var c = document.getElementById(b.dataset.copier), t = b.textContent;
        var fait = function () { b.textContent = 'Copié'; setTimeout(function () { b.textContent = t; }, 1500); };
        (navigator.clipboard ? navigator.clipboard.writeText(c.value) : Promise.reject()).then(fait, function () {
            c.focus(); c.select();
            if (document.execCommand('copy')) fait();
        });
    });
});
// WhatsApp reçoit le message tel qu'il est écrit à l'écran
var esWa = document.getElementById('es-whatsapp');
if (esWa) esWa.addEventListener('click', function () {
    esWa.href = 'https://wa.me/?text=' + encodeURIComponent(document.getElementById('es-message').value);
});
</script>
<?php else:
    $liens = $db->query($requete . ' ORDER BY tc.created_at DESC, tc.id DESC LIMIT 300')->fetchAll();
    $cand = null;
    if ($idCand = (int) getGet('candidature')) {
        try {
            $st = $db->prepare('SELECT id, prenom, nom, email FROM candidatures_fondateurs WHERE id = ?');
            $st->execute([$idCand]);
            $cand = $st->fetch() ?: null;
        } catch (PDOException $e) {
            // table du site pas encore créée
        }
    }
?>
<div class="ios">
    <?= $cand ? reglagesLienRetour(url('admin-site', ['onglet' => 'candidatures']), 'Candidatures') : adminRetour() ?>
    <h1>Inviter à essayer</h1>
    <p class="ios-note" style="margin-top:0">La personne ouvre le lien, crée son compte et commence. Aucune carte bancaire, même si les inscriptions sont fermées.</p>

    <h2><?= $cand ? 'Lien pour ' . e($cand['prenom'] . ' ' . $cand['nom']) : 'Nouveau lien' ?></h2>
    <form method="POST" action="<?= url('admin-codes') ?>" autocomplete="off">
        <input type="hidden" name="action" value="admin-code-save">
        <?php if ($cand): ?><input type="hidden" name="candidature" value="<?= (int) $cand['id'] ?>"><?php endif; ?>
        <div class="ios-groupe">
            <?= reglagesChamp('prenom', 'Prénom', (string) ($cand['prenom'] ?? ''), 'maxlength="100" placeholder="Facultatif"') ?>
            <?= reglagesChamp('email', 'E-mail', (string) ($cand['email'] ?? ''), 'maxlength="190" placeholder="Facultatif"', 'email') ?>
            <?= reglagesListe('duree_jours', 'Durée offerte', ['14' => '14 jours', '30' => '30 jours', '60' => '60 jours', '90' => '90 jours', '180' => '180 jours', '365' => 'Un an'], '30') ?>
            <?= reglagesListe('formule', 'Formule', $noms, 'pro') ?>
            <?= reglagesChamp('expires_at', 'Lien valable jusqu\'au', date('Y-m-d', strtotime('+30 days')), 'min="' . date('Y-m-d') . '"', 'date') ?>
            <?= reglagesChamp('usage_max', 'Nombre de personnes', '1', 'min="1" max="500" required', 'number') ?>
        </div>
        <p class="ios-note">Pour un groupe WhatsApp, augmentez le nombre de personnes. L'IA de la formule choisie est comprise : son coût est pour vous.</p>
        <button type="submit" class="btn btn-primary btn-lg ios-ok">Créer le lien</button>
    </form>

    <h2 style="margin-top:2rem">Liens créés</h2>
    <div class="ios-groupe">
        <?php foreach ($liens as $c): [$etat, $alerte] = adminEtatEssai($c); ?>
        <a class="ios-ligne" href="<?= url('admin-codes', ['voir' => $c['id']]) ?>">
            <span class="ios-nom"><?= e($c['utilise_par'] ?: ($c['invite_prenom'] ?: ($c['invite_email'] ?: 'Code ' . $c['code']))) ?><small><?= e($jours($c) . (essaiFormule($c) !== '' ? ', ' . $noms[essaiFormule($c)] : '')) ?> · créé le <?= formatDate($c['created_at']) ?><?= $c['envoye_at'] ? ' · e-mail envoyé' : '' ?></small></span><span class="ios-val<?= $alerte ? ' ios-alerte' : '' ?>"><?= e($etat) ?></span><i class="ios-fl"></i></a>
        <?php endforeach; ?>
        <?php if (!$liens): ?><div class="ios-ligne"><span class="ios-nom">Aucun lien pour l'instant</span></div><?php endif; ?>
    </div>
</div>
<?php endif; ?>
