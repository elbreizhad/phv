<?php
/**
 * Réglages du praticien : une seule page de listes groupées (façon iOS).
 * Chaque ligne montre l'état actuel et ouvre sa rubrique ; les rubriques
 * simples (&rub=…) sont ici, les autres ont leur page (paiements, sécurité…).
 */
require_once __DIR__ . '/../data/demarrage.php';
require_once __DIR__ . '/../data/ia-quota.php';
require_once __DIR__ . '/../data/reservation-reglages.php';

$db = getDB();
$userId = currentUserId();
$rubriques = ['profil' => 'Profil', 'cabinet' => 'Cabinet et factures', 'seances' => 'Séances et tarifs', 'seance' => 'Séance', 'agenda' => 'Agenda'];
$rub = (string)getGet('rub');
if (!isset($rubriques[$rub]) || !empty($lectureSeule)) {
    $rub = ''; // accès terminé : la liste reste visible, les rubriques sont fermées
}
$seanceId = (int)getGet('id');

$st = $db->prepare('SELECT * FROM users WHERE id = ?');
$st->execute([$userId]);
$user = $st->fetch() ?: [];
$st = $db->prepare('SELECT * FROM user_settings WHERE user_id = ?');
$st->execute([$userId]);
$reg = $st->fetch() ?: [];
$pp = null;
try {
    $st = $db->prepare('SELECT publie, siret FROM praticien_pages WHERE user_id = ?');
    $st->execute([$userId]);
    $pp = $st->fetch() ?: null;
} catch (PDOException $e) {
    // table créée au prochain déploiement
}

$reservation = isAdmin() || formuleAuMoins($userId, 'pro'); // réservation en ligne : Pro et Premium

// --- Enregistrement d'une rubrique (saisie gardée si elle est refusée)
$erreur = '';
$saisie = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $rub !== '' && in_array(getPost('action'), ['reglage', 'reglage-supprimer'], true)) {
    $saisie = $_POST;
    $t = static fn(string $k, int $max) => mb_substr(trim((string)(is_string($_POST[$k] ?? null) ? $_POST[$k] : '')), 0, $max);
    try {
        $retour = [];
        switch ($rub) {
            case 'cabinet':
                demarrageCabinet($db, $userId, $_POST, false);
                break;
            case 'profil':
                $email = $t('email', 255);
                if ($t('prenom', 100) === '' || $t('nom', 100) === '') {
                    throw new RuntimeException('Indiquez votre prénom et votre nom.');
                }
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    throw new RuntimeException('Indiquez une adresse e-mail valide : elle sert à vous connecter.');
                }
                $st = $db->prepare('SELECT 1 FROM users WHERE email = ? AND id <> ? LIMIT 1');
                $st->execute([$email, $userId]);
                if ($st->fetch() && mb_strtolower($email) !== mb_strtolower((string)$user['email'])) {
                    throw new RuntimeException('Cette adresse e-mail est déjà utilisée par un autre compte.');
                }
                // L'e-mail ouvre le compte (mot de passe oublié) : le changer demande le mot de passe
                $ancienEmail = (string)$user['email'];
                $emailChange = mb_strtolower($email) !== mb_strtolower($ancienEmail);
                if ($emailChange) {
                    require_once __DIR__ . '/../data/comptes.php';
                    if (loginBloque($db, (string)$user['username'])) {
                        throw new RuntimeException('Trop de tentatives : réessayez dans un quart d\'heure.');
                    }
                    if (!password_verify(is_string($_POST['mdp_actuel'] ?? null) ? trim($_POST['mdp_actuel']) : '', (string)$user['password_hash'])) {
                        loginEchec($db, (string)$user['username']);
                        throw new RuntimeException('Pour changer d\'e-mail, saisissez votre mot de passe actuel.');
                    }
                }
                $db->prepare('UPDATE users SET prenom = ?, nom = ?, email = ? WHERE id = ?')->execute([$t('prenom', 100), $t('nom', 100), $email, $userId]);
                if ($emailChange) {
                    require_once __DIR__ . '/../data/email.php';
                    // un lien « mot de passe oublié » parti à l'ancienne adresse ne vaut plus rien
                    $db->prepare('UPDATE users SET reset_hash = NULL, reset_expire = NULL WHERE id = ?')->execute([$userId]);
                    emailEnvoyer($ancienEmail, 'Votre adresse de connexion a changé', emailGabarit('Adresse de connexion changée', [
                        'Bonjour ' . $t('prenom', 100) . ',',
                        'L\'adresse e-mail de votre compte ' . APP_NAME . ' vient d\'être remplacée par une autre. Ce message est le dernier envoyé ici.',
                    ], null, 'Si ce n\'est pas vous, répondez tout de suite à ce message : nous bloquerons le compte.'));
                }
                $_SESSION['user_prenom'] = $t('prenom', 100);
                $_SESSION['user_nom'] = $t('nom', 100);
                break;
            case 'agenda':
                [$debut, $fin, $duree] = [$t('debut', 5), $t('fin', 5), (int)$t('duree', 4)];
                if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $debut) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $fin) || $debut >= $fin) {
                    throw new RuntimeException('Vérifiez vos horaires : la fin de journée doit être après le début.');
                }
                if ($duree < 5 || $duree > 480) {
                    throw new RuntimeException('La durée d\'un rendez-vous doit être entre 5 et 480 minutes.');
                }
                demarrageReglages($db, $userId, ['premiere_heure_agenda' => $debut, 'derniere_heure_agenda' => $fin, 'duree_rdv_defaut' => $duree]);
                break;
            case 'seance':
                $retour = ['rub' => 'seances'];
                if (getPost('action') === 'reglage-supprimer') {
                    $db->prepare('DELETE FROM prestations WHERE id = ? AND user_id = ?')->execute([$seanceId, $userId]);
                    flashSet('success', 'Séance supprimée.');
                    redirect('parametres', $retour);
                }
                $v = resaPrestationLire(['nom' => $t('nom', 255), 'description' => $t('description', 1000), 'duree' => (int)$t('duree', 4), 'tarif' => $t('tarif', 20), 'pause' => (int)$t('pause', 4),
                    'lieux' => array_values(array_intersect(array_keys(RESA_LIEUX), (array)($_POST['lieux'] ?? []))), 'public' => isset(RESA_PUBLICS[$t('public', 10)]) ? $t('public', 10) : 'tous',
                    'reservable' => $reservation && !empty($_POST['reservable'])]);
                if (!$reservation) { // formule sans réservation en ligne : ses réglages ne bougent pas
                    $v = array_diff_key($v, ['pause_minutes' => 1, 'lieux' => 1, 'public_vise' => 1, 'reservable' => 1]);
                }
                resaPrestationEnregistrer($db, $userId, $seanceId, $v);
                break;
        }
        flashSet('success', 'Enregistré.');
        redirect('parametres', $retour);
    } catch (PDOException $e) {
        error_log('Réglages (' . $rub . ') : ' . $e->getMessage());
        $erreur = 'Enregistrement impossible pour le moment. Réessayez dans quelques minutes.';
    } catch (RuntimeException $e) {
        $erreur = messageErreur($e);
    }
}
$val = static fn(string $k, $defaut): string => $saisie ? (is_string($saisie[$k] ?? null) ? $saisie[$k] : '') : (string)$defaut;

$st = $db->prepare('SELECT * FROM prestations WHERE user_id = ? AND actif = 1 ORDER BY id');
$st->execute([$userId]);
$seances = $st->fetchAll();
$euros = static fn($v) => (float)$v > 0 ? preg_replace('/,00$/', '', number_format((float)$v, 2, ',', ' ')) . ' €' : 'Offerte';
$debut = substr((string)($reg['premiere_heure_agenda'] ?? '08:00'), 0, 5);
$fin = substr((string)($reg['derniere_heure_agenda'] ?? '20:00'), 0, 5);

if ($rub !== ''):
    $seance = null;
    if ($rub === 'seance' && $seanceId) {
        foreach ($seances as $s) {
            $seance = (int)$s['id'] === $seanceId ? $s : $seance;
        }
        if (!$seance) {
            redirect('parametres', ['rub' => 'seances']);
        }
    }
    $titre = $rub === 'seance' ? ($seance ? 'Modifier la séance' : 'Nouvelle séance') : $rubriques[$rub];
?>
<div class="ios">
    <?= reglagesRetour($rub === 'seance' ? 'seances' : '') ?>
    <h1><?= e($titre) ?></h1>
    <?php if ($erreur): ?><div class="alert alert-error mb-2" role="alert"><?= e($erreur) ?></div><?php endif; ?>

<?php if ($rub === 'seances'): ?>
    <div class="ios-groupe">
        <?php foreach ($seances as $s): ?>
        <a class="ios-ligne" href="<?= url('parametres', ['rub' => 'seance', 'id' => $s['id']]) ?>">
            <span class="ios-nom"><?= e($s['nom']) ?><small><?= demarrageDuree((int)$s['duree_minutes']) ?></small></span><span class="ios-val"><?= e($euros($s['tarif'])) ?></span><i class="ios-fl"></i></a>
        <?php endforeach; ?>
        <a class="ios-ligne ios-action" href="<?= url('parametres', ['rub' => 'seance']) ?>">Ajouter une séance</a>
    </div>
    <p class="ios-note">Vos séances se proposent dans les factures et les demandes de règlement. <?php if ($reservation): ?>Vos clients peuvent aussi les réserver en ligne : <a href="<?= url('reservation') ?>">horaires et règles</a>.<?php endif; ?></p>

<?php else: ?>
    <form method="POST" action="<?= url('parametres', ['rub' => $rub] + ($seanceId && $rub === 'seance' ? ['id' => $seanceId] : [])) ?>" novalidate>
        <input type="hidden" name="action" value="reglage">
        <?php if ($rub === 'profil'): ?>
        <div class="ios-groupe">
            <?= reglagesChamp('prenom', 'Prénom', $val('prenom', $user['prenom']), 'maxlength="100" autocomplete="given-name"') ?>
            <?= reglagesChamp('nom', 'Nom', $val('nom', $user['nom']), 'maxlength="100" autocomplete="family-name"') ?>
            <?= reglagesChamp('email', 'E-mail', $val('email', $user['email']), 'maxlength="255" autocomplete="email"', 'email') ?>
            <?= reglagesChamp('mdp_actuel', 'Mot de passe actuel', '', 'maxlength="200" autocomplete="current-password" placeholder="Si l\'e-mail change"', 'password') ?>
        </div>
        <p class="ios-note">Cet e-mail sert à vous connecter et à recevoir les messages de l'appli : pour le changer, saisissez aussi votre mot de passe. Celui que voient vos clients se règle dans « Cabinet et factures ».</p>

        <?php elseif ($rub === 'cabinet'): ?>
        <h2>Coordonnées</h2>
        <div class="ios-groupe">
            <?= reglagesChamp('nom_cabinet', 'Nom du cabinet', $val('nom_cabinet', $reg['nom_cabinet'] ?? ''), 'maxlength="255" placeholder="' . e(trim($user['prenom'] . ' ' . $user['nom'])) . '"') ?>
            <?php $adr = adresseCabinet($reg, $user); ?>
            <?= reglagesChamp('rue_cabinet', 'Adresse', $val('rue_cabinet', preg_replace('/\s*\R\s*/u', ', ', $adr['rue'])), 'maxlength="255" autocomplete="street-address" placeholder="Numéro et rue"') ?>
            <?= reglagesChamp('code_postal_cabinet', 'Code postal', $val('code_postal_cabinet', $adr['code_postal']), 'maxlength="6" inputmode="numeric" autocomplete="postal-code" placeholder="27000"') ?>
            <?= reglagesChamp('ville_cabinet', 'Ville', $val('ville_cabinet', $adr['ville']), 'maxlength="100" autocomplete="address-level2"') ?>
            <?= reglagesChamp('telephone_cabinet', 'Téléphone', $val('telephone_cabinet', ($reg['telephone_cabinet'] ?? '') ?: ($user['telephone'] ?? '')), 'maxlength="20" autocomplete="tel"', 'tel') ?>
            <?= reglagesChamp('email_cabinet', 'E-mail', $val('email_cabinet', ($reg['email_cabinet'] ?? '') ?: ($user['email'] ?? '')), 'maxlength="255"', 'email') ?>
            <?= reglagesChamp('site_web', 'Site web', $val('site_web', $reg['site_web'] ?? ''), 'maxlength="255" placeholder="Facultatif"', 'url') ?>
        </div>
        <p class="ios-note">Une seule saisie : ces coordonnées sont reprises sur vos factures et vos PHV.</p>
        <h2>Factures</h2>
        <div class="ios-groupe">
            <?= reglagesChamp('siret', 'SIRET', $val('siret', ($reg['siret'] ?? '') ?: (($user['siret'] ?? '') ?: ($pp['siret'] ?? ''))), 'maxlength="20" inputmode="numeric" placeholder="14 chiffres"') ?>
            <label class="ios-ligne ios-champ ios-haut"><span>Mentions en bas de facture</span><textarea name="mentions_facture" rows="3" maxlength="2000"><?= e($val('mentions_facture', factureMentionsDefaut($reg['mentions_facture'] ?? ''))) ?></textarea></label>
        </div>
        <p class="ios-note">L'adresse et le SIRET sont obligatoires pour émettre une facture. En entreprise individuelle (micro-entreprise comprise), la mention « EI » ou « Entrepreneur individuel » doit accompagner votre nom : ajoutez-la dans « Nom du cabinet », par exemple « Camille Martin EI ».</p>

        <?php elseif ($rub === 'agenda'): ?>
        <div class="ios-groupe">
            <?= reglagesChamp('debut', 'Début de journée', $val('debut', $debut), '', 'time') ?>
            <?= reglagesChamp('fin', 'Fin de journée', $val('fin', $fin), '', 'time') ?>
            <?= reglagesChamp('duree', 'Durée d\'un rendez-vous (min)', $val('duree', reglagesDureeRdv($db, $userId)), 'min="5" max="480" step="5"', 'number') ?>
        </div>
        <p class="ios-note">La durée est proposée pour un suivi, une téléconsultation ou un autre rendez-vous. Une première consultation reste à <?= demarrageDuree(RDV_TYPES['premiere_consultation']['duree']) ?>, un appel à <?= demarrageDuree(RDV_TYPES['telephone']['duree']) ?>. Vous pouvez la changer à chaque rendez-vous.</p>

        <?php elseif ($rub === 'seance'): ?>
        <div class="ios-groupe">
            <?= reglagesChamp('nom', 'Nom', $val('nom', $seance['nom'] ?? ''), 'maxlength="255" placeholder="Séance de suivi"') ?>
            <?= reglagesChamp('duree', 'Durée (min)', $val('duree', $seance['duree_minutes'] ?? 60), 'min="5" max="480" step="5"', 'number') ?>
            <?= reglagesChamp('tarif', 'Tarif (€)', $val('tarif', $seance ? preg_replace('/,00$/', '', number_format((float)$seance['tarif'], 2, ',', '')) : ''), 'inputmode="decimal" maxlength="12" placeholder="70"') ?>
            <?= reglagesChamp('description', 'Description', $val('description', $seance['description'] ?? ''), 'maxlength="1000" placeholder="Facultatif"') ?>
        </div>
        <?php if ($reservation):
            $lieuxS = $saisie ? (array)($saisie['lieux'] ?? []) : (array_filter(explode(',', (string)($seance['lieux'] ?? ''))) ?: resaLieuxDefaut($db, $userId)); ?>
        <h2>Réservation en ligne</h2>
        <div class="ios-groupe">
            <?= reglagesInter('agenda', '#2e7d32', 'Réservable en ligne', 'reservable', $saisie ? !empty($saisie['reservable']) : (bool)($seance['reservable'] ?? 1)) ?>
            <div class="ios-ligne rh-lieux" role="group" aria-label="Où"><span class="rh-lib">Où</span><span class="rh-puces"><?php foreach (RESA_LIEUX as $k => $l): ?><label><input type="checkbox" name="lieux[]" value="<?= $k ?>"<?= in_array($k, $lieuxS, true) ? ' checked' : '' ?>> <?= $l ?></label><?php endforeach; ?></span></div>
            <?= reglagesListe('public', 'Pour qui', RESA_PUBLICS, $val('public', $seance['public_vise'] ?? 'tous')) ?>
            <?= reglagesChamp('pause', 'Temps après (min)', $val('pause', $seance['pause_minutes'] ?? 0), 'min="0" max="240" step="5"', 'number') ?>
        </div>
        <p class="ios-note">Le temps après la séance (notes, programme, aération) est gardé libre dans votre agenda, sans être montré au client.</p>
        <?php endif; ?>
        <?php endif; ?>
        <button type="submit" class="btn btn-primary btn-lg ios-ok">Enregistrer</button>
    </form>
    <?php if ($seance): ?>
    <form method="POST" action="<?= url('parametres', ['rub' => 'seance', 'id' => $seanceId]) ?>" onsubmit="return confirm('Supprimer cette séance ? Vos factures déjà faites ne changent pas.')">
        <input type="hidden" name="action" value="reglage-supprimer">
        <div class="ios-groupe"><button type="submit" class="ios-ligne ios-action ios-rouge">Supprimer la séance</button></div>
    </form>
    <?php endif; ?>
<?php endif; ?>
</div>

<?php else:
// --- La liste des réglages, avec l'état de chacun
$em = factureEmetteur($db, $userId);
$modes = [];
try {
    $courts = ['stripe' => 'Carte', 'lien' => 'Lien', 'virement' => 'Virement', 'sur_place' => 'Au cabinet'];
    $modes = array_values(array_intersect_key($courts, array_flip(payPraticien($db, $userId)['modes'])));
} catch (PDOException $e) {
    // tables créées au prochain déploiement
}
$st = $db->prepare('SELECT COUNT(*) FROM phv_modeles WHERE user_id = ?');
try {
    $st->execute([$userId]);
    $nbModeles = (int)$st->fetchColumn();
} catch (PDOException $e) {
    $nbModeles = 0;
}
$etapes = demarrageEtapes($db, $userId);
$reste = array_column(array_filter($etapes, fn($x) => !$x['fait'] && !$x['facultatif']), 'titre');
$pro = isAdmin() || formuleAuMoins($userId, 'pro');
$abo = getSubscription($userId);
$formule = formulesListe()[formuleDe($userId)] ?? '';
$aboTexte = isAdmin() ? 'Administrateur' : (!empty($lectureSeule) ? 'Terminé' : $formule . (($abo['statut'] ?? '') === 'essai' ? ', essai' : ''));
$solde = $pro ? iaSolde($db, $userId) : null;
$totp = !empty($user['totp_cle']);
$manque = $em['adresse'] === '' || $em['siret'] === '';
?>
<div class="ios">
    <h1>Réglages</h1>
    <?php if (!empty($lectureSeule)): ?><div class="alert alert-warning mb-2"><span><?= abonnementJamais((int)$userId) ? 'Vous n\'avez pas encore d\'abonnement.' : 'Votre accès est terminé : vos réglages sont conservés.' ?> <a href="<?= url('abonnement') ?>">Choisir une formule</a> pour les modifier.</span></div><?php endif; ?>

    <div class="ios-groupe">
        <a class="ios-ligne ios-profil" href="<?= url('parametres', ['rub' => 'profil']) ?>">
            <span class="ios-avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr((string)$user['prenom'], 0, 1) . mb_substr((string)$user['nom'], 0, 1))) ?></span>
            <span class="ios-nom"><strong><?= e(trim($user['prenom'] . ' ' . $user['nom'])) ?></strong><small><?= e((string)$user['email']) ?></small></span><i class="ios-fl"></i></a>
        <?php if ($reste && empty($lectureSeule)): ?>
        <?= reglagesLigne('guide', '#c4704b', 'Terminer la configuration', count($reste) . ' étape' . (count($reste) > 1 ? 's' : ''), url('demarrage'), true) ?>
        <?php endif; ?>
    </div>

    <h2 id="activite">Mon activité</h2>
    <div class="ios-groupe">
        <?= reglagesLigne('cabinet', '#4a6741', 'Cabinet et factures', $manque ? 'À compléter' : (string)($reg['nom_cabinet'] ?? ''), url('parametres', ['rub' => 'cabinet']), $manque) ?>
        <?= reglagesLigne('seances', '#b8863b', 'Séances et tarifs', $seances ? count($seances) . ' séance' . (count($seances) > 1 ? 's' : '') : 'À remplir', url('parametres', ['rub' => 'seances']), !$seances) ?>
        <?= reglagesLigne('agenda', '#b54a3a', 'Agenda', $debut . ' – ' . $fin, url('parametres', ['rub' => 'agenda'])) ?>
        <?php if ($pro):
            try {
                $resaEtat = resaOuverte($db, $userId) ? 'Activée' : (resaHoraires($db, $userId) ? 'Désactivée' : 'À régler');
            } catch (PDOException $e) {
                $resaEtat = ''; // tables créées à la prochaine mise à niveau
            } ?>
        <?= reglagesLigne('attente', '#2e7d32', 'Réservation en ligne', $resaEtat, url('reservation')) ?>
        <?php endif; ?>
        <?= reglagesLigne('paiements', '#4a7a9b', 'Moyens de paiement', $modes ? (count($modes) > 2 ? count($modes) . ' moyens' : implode(', ', $modes)) : 'À choisir', url('paiements'), !$modes) ?>
    </div>

    <?php if (array_key_exists('auto_rappel', $user)): ?>
    <h2 id="envois">Envois automatiques</h2>
    <form method="POST" action="<?= url('parametres') ?>" data-inter>
        <input type="hidden" name="action" value="automatismes-reglages">
        <div class="ios-groupe">
            <?= reglagesInter('rappel', '#c4704b', 'Rappel la veille', 'auto_rappel', !empty($user['auto_rappel']), !empty($lectureSeule)) ?>
            <?php if (array_key_exists('auto_avant', $user)): ?><?= reglagesInter('suivi', '#4a7a9b', 'Questionnaire avant la séance', 'auto_avant', !empty($user['auto_avant']), !empty($lectureSeule)) ?><?php endif; ?>
            <?= reglagesInter('suivi', '#6b4a9b', 'Suivi à J+7 et J+21', 'auto_suivi', !empty($user['auto_suivi']), !empty($lectureSeule)) ?>
        </div>
        <noscript><button type="submit" class="btn btn-secondary btn-sm">Enregistrer</button></noscript>
        <p class="ios-note" role="status">Envoyés par e-mail à votre nom avant un rendez-vous ou après le partage du PHV, aux clients qui ont une adresse dans leur fiche. Le questionnaire avant la séance part dans les trois jours qui précèdent le rendez-vous ; le suivi est un court questionnaire.</p>
    </form>
    <?php endif; ?>

    <h2 id="image">Mon image</h2>
    <div class="ios-groupe">
        <?= $pro ? reglagesLigne('page', '#4a7a9b', 'Ma page publique', !$pp ? 'À créer' : ($pp['publie'] ? (!empty($lectureSeule) ? 'Masquée' : 'En ligne') : 'Brouillon'), url('ma-page-publique')) : reglagesLigne('page', '#8b9382', 'Ma page publique', 'Formule Pro', url('abonnement')) ?>
        <?= reglagesLigne('phv', '#4a6741', 'Modèles de PHV', $nbModeles ? $nbModeles . ' modèle' . ($nbModeles > 1 ? 's' : '') : 'Logo, couleurs', url('phv-modeles')) ?>
    </div>

    <h2 id="compte">Mon compte</h2>
    <div class="ios-groupe">
        <?= reglagesLigne('abo', '#b8863b', 'Abonnement', $aboTexte, url('abonnement')) ?>
        <?php if ($solde): ?><?= reglagesLigne('ia', '#6b4a9b', 'Crédits IA', $solde['mois'] ? ($solde['reste_mois'] + $solde['achetes']) . ' restants' : 'Sans limite', url('abonnement') . '#ia-credits') ?><?php endif; ?>
        <?= reglagesLigne('securite', '#5c6553', 'Sécurité', $totp ? 'Double authentification' : 'Mot de passe', url('securite')) ?>
        <?= reglagesLigne('export', '#4a7a9b', 'Exporter mes données', 'ZIP', url('export-complet')) ?>
    </div>

    <h2 id="legal">Informations légales et RGPD</h2>
    <div class="ios-groupe">
        <?php foreach (array_map(null, array_keys(textesLegaux()), textesLegaux(), [['guide', '#5c6553'], ['securite', '#4a6741'], ['suivi', '#b8863b'], ['praticiens', '#4a7a9b']]) as [$legalUrl, $legalNom, [$legalIc, $legalCoul]]) {
            echo reglagesLigne($legalIc, $legalCoul, $legalNom, '', $legalUrl, false, true);
        } ?>
    </div>

    <div class="ios-groupe">
        <?= reglagesLigne('guide', '#4a6741', 'Configuration guidée', '', url('demarrage', ['etape' => 'cabinet'])) ?>
        <?= reglagesLigne('aide', '#5c6553', 'Aide', '', url('aide')) ?>
    </div>
    <div class="ios-groupe"><a class="ios-ligne ios-action ios-rouge" href="<?= url('logout') ?>">Se déconnecter</a></div>
</div>
<?php endif; ?>
