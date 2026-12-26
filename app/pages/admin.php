<?php
/**
 * Administration : une seule page de listes groupées, comme les Réglages.
 * Chaque ligne montre l'état actuel (en orange : à faire) et ouvre sa rubrique.
 */
foreach (['abonnements', 'ia', 'email', 'automatismes', 'visio', 'sauvegardes', 'catalogue-complements'] as $f) {
    require_once __DIR__ . '/../data/' . $f . '.php';
}
$db = getDB();
$compte = static function (string $q) use ($db): int {
    try {
        return (int)$db->query('SELECT COUNT(*) FROM ' . $q)->fetchColumn();
    } catch (PDOException $e) {
        return 0; // table créée au prochain déploiement
    }
};
$pluriel = static fn(int $n, string $mot): string => number_format($n, 0, ',', "\u{202F}") . ' ' . $mot . ($n > 1 ? 's' : '');
$faire = adminATraiter($db);

$nbPraticiens = $compte("users WHERE role <> 'admin' AND actif = 1");
$nbCodes = $compte('trial_codes WHERE actif = 1 AND usage_count < usage_max AND (expires_at IS NULL OR expires_at >= CURDATE())');
$nbAttente = $compte('liste_attente');
$nbCandidatures = $compte('candidatures_fondateurs');
$nbRelecteurs = $compte('article_relecteurs');

// Une formule proposée sans prix Stripe ne peut pas être souscrite
$abo = aboConfig();
$sansPrix = array_filter($abo['formules'], static fn($f) => aboPrix($f, 'mensuel') === '' && aboPrix($f, 'annuel') === '');
$aboAlerte = $abo['inscription_ouverte'] && $sansPrix;
$aboTexte = $aboAlerte ? 'Prix à régler' : ($abo['inscription_ouverte'] ? 'Ouverts' : 'Pas ouverts');

$pay = payConfig();
$payTexte = !payCle() ? 'Clé à ajouter' : (!payStripeDispo() ? 'Désactivés' : ($pay['mode'] === 'reel' ? 'Actifs' : 'Mode test'));
$iaTexte = iaCle() === null ? 'Clé à ajouter' : (iaConfig()['active'] ? 'Active' : 'Désactivée');
$nbCatalogue = max(0, catNombre($db));

$copie = autoEtat($db, 'sauvegarde_telechargee')['maj_at'] ?? null;
$copieVieille = !$copie || strtotime($copie) < time() - 30 * 86400;
?>
<div class="ios">
    <h1>Administration</h1>

    <h2 id="praticiens">Praticiens</h2>
    <div class="ios-groupe">
        <?= reglagesLigne('praticiens', '#4a6741', 'Praticiens', $pluriel($nbPraticiens, 'compte'), url('admin-users')) ?>
        <?= reglagesLigne('abo', '#b8863b', 'Abonnements', $aboTexte, url('admin-abonnements'), $aboAlerte) ?>
        <?= reglagesLigne('seances', '#c4704b', "Inviter à essayer", $nbCodes ? $nbCodes . ' lien' . ($nbCodes > 1 ? 's' : '') . ' en attente' : 'Créer un lien', url('admin-codes')) ?>
    </div>

    <h2 id="site">Site public</h2>
    <div class="ios-groupe">
        <?= reglagesLigne('guide', '#4a6741', 'Candidatures', $faire['candidatures'] ? $pluriel($faire['candidatures'], 'nouvelle') : ($nbCandidatures ? $nbCandidatures . ' en tout' : 'Aucune'), url('admin-site', ['onglet' => 'candidatures']), $faire['candidatures'] > 0) ?>
        <?= reglagesLigne('tchat', '#4a7a9b', 'Tchat du site', $faire['tchat'] ? $faire['tchat'] . ' à lire' : 'Rien à lire', url('admin-site', ['onglet' => 'tchat']), $faire['tchat'] > 0) ?>
        <?= reglagesLigne('attente', '#b54a3a', "Liste d'attente", $nbAttente ? $pluriel($nbAttente, 'personne') : 'Vide', url('admin-site', ['onglet' => 'attente'])) ?>
        <?= reglagesLigne('relire', '#6b4a9b', 'Relecteurs des articles', $nbRelecteurs ? (string)$nbRelecteurs : 'Aucun', url('admin-site', ['onglet' => 'relecteurs'])) ?>
        <?= reglagesLigne('voir', '#5c6553', 'Voir le site', 'Aperçu', url('apercu-site'), false, true) ?>
    </div>

    <h2 id="contenus">Contenus</h2>
    <div class="ios-groupe">
        <?= reglagesLigne('phv', '#4a6741', 'Fiches proposées', $faire['fiches'] ? $faire['fiches'] . ' à lire' : 'Aucune', url('admin-fiches'), $faire['fiches'] > 0) ?>
        <?= reglagesLigne('catalogue', '#b8863b', 'Catalogue officiel', $nbCatalogue ? $pluriel($nbCatalogue, 'produit') : 'À importer', url('admin-catalogue'), !$nbCatalogue) ?>
    </div>

    <h2 id="services">Services</h2>
    <div class="ios-groupe">
        <?= reglagesLigne('paiements', '#4a7a9b', 'Paiements par carte', $payTexte, url('admin-paiements'), !payCle()) ?>
        <?= reglagesLigne('ia', '#6b4a9b', 'IA', $iaTexte, url('admin-ia'), iaCle() === null) ?>
        <?= reglagesLigne('email', '#c4704b', 'E-mails', emailPret() ? 'Envoi prêt' : 'À configurer', url('admin-emails'), !emailPret()) ?>
        <?= reglagesLigne('visio', '#4a6741', 'Visio', visioRelaisPret() || visioFichierManuel() ? 'Avec relais' : 'Sans relais', url('admin-visio')) ?>
    </div>

    <h2 id="systeme">Système</h2>
    <div class="ios-groupe">
        <?= reglagesLigne('maj', '#4a6741', 'Mise à jour du site', '', url('admin-systeme')) ?>
        <?= reglagesLigne('export', '#5c6553', 'Sauvegardes', $copieVieille ? 'À télécharger' : 'Copie du ' . date('d/m', strtotime($copie)), url('admin-systeme') . '#sauvegardes', $copieVieille) ?>
    </div>
    <p class="ios-note">En orange : ce qui vous attend. Gardez chez vous une copie de la base par mois.</p>
</div>
