<?php
/**
 * Réglages du praticien : une seule page de listes groupées (façon iOS).
 * Chaque ligne montre l'état actuel et ouvre sa rubrique ; les rubriques
 * simples (&rub=…) sont ici, les autres ont leur page (paiements, sécurité…).
 */
require_once __DIR__ . '/../data/demarrage.php';
require_once __DIR__ . '/../data/ia-quota.php';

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
                $db->prepare('UPDATE users SET prenom = ?, nom = ?, email = ? WHERE id = ?')->execute([$t('prenom', 100), $t('nom', 100), $email, $userId]);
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
                $tarif = reglagesTarif($t('tarif', 20));
                $duree = (int)$t('duree', 4);
                if ($t('nom', 255) === '') {
                    throw new RuntimeException('Donnez un nom à cette séance.');
                }
                if ($duree < 5 || $duree > 480) {
                    throw new RuntimeException('La durée doit être entre 5 et 480 minutes.');
                }
                if ($tarif === null) {
                    throw new RuntimeException('Tarif : écrivez un montant, par exemple 70 ou 62,50 (0 si la séance est offerte).');
                }
                $v = [$t('nom', 255), $t('description', 1000), $duree, $tarif];
                $seanceId
                    ? $db->prepare('UPDATE prestations SET nom = ?, description = ?, duree_minutes = ?, tarif = ? WHERE id = ? AND user_id = ?')->execute([...$v, $seanceId, $userId])
                    : $db->prepare('INSERT INTO prestations (nom, description, duree_minutes, tarif, user_id) VALUES (?, ?, ?, ?, ?)')->execute([...$v, $userId]);
                break;
        }
        flashSet('success', 'Enregistré.');
        redirect('parametres', $retour);
    } catch (PDOException $e) {
        error_log('Réglages (' . $rub . ') : ' . $e->getMessage());
        $erreur = 'Enregistrement impossible pour le moment. Réessayez dans quelques minutes.';
    } catch (RuntimeException $e) {
        $erreur = $e->getMessage();
    }
}
$val = static fn(string $k, $defaut): string => $saisie ? (is_string($saisie[$k] ?? null) ? $saisie[$k] : '') : (string)$defaut;

$st = $db->prepare('SELECT * FROM prestations WHERE user_id = ? AND actif = 1 ORDER BY id');
$st->execute([$userId]);
$seances = $st->fetchAll();
$euros = static fn($v) => (float)$v > 0 ? preg_replace('/,00$/', '', number_format((float)$v, 2, ',', ' ')) . ' €' : 'Offerte';
$debut = substr((string)($reg['premiere_heure_agenda'] ?? '08:00'), 0, 5);
$fin = substr((string)($reg['derniere_heure_agenda'] ?? '20:00'), 0, 5);

/** Champ d'une liste groupée : libellé à gauche, saisie à droite. */
$champ = static function (string $nom, string $libelle, string $valeur, string $attr = '', string $type = 'text'): string {
    return '<label class="ios-ligne ios-champ"><span>' . e($libelle) . '</span><input type="' . $type . '" name="' . $nom . '" value="' . e($valeur) . '" ' . $attr . '></label>';
};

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
    <p class="ios-note">Vos séances se proposent dans les factures et les demandes de règlement. Les tarifs de votre page publique se modifient dans son éditeur.</p>

<?php else: ?>
    <form method="POST" action="<?= url('parametres', ['rub' => $rub] + ($seanceId && $rub === 'seance' ? ['id' => $seanceId] : [])) ?>" novalidate>
        <input type="hidden" name="action" value="reglage">
        <?php if ($rub === 'profil'): ?>
        <div class="ios-groupe">
            <?= $champ('prenom', 'Prénom', $val('prenom', $user['prenom']), 'maxlength="100" autocomplete="given-name"') ?>
            <?= $champ('nom', 'Nom', $val('nom', $user['nom']), 'maxlength="100" autocomplete="family-name"') ?>
            <?= $champ('email', 'E-mail', $val('email', $user['email']), 'maxlength="255" autocomplete="email"', 'email') ?>
        </div>
        <p class="ios-note">Cet e-mail sert à vous connecter et à recevoir les messages de l'appli. Celui que voient vos clients se règle dans « Cabinet et factures ».</p>

        <?php elseif ($rub === 'cabinet'): ?>
        <h2>Coordonnées</h2>
        <div class="ios-groupe">
            <?= $champ('nom_cabinet', 'Nom du cabinet', $val('nom_cabinet', $reg['nom_cabinet'] ?? ''), 'maxlength="255" placeholder="' . e(trim($user['prenom'] . ' ' . $user['nom'])) . '"') ?>
            <?php $adr = adresseCabinet($reg, $user); ?>
            <?= $champ('rue_cabinet', 'Adresse', $val('rue_cabinet', preg_replace('/\s*\R\s*/u', ', ', $adr['rue'])), 'maxlength="255" autocomplete="street-address" placeholder="Numéro et rue"') ?>
            <?= $champ('code_postal_cabinet', 'Code postal', $val('code_postal_cabinet', $adr['code_postal']), 'maxlength="6" inputmode="numeric" autocomplete="postal-code" placeholder="27000"') ?>
            <?= $champ('ville_cabinet', 'Ville', $val('ville_cabinet', $adr['ville']), 'maxlength="100" autocomplete="address-level2"') ?>
            <?= $champ('telephone_cabinet', 'Téléphone', $val('telephone_cabinet', ($reg['telephone_cabinet'] ?? '') ?: ($user['telephone'] ?? '')), 'maxlength="20" autocomplete="tel"', 'tel') ?>
            <?= $champ('email_cabinet', 'E-mail', $val('email_cabinet', ($reg['email_cabinet'] ?? '') ?: ($user['email'] ?? '')), 'maxlength="255"', 'email') ?>
            <?= $champ('site_web', 'Site web', $val('site_web', $reg['site_web'] ?? ''), 'maxlength="255" placeholder="Facultatif"', 'url') ?>
        </div>
        <p class="ios-note">Une seule saisie : ces coordonnées sont reprises sur vos factures et vos PHV.</p>
        <h2>Factures</h2>
        <div class="ios-groupe">
            <?= $champ('siret', 'SIRET', $val('siret', ($reg['siret'] ?? '') ?: (($user['siret'] ?? '') ?: ($pp['siret'] ?? ''))), 'maxlength="20" inputmode="numeric" placeholder="14 chiffres"') ?>
            <label class="ios-ligne ios-champ ios-haut"><span>Mentions en bas de facture</span><textarea name="mentions_facture" rows="3" maxlength="2000"><?= e($val('mentions_facture', factureMentionsDefaut($reg['mentions_facture'] ?? ''))) ?></textarea></label>
        </div>
        <p class="ios-note">L'adresse et le SIRET sont obligatoires pour émettre une facture.</p>

        <?php elseif ($rub === 'agenda'): ?>
        <div class="ios-groupe">
            <?= $champ('debut', 'Début de journée', $val('debut', $debut), '', 'time') ?>
            <?= $champ('fin', 'Fin de journée', $val('fin', $fin), '', 'time') ?>
            <?= $champ('duree', 'Durée d\'un rendez-vous (min)', $val('duree', reglagesDureeRdv($db, $userId)), 'min="5" max="480" step="5"', 'number') ?>
        </div>
        <p class="ios-note">La durée est proposée pour un suivi, une téléconsultation ou un autre rendez-vous. Une première consultation reste à <?= demarrageDuree(RDV_TYPES['premiere_consultation']['duree']) ?>, un appel à <?= demarrageDuree(RDV_TYPES['telephone']['duree']) ?>. Vous pouvez la changer à chaque rendez-vous.</p>

        <?php elseif ($rub === 'seance'): ?>
        <div class="ios-groupe">
            <?= $champ('nom', 'Nom', $val('nom', $seance['nom'] ?? ''), 'maxlength="255" placeholder="Séance de suivi"') ?>
            <?= $champ('duree', 'Durée (min)', $val('duree', $seance['duree_minutes'] ?? 60), 'min="5" max="480" step="5"', 'number') ?>
            <?= $champ('tarif', 'Tarif (€)', $val('tarif', $seance ? preg_replace('/,00$/', '', number_format((float)$seance['tarif'], 2, ',', '')) : ''), 'inputmode="decimal" maxlength="12" placeholder="70"') ?>
            <?= $champ('description', 'Description', $val('description', $seance['description'] ?? ''), 'maxlength="1000" placeholder="Facultatif"') ?>
        </div>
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
$svg = [
    'cabinet' => '<path d="M3 21h18M5 21V8l7-5 7 5v13M9 21v-6h6v6"/>',
    'seances' => '<path d="M20.6 13.4l-7.2 7.2a2 2 0 0 1-2.8 0L2 12V2h10l8.6 8.6a2 2 0 0 1 0 2.8z"/><path d="M7 7h.01"/>',
    'agenda' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
    'paiements' => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/>',
    'rappel' => '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9M13.7 21a2 2 0 0 1-3.4 0"/>',
    'suivi' => '<path d="M4 4h16v16H4zM8 9h8M8 13h8M8 17h4"/>',
    'page' => '<circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15 15 0 0 1 0 20 15 15 0 0 1 0-20z"/>',
    'phv' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8M8 17h5"/>',
    'abo' => '<path d="M12 2l3 7 7 .6-5.3 4.7 1.6 7.2L12 17.8 5.700 21.500l1.600-7.200L2 9.600 9 9z"/>',
    'ia' => '<path d="M13 2L4 14h7l-1 8 9-12h-7z"/>',
    'securite' => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
    'export' => '<path d="M12 3v12M7 10l5 5 5-5M4 21h16"/>',
    'aide' => '<circle cx="12" cy="12" r="10"/><path d="M9.100 9a3 3 0 0 1 5.800 1c0 2-3 3-3 3M12 17h.01"/>',
    'guide' => '<path d="M9 11l3 3 8-8M20 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h9"/>',
];
$icone = static fn(string $k, string $c) => '<span class="ios-ic" style="background:' . $c . '" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . $svg[$k] . '</svg></span>';
$ligne = static function (string $ic, string $couleur, string $nom, string $valeur, string $lien, bool $alerte = false) use ($icone): string {
    return '<a class="ios-ligne" href="' . e($lien) . '">' . $icone($ic, $couleur) . '<span class="ios-nom">' . e($nom) . '</span><span class="ios-val' . ($alerte ? ' ios-alerte' : '') . '">' . e($valeur) . '</span><i class="ios-fl"></i></a>';
};
$inter = static function (string $ic, string $couleur, string $nom, string $champ, bool $coche) use ($icone, $lectureSeule): string {
    return '<label class="ios-ligne">' . $icone($ic, $couleur) . '<span class="ios-nom">' . e($nom) . '</span><input type="checkbox" role="switch" class="ios-inter" name="' . $champ . '" value="1"' . ($coche ? ' checked' : '') . (!empty($lectureSeule) ? ' disabled' : '') . '></label>';
};
?>
<div class="ios">
    <h1>Réglages</h1>
    <?php if (!empty($lectureSeule)): ?><div class="alert alert-warning mb-2"><span>Votre accès est terminé : vos réglages sont conservés. <a href="<?= url('abonnement') ?>">Choisir une formule</a> pour les modifier.</span></div><?php endif; ?>

    <div class="ios-groupe">
        <a class="ios-ligne ios-profil" href="<?= url('parametres', ['rub' => 'profil']) ?>">
            <span class="ios-avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr((string)$user['prenom'], 0, 1) . mb_substr((string)$user['nom'], 0, 1))) ?></span>
            <span class="ios-nom"><strong><?= e(trim($user['prenom'] . ' ' . $user['nom'])) ?></strong><small><?= e((string)$user['email']) ?></small></span><i class="ios-fl"></i></a>
        <?php if ($reste && empty($lectureSeule)): ?>
        <?= $ligne('guide', '#c4704b', 'Terminer la configuration', count($reste) . ' étape' . (count($reste) > 1 ? 's' : ''), url('demarrage'), true) ?>
        <?php endif; ?>
    </div>

    <h2>Mon activité</h2>
    <div class="ios-groupe">
        <?= $ligne('cabinet', '#4a6741', 'Cabinet et factures', $manque ? 'À compléter' : (string)($reg['nom_cabinet'] ?? ''), url('parametres', ['rub' => 'cabinet']), $manque) ?>
        <?= $ligne('seances', '#b8863b', 'Séances et tarifs', $seances ? count($seances) . ' séance' . (count($seances) > 1 ? 's' : '') : 'À remplir', url('parametres', ['rub' => 'seances']), !$seances) ?>
        <?= $ligne('agenda', '#b54a3a', 'Agenda', $debut . ' – ' . $fin, url('parametres', ['rub' => 'agenda'])) ?>
        <?= $ligne('paiements', '#4a7a9b', 'Moyens de paiement', $modes ? (count($modes) > 2 ? count($modes) . ' moyens' : implode(', ', $modes)) : 'À choisir', url('paiements'), !$modes) ?>
    </div>

    <?php if (array_key_exists('auto_rappel', $user)): ?>
    <h2>Envois automatiques</h2>
    <form method="POST" action="<?= url('parametres') ?>" id="iosAuto">
        <input type="hidden" name="action" value="automatismes-reglages">
        <div class="ios-groupe">
            <?= $inter('rappel', '#c4704b', 'Rappel la veille', 'auto_rappel', !empty($user['auto_rappel'])) ?>
            <?= $inter('suivi', '#6b4a9b', 'Suivi à J+7 et J+21', 'auto_suivi', !empty($user['auto_suivi'])) ?>
        </div>
        <noscript><button type="submit" class="btn btn-secondary btn-sm">Enregistrer</button></noscript>
        <p class="ios-note" id="iosAutoEtat" role="status">Envoyés par e-mail à votre nom avant un rendez-vous ou après le partage du PHV, aux clients qui ont une adresse dans leur fiche. Le suivi est un court questionnaire.</p>
    </form>
    <?php endif; ?>

    <h2>Mon image</h2>
    <div class="ios-groupe">
        <?= $pro ? $ligne('page', '#4a7a9b', 'Ma page publique', !$pp ? 'À créer' : ($pp['publie'] ? (!empty($lectureSeule) ? 'Masquée' : 'En ligne') : 'Brouillon'), url('ma-page-publique')) : $ligne('page', '#8b9382', 'Ma page publique', 'Formule Pro', url('abonnement')) ?>
        <?= $ligne('phv', '#4a6741', 'Modèles de PHV', $nbModeles ? $nbModeles . ' modèle' . ($nbModeles > 1 ? 's' : '') : 'Logo, couleurs', url('phv-modeles')) ?>
    </div>

    <h2>Mon compte</h2>
    <div class="ios-groupe">
        <?= $ligne('abo', '#b8863b', 'Abonnement', $aboTexte, url('abonnement')) ?>
        <?php if ($solde): ?><?= $ligne('ia', '#6b4a9b', 'Crédits IA', $solde['mois'] ? ($solde['reste_mois'] + $solde['achetes']) . ' restants' : 'Sans limite', url('abonnement') . '#ia-credits') ?><?php endif; ?>
        <?= $ligne('securite', '#5c6553', 'Sécurité', $totp ? 'Double authentification' : 'Mot de passe', url('securite')) ?>
        <?= $ligne('export', '#4a7a9b', 'Exporter mes données', 'ZIP', url('export-complet')) ?>
    </div>

    <div class="ios-groupe">
        <?= $ligne('guide', '#4a6741', 'Configuration guidée', '', url('demarrage', ['etape' => 'cabinet'])) ?>
        <?= $ligne('aide', '#5c6553', 'Aide', '', url('aide')) ?>
    </div>
    <div class="ios-groupe"><a class="ios-ligne ios-action ios-rouge" href="<?= url('logout') ?>">Se déconnecter</a></div>
</div>
<script>
// Interrupteurs : enregistrés tout de suite, remis en place si l'envoi échoue
(function () {
    var f = document.getElementById('iosAuto'), etat = document.getElementById('iosAutoEtat');
    if (!f) return;
    f.addEventListener('change', function (ev) {
        var c = ev.target, coches = f.querySelectorAll('.ios-inter'), corps = new FormData(f);
        coches.forEach(function (i) { i.disabled = true; });
        fetch(f.action, { method: 'POST', body: corps }).then(function (r) {
            if (!r.ok || !/page=parametres/.test(r.url)) throw new Error();
            etat.textContent = c.checked ? 'Activé.' : 'Désactivé.';
        }).catch(function () {
            c.checked = !c.checked;
            etat.textContent = 'Non enregistré : vérifiez votre connexion et réessayez.';
        }).then(function () { coches.forEach(function (i) { i.disabled = false; }); c.focus(); });
    });
})();
</script>
<?php endif; ?>
