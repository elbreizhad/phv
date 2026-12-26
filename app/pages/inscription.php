<?php
/**
 * Inscription publique d'un praticien : création du compte, choix de la
 * formule, puis page de paiement Stripe (abonnement avec essai gratuit).
 * Réglages : Administration > Abonnements.
 */
require_once __DIR__ . '/../data/abonnements.php';

header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');

// Lien d'essai envoyé par l'administration : accès offert, sans carte, même si les inscriptions sont fermées
$codeEssai = $_POST['essai'] ?? $_GET['essai'] ?? '';
$codeEssai = is_string($codeEssai) ? strtoupper(trim($codeEssai)) : '';
$essai = $codeEssai !== '' ? essaiLire($codeEssai) : null;
$essaiRefus = $codeEssai !== '' ? essaiRefus($essai) : null;
$offert = $essai && $essaiRefus === null;
$apercu = $offert && isLoggedIn() && isAdmin() && $_SERVER['REQUEST_METHOD'] === 'GET'; // l'administration vérifie son lien
if ($offert) {
    $_SESSION['essai_code'] = $essai['code']; // retrouvé sur la page Abonnement après connexion
}

if (isLoggedIn() && !$apercu) {
    if ($codeEssai !== '' && !isAdmin()) {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            redirect('dashboard'); // double envoi du formulaire : le compte vient d'être créé
        }
        if ($refus = $essaiRefus ?? essaiCompteRefus(currentUserId())) {
            flashSet('error', $refus);
        }
        redirect('abonnement');
    }
    redirect(isAdmin() ? ($codeEssai !== '' ? 'admin-codes' : 'admin-abonnements') : 'abonnement');
}

$cfg = aboConfig();
$proposees = aboFormulesProposees();
$ouvert = $cfg['inscription_ouverte'] && $proposees;
$noms = formulesListe();
$contact = defined('SITE_CONTACT') ? SITE_CONTACT : 'contact@naturovisio.fr';
$stripe = aboStripePret() && !$offert;
if ($offert) {
    $ouvert = true;
}

$formule = (string)($_POST['formule'] ?? $_GET['formule'] ?? '');
if (!isset($proposees[$formule])) {
    $formule = isset($proposees[$cfg['formule_conseillee']]) ? $cfg['formule_conseillee'] : (string)array_key_first($proposees ?: ['pro' => 1]);
}
$periodicite = (string)($_POST['periodicite'] ?? $_GET['periodicite'] ?? 'mensuel');
if (!in_array($periodicite, $proposees[$formule] ?? [], true)) {
    $periodicite = $proposees[$formule][0] ?? 'mensuel';
}
if ($offert) {
    $formule = essaiFormule($essai) ?: 'pro';
}

$erreur = '';
$v = ['prenom' => $offert ? (string)($essai['invite_prenom'] ?? '') : '', 'nom' => '', 'email' => ''];

if ($ouvert && $_SERVER['REQUEST_METHOD'] === 'POST' && getPost('action') === 'inscription') {
    foreach ($v as $k => $_) {
        $v[$k] = trim((string)getPost($k));
    }
    $jeton = (string)getPost('jeton');
    $debut = (int)($_SESSION['inscription_debut'] ?? 0);
    if (time() - (int)($_SESSION['inscription_essais_at'] ?? 0) > 900) { // le blocage dure 15 minutes
        $_SESSION['inscription_essais'] = 0;
    }
    $essais = (int)($_SESSION['inscription_essais'] ?? 0);
    try {
        if (!hash_equals((string)($_SESSION['inscription_jeton'] ?? ''), $jeton)) {
            throw new RuntimeException('La page a expiré : merci de réessayer.');
        }
        if (getPost('site_web') !== '' || ($debut && time() - $debut < 4)) {
            throw new RuntimeException('Merci de réessayer dans quelques secondes.');
        }
        if ($essais >= 8) {
            throw new RuntimeException('Trop de tentatives : réessayez dans 15 minutes ou écrivez-nous.');
        }
        $_SESSION['inscription_essais'] = $essais + 1;
        $_SESSION['inscription_essais_at'] = time();
        if (getPost('conditions') !== '1') {
            throw new RuntimeException('Merci d\'accepter les conditions pour créer votre compte.');
        }
        $db = getDB();
        $v['username'] = aboIdentifiantLibre($db, $v['prenom'], $v['nom']); // on se connecte avec son e-mail
        $db->beginTransaction();
        $userId = aboCreerCompte($db, $v + ['password' => (string)getPost('password')]);
        if ($offert) {
            // compte et essai ensemble : si le lien vient d'être pris par quelqu'un d'autre, aucun compte n'est créé
            $activation = redeemTrialCode($userId, $codeEssai);
            if (!$activation['success']) {
                throw new RuntimeException($activation['message']);
            }
        }
        $db->commit();

        // Connexion directe au nouveau compte
        session_regenerate_id(true);
        $_SESSION['user_id'] = $userId;
        $_SESSION['user_nom'] = $v['nom'];
        $_SESSION['user_prenom'] = $v['prenom'];
        $_SESSION['user_username'] = $v['username'];
        $_SESSION['user_role'] = 'praticien';
        unset($_SESSION['inscription_jeton'], $_SESSION['inscription_essais'], $_SESSION['inscription_debut']);

        // E-mail de bienvenue et avis à l'administration (sans effet si l'envoi n'est pas configuré)
        require_once __DIR__ . '/../data/email.php';
        require_once __DIR__ . '/../data/comptes.php';
        $nomFormule = $noms[$formule] ?? ucfirst($formule);
        emailEnvoyer($v['email'], 'Bienvenue sur ' . APP_NAME, emailGabarit('Bienvenue ' . $v['prenom'] . ' !', [
            'Votre compte ' . APP_NAME . ' est créé (formule ' . $nomFormule . ').' . ($offert ? ' ' . $activation['message'] . ' Rien ne sera prélevé à la fin.' : ''),
            'Pour vous connecter : votre adresse e-mail (' . mb_strtolower($v['email']) . ') et votre mot de passe. Gardez ce message : il contient le lien de connexion.',
            'La configuration de votre cabinet se fait étape par étape : adresse, séances et tarifs, règlement. Si vous l\'interrompez, elle reprend depuis le tableau de bord.',
        ], ['texte' => 'Me connecter', 'url' => compteUrlBase() . '/index.php?page=login'],
            'Une question ? Répondez simplement à ce message.'), ['nom_destinataire' => $v['prenom'] . ' ' . $v['nom']]);
        emailAvisAdmin('Nouveau compte praticien : ' . $v['prenom'] . ' ' . $v['nom'], [
            $offert ? 'Arrivé par le lien d\'essai ' . $essai['code'] . ' : ' . (int)$essai['duree_jours'] . ' jours offerts, formule ' . $nomFormule . '.'
                : 'Formule choisie : ' . $nomFormule . ' (' . $periodicite . ').',
            'Identifiant : ' . $v['username'] . ' — ' . $v['email'],
        ]);

        if ($offert) {
            flashSet('success', 'Bienvenue ! ' . $activation['message']);
            redirect('demarrage');
        }
        if ($stripe) {
            try {
                $url = aboCheckout($db, $userId, $formule, $periodicite);
                header('Location: ' . $url, true, 303);
                exit;
            } catch (RuntimeException $e) {
                flashSet('error', 'Votre compte est créé, mais la page de paiement n\'a pas pu s\'ouvrir : ' . messageErreur($e) . ' Réessayez ci-dessous.');
                redirect('abonnement');
            }
        }
        aboEssaiLocal($db, $userId, $formule);
        flashSet('success', $cfg['essai_jours'] > 0
            ? 'Bienvenue ! Votre essai gratuit de ' . $cfg['essai_jours'] . ' jours a commencé.'
            : 'Votre compte est créé. Choisissez votre formule pour commencer.');
        redirect($cfg['essai_jours'] > 0 ? 'demarrage' : 'abonnement');
    } catch (RuntimeException $e) {
        if (isset($db) && $db->inTransaction()) {
            $db->rollBack();
        }
        $erreur = messageErreur($e);
    } catch (PDOException $e) {
        if (isset($db) && $db->inTransaction()) {
            $db->rollBack();
        }
        $erreur = 'Création du compte impossible pour le moment. Réessayez ou écrivez-nous.';
    }
}

if (empty($_SESSION['inscription_jeton'])) {
    $_SESSION['inscription_jeton'] = bin2hex(random_bytes(16));
}
$_SESSION['inscription_debut'] = $_SESSION['inscription_debut'] ?? time();
$conditions = $cfg['url_conditions'] ?: SITE_PUBLIC_URL . '/conditions';
$euros = fn(?float $m) => $m === null ? '' : rtrim(rtrim(number_format($m, 2, ',', ' '), '0'), ',') . ' €';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title><?= $offert ? 'Votre essai offert' : 'Créer mon compte' ?> - NaturoVisio</title>
    <?php if ($offert): // aperçu du lien dans WhatsApp, Messenger, SMS… ?>
    <meta property="og:title" content="Votre essai NaturoVisio offert">
    <meta property="og:description" content="<?= (int)$essai['duree_jours'] ?> jours pour découvrir l'appli des naturopathes, sans carte bancaire.">
    <meta property="og:image" content="<?= SITE_PUBLIC_URL ?>/assets/og-naturovisio.png">
    <?php endif; ?>
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css?v=<?= @filemtime(__DIR__ . '/../assets/css/style.css') ?: 1 ?>">
    <style>
        .ins-card { max-width: 620px; width: 100%; }
        .ins-formules { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: .6rem; margin: .4rem 0 1rem; }
        .ins-f { position: relative; display: block; border: 1.5px solid var(--border, #e2e8f0); border-radius: 12px; padding: .8rem .9rem; cursor: pointer; background: #fff; }
        .ins-f input { position: absolute; opacity: 0; pointer-events: none; }
        .ins-f:has(input:checked) { border-color: var(--primary, #4a6741); box-shadow: 0 0 0 3px rgba(74,103,65,.15); }
        .ins-f:has(input:focus-visible) { outline: 2px solid var(--primary, #4a6741); outline-offset: 2px; }
        .ins-f strong { display: block; font-size: 1.05rem; }
        .ins-f .prix { font-size: 1.2rem; font-weight: 600; margin-top: .2rem; }
        .ins-f .prix small { font-size: .8rem; font-weight: 400; color: var(--text-muted, #6b7280); }
        .ins-f .conseil { position: absolute; top: -.6rem; right: .6rem; background: var(--primary, #4a6741); color: #fff; font-size: .68rem; padding: .1rem .45rem; border-radius: 999px; }
        .ins-per { display: flex; gap: 1rem; flex-wrap: wrap; margin: -.4rem 0 1rem; }
        .ins-per label { display: inline-flex; gap: .35rem; align-items: center; cursor: pointer; }
        .ins-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 0 .8rem; }
        @media (max-width: 520px) { .ins-2 { grid-template-columns: 1fr; } }
        .ins-mdp { display: flex; gap: .5rem; }
        .ins-mdp .form-control { flex: 1; min-width: 0; }
        .ins-hp { position: absolute; left: -9999px; width: 1px; height: 1px; overflow: hidden; }
        .ins-note { background: var(--bg-soft, #f4f6f1); border-radius: 10px; padding: .7rem .9rem; font-size: .9rem; margin-bottom: 1rem; }
    </style>
</head>
<body>
<div class="login-page">
    <div class="login-card ins-card animate-in">
        <div class="brand">
            <h1><img src="<?= APP_URL ?>/assets/img/logo.svg" alt="NaturoVisio" width="250" height="42"></h1>
            <div class="leaf-accent"></div>
            <p><?= $offert ? 'Votre essai offert' : 'Créer mon espace praticien' ?></p>
        </div>

        <?php if ($essaiRefus !== null): ?>
            <div class="alert alert-warning" role="alert"><span><?= e($essaiRefus) ?></span></div>
            <p>Vous avez déjà créé votre compte avec ce lien ? <a href="<?= url('login') ?>">Connectez-vous</a>.</p>
            <p>Sinon, demandez un nouveau lien : <a href="mailto:<?= e($contact) ?>?subject=<?= rawurlencode('Mon lien d\'essai NaturoVisio') ?>"><?= e($contact) ?></a></p>
            <?php if ($ouvert): ?><p class="text-sm"><a href="<?= url('inscription') ?>">Créer un compte sans ce lien</a></p><?php endif; ?>
        <?php elseif (!$ouvert): ?>
            <p>Les inscriptions en ligne ne sont pas encore ouvertes.</p>
            <p>Écrivez-nous pour recevoir votre accès d'essai : <a href="mailto:<?= e($contact) ?>?subject=<?= rawurlencode('Inscription NaturoVisio') ?>"><?= e($contact) ?></a></p>
            <p class="text-sm"><a href="<?= url('login') ?>">J'ai déjà un compte</a></p>
        <?php else: ?>

        <ol class="dem-etapes" aria-label="Étapes de l'inscription">
            <li class="ici" aria-current="step"><span>1</span>Compte</li>
            <?php if ($stripe): ?><li><span>2</span><?= $cfg['essai_jours'] > 0 ? 'Essai gratuit' : 'Paiement' ?></li><?php endif; ?>
            <li><span><?= $stripe ? 3 : 2 ?></span>Configuration</li>
        </ol>
        <?php if ($erreur): ?><div class="alert alert-error" role="alert"><?= e($erreur) ?></div><?php endif; ?>
        <?php if ($apercu): ?><div class="alert alert-info"><span>Aperçu : voici ce que verra la personne invitée. <a href="<?= url('admin-codes', ['voir' => $essai['id']]) ?>">Retour au lien</a></span></div><?php endif; ?>
        <?php if ($offert): ?>
            <div class="ins-note"><strong><?= !empty($essai['invite_prenom']) ? e($essai['invite_prenom']) . ', v' : 'V' ?>ous avez <?= (int)$essai['duree_jours'] ?> jour<?= $essai['duree_jours'] > 1 ? 's' : '' ?> pour essayer NaturoVisio<?= essaiFormule($essai) !== '' ? ', formule ' . e($noms[$formule]) : '' ?>.</strong>
                Aucune carte bancaire. À la fin, rien n'est prélevé : vous choisissez de continuer ou non.</div>
        <?php elseif ($cfg['message_accueil']): ?><div class="ins-note"><?= nl2br(e($cfg['message_accueil'])) ?></div><?php endif; ?>

        <form method="POST" action="<?= url('inscription') ?>">
            <input type="hidden" name="action" value="inscription">
            <input type="hidden" name="jeton" value="<?= e($_SESSION['inscription_jeton']) ?>">
            <div class="ins-hp" aria-hidden="true"><label>Site web <input type="text" name="site_web" tabindex="-1" autocomplete="off"></label></div>

            <?php if ($offert): ?>
            <input type="hidden" name="essai" value="<?= e($essai['code']) ?>">
            <?php else: ?>
            <label class="form-label">Votre formule</label>
            <div class="ins-formules" role="radiogroup">
                <?php foreach ($proposees as $fk => $pers): ?>
                    <label class="ins-f">
                        <input type="radio" name="formule" value="<?= e($fk) ?>" <?= $fk === $formule ? 'checked' : '' ?>>
                        <?php if ($fk === $cfg['formule_conseillee'] && count($proposees) > 1): ?><span class="conseil">La plus choisie</span><?php endif; ?>
                        <strong><?= e($noms[$fk] ?? $fk) ?></strong>
                        <span class="prix" data-mensuel="<?= e($euros(aboMontant($fk, 'mensuel'))) ?>" data-annuel="<?= in_array('annuel', $pers, true) ? e($euros(aboMontant($fk, 'annuel'))) : '' ?>">
                            <?= e($euros(aboMontant($fk, $periodicite === 'annuel' && in_array('annuel', $pers, true) ? 'annuel' : 'mensuel'))) ?>
                            <small><?= $periodicite === 'annuel' && in_array('annuel', $pers, true) ? '/ an' : '/ mois' ?></small>
                        </span>
                    </label>
                <?php endforeach; ?>
            </div>
            <?php if (count($cfg['periodicites']) > 1): ?>
                <div class="ins-per">
                    <label><input type="radio" name="periodicite" value="mensuel" <?= $periodicite === 'mensuel' ? 'checked' : '' ?>> Mensuel, sans engagement</label>
                    <label><input type="radio" name="periodicite" value="annuel" <?= $periodicite === 'annuel' ? 'checked' : '' ?>> Annuel (deux mois offerts)</label>
                </div>
            <?php else: ?>
                <input type="hidden" name="periodicite" value="<?= e($cfg['periodicites'][0]) ?>">
            <?php endif; ?>
            <p class="text-sm text-muted" style="margin:-.4rem 0 1rem"><a href="<?= SITE_PUBLIC_URL ?>/praticiens#formules" target="_blank" rel="noopener">Comparer les formules</a> · TVA non applicable (art. 293 B du CGI).</p>
            <?php endif; ?>

            <div class="ins-2">
                <div class="form-group">
                    <label class="form-label" for="i-prenom">Prénom</label>
                    <input id="i-prenom" type="text" name="prenom" class="form-control" value="<?= e($v['prenom']) ?>" maxlength="100" autocomplete="given-name" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="i-nom">Nom</label>
                    <input id="i-nom" type="text" name="nom" class="form-control" value="<?= e($v['nom']) ?>" maxlength="100" autocomplete="family-name" required>
                </div>
            </div>
            <div class="form-group">
                <label class="form-label" for="i-email">E-mail professionnel</label>
                <input id="i-email" type="email" name="email" class="form-control" value="<?= e($v['email']) ?>" maxlength="255" autocomplete="email" required>
            </div>
            <div class="form-group">
                <label class="form-label" for="i-mdp">Mot de passe</label>
                <div class="ins-mdp">
                    <input id="i-mdp" type="password" name="password" class="form-control" minlength="10" autocomplete="new-password" required>
                    <button type="button" class="btn btn-secondary" id="i-voir" aria-controls="i-mdp" aria-pressed="false">Afficher</button>
                </div>
                <p class="form-hint">10 caractères minimum. Vous vous connecterez avec votre e-mail et ce mot de passe.</p>
            </div>

            <label style="display:flex;gap:.5rem;align-items:flex-start;margin:.25rem 0 1rem;cursor:pointer;font-size:.92rem">
                <input type="checkbox" name="conditions" value="1" required style="width:18px;height:18px;margin-top:.15rem">
                <span>J'accepte les <a href="<?= e($conditions) ?>" target="_blank" rel="noopener">conditions d'utilisation et de vente</a> de NaturoVisio et le <a href="<?= SITE_PUBLIC_URL ?>/contrat-donnees" target="_blank" rel="noopener">contrat sur les données</a>, et je m'inscris en tant que professionnel(le). <a href="<?= SITE_PUBLIC_URL ?>/confidentialite" target="_blank" rel="noopener">Confidentialité</a></span>
            </label>

            <?php if ($offert): ?>
            <p class="text-sm text-muted" style="margin:0 0 1rem">Pour découvrir l'appli, commencez avec un client inventé plutôt qu'un vrai dossier.</p>
            <?php else: ?>
            <div class="ins-note">
                <?php if ($stripe && $cfg['essai_jours'] > 0): ?>
                    <strong><?= (int)$cfg['essai_jours'] ?> jours d'essai gratuit.</strong>
                    <?= $cfg['carte_a_l_essai']
                        ? 'Vous enregistrez votre carte à l\'étape suivante, sur la page sécurisée de Stripe : rien n\'est prélevé avant la fin de l\'essai, et vous pouvez résilier à tout moment depuis votre espace.'
                        : 'Aucune carte demandée maintenant : vous l\'ajouterez avant la fin de l\'essai pour continuer.' ?>
                <?php elseif ($stripe): ?>
                    Paiement à l'étape suivante, sur la page sécurisée de Stripe. Sans engagement en mensuel : résiliation à tout moment depuis votre espace.
                <?php elseif ($cfg['essai_jours'] > 0): ?>
                    <strong><?= (int)$cfg['essai_jours'] ?> jours d'essai gratuit</strong>, sans carte bancaire.
                <?php else: ?>
                    Vous choisirez votre mode de paiement une fois le compte créé.
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <button type="submit" class="btn btn-primary btn-block btn-lg"<?= $apercu ? ' disabled' : '' ?>>
                <?= $offert ? 'Commencer mon essai' : ($stripe ? 'Créer mon compte et continuer' : 'Créer mon compte') ?>
            </button>
        </form>
        <p class="text-center text-sm" style="margin-top:1.25rem"><a href="<?= url('login') ?>">J'ai déjà un compte</a></p>
        <?php endif; ?>
        <?= liensLegaux() ?>
    </div>
</div>
<script>
var voir = document.getElementById('i-voir');
if (voir) voir.addEventListener('click', function () {
    var c = document.getElementById('i-mdp'), montre = c.type === 'password';
    c.type = montre ? 'text' : 'password';
    voir.textContent = montre ? 'Masquer' : 'Afficher';
    voir.setAttribute('aria-pressed', montre ? 'true' : 'false');
});
// Prix affichés selon le paiement mensuel ou annuel
document.querySelectorAll('input[name=periodicite]').forEach(function (r) {
    r.addEventListener('change', function () {
        var an = r.value === 'annuel';
        document.querySelectorAll('.ins-f .prix').forEach(function (p) {
            var a = p.getAttribute('data-annuel'), m = an && a ? a : p.getAttribute('data-mensuel');
            p.firstChild.textContent = m + ' ';
            p.querySelector('small').textContent = an && a ? '/ an' : (an ? '/ mois (pas d\'annuel)' : '/ mois');
        });
    });
});
</script>
</body>
</html>
