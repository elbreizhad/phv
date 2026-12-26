<?php
/**
 * NaturoVisio - Point d'entrée principal (router)
 */

// L'appli n'est jamais référencée (le site public, lui, l'est).
header('X-Robots-Tag: noindex, nofollow', true);
// Jamais affichée dans une page d'un autre site (clic piégé), adresses internes
// jamais transmises ailleurs. Certaines pages publiques sont plus strictes.
header('X-Frame-Options: SAMEORIGIN');
header("Content-Security-Policy: frame-ancestors 'self'");
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

// Erreur imprévue : détail dans le journal du serveur, message simple à l'écran.
if (!preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/', (string)($_SERVER['HTTP_HOST'] ?? ''))) {
    ini_set('display_errors', '0');
}
set_exception_handler(static function (Throwable $e): void {
    error_log('NaturoVisio : ' . get_class($e) . ' ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (!headers_sent()) {
        http_response_code(500);
    }
    if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) || str_ends_with((string)(is_string($_GET['page'] ?? null) ? $_GET['page'] : ''), '-api')) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'erreur' => 'Une erreur est survenue : réessayez.'], JSON_UNESCAPED_UNICODE);
        return;
    }
    echo '<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Erreur</title></head>'
        . '<body style="font:17px/1.5 system-ui,sans-serif;max-width:560px;margin:40px auto;padding:0 16px"><h1>Une erreur est survenue</h1>'
        . '<p>Rien n\'a été enregistré. Revenez en arrière : votre saisie est souvent encore là. Si l\'erreur revient, écrivez-nous.</p>'
        . '<p><a href="index.php">Retour à l\'accueil</a></p></body></html>';
});

require_once __DIR__ . '/config/database.php';
// Base injoignable : config/database.php (propre au serveur, jamais écrasé) affiche
// l'erreur technique et s'arrête ; le visiteur voit un message simple à la place.
ob_start(static function (string $sortie): string {
    if (!str_starts_with($sortie, 'Erreur de connexion')) {
        return $sortie;
    }
    error_log('NaturoVisio : ' . $sortie);
    http_response_code(503);
    return '<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Indisponible</title></head>'
        . '<body style="font:17px/1.5 system-ui,sans-serif;max-width:560px;margin:40px auto;padding:0 16px"><h1>Service momentanément indisponible</h1><p>Réessayez dans quelques minutes.</p></body></html>';
});
getDB();
ob_end_flush();
require_once __DIR__ . '/config/app.php';
dbHeureParis(getDB());
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/subscription.php';

initSession();

// Mise à niveau automatique de la base (colonnes et tables des dernières
// versions) : un seul déploiement suffit ; vérifié une fois, puis repère
// écrit dans config/ (fichier ignoré par Git).
const SCHEMA_APPLI_VERSION = 21;
$schemaRepere = __DIR__ . '/config/.schema-version';
if ((int)@file_get_contents($schemaRepere) < SCHEMA_APPLI_VERSION) {
    $schemaOk = true;
    foreach (['demandes' => 'syncDemandesSchema', 'reservation' => 'syncReservationSchema', 'adresses' => 'syncAdresseSchema', 'rgpd' => 'syncRgpdSchema', 'automatismes' => 'syncAutomatismesSchema', 'ia-quota' => 'syncIaQuotaSchema', 'ia-credits' => 'syncIaCreditsSchema', 'fiches-biblio' => 'syncFichesBiblioSchema', 'consultation-beta' => 'syncConsultationBetaSchema', 'phv-style' => 'syncPhvStyleSchema', 'comptes' => 'syncComptesSchema', 'phv-beta' => 'syncPhvEnvoi', 'paiements' => 'syncPaiementsSchema', 'visio' => 'syncVisioSchema', 'abonnements' => 'syncAbonnementsSchema'] as $f => $fn) {
        try {
            require_once __DIR__ . '/data/' . $f . '.php';
            $fn(getDB());
        } catch (Throwable $e) {
            $schemaOk = false;
            error_log('Mise à niveau de la base (' . $fn . ') : ' . $e->getMessage());
        }
    }
    if ($schemaOk) {
        @file_put_contents($schemaRepere, (string)SCHEMA_APPLI_VERSION);
    }
}

$page = getGet('page', 'dashboard');

// Pages accessibles sans authentification
$publicPages = ['login', 'double-auth', 'install', 'questionnaire', 'visio', 'visio-api', 'programme', 'stripe-webhook', 'payer', 'rdv-client', 'inscription', 'mot-de-passe', 'automatismes'];

// Formulaire envoyé depuis un autre site ou un autre sous-domaine : refusé
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '', ['cross-site', 'same-site'], true) && $page !== 'stripe-webhook') {
    http_response_code(403);
    exit('Requête refusée : ouvrez la page depuis l\'appli.');
}

if (!in_array($page, $publicPages)) {
    requireAuth();
}

// Mot de passe d'origine (public) : rien d'autre n'est accessible tant qu'il n'est pas changé
if (!empty($_SESSION['mdp_a_changer']) && isLoggedIn() && !in_array($page, ['securite', 'logout', 'login'], true)) {
    redirect('securite');
}

// Pages réservées aux administrateurs
$adminPages = ['admin', 'admin-site', 'admin-site-export', 'admin-fiches', 'admin-users', 'admin-user-edit', 'admin-systeme', 'admin-codes', 'admin-ia', 'admin-paiements', 'admin-abonnements', 'admin-emails', 'admin-visio', 'admin-catalogue', 'pdf-test', 'transcription-test', 'transcription-voxtral'];
if (in_array($page, $adminPages)) {
    requireAdmin();
}

// Verrouillage abonnement : un praticien sans abonnement actif (ni essai en
// cours) ne peut accéder qu'à la page Abonnement. Les administrateurs ne
// sont jamais verrouillés.
$subscriptionExemptPages = ['abonnement', 'parametres', 'securite', 'logout', 'aide-tchat-api', 'aide'];
// Une fois l'essai ou l'abonnement terminé, l'agenda, les dossiers et les factures restent
// consultables et exportables, sans pouvoir être modifiés.
$pagesLecture = ['agenda', 'agenda-api', 'demandes', 'clients', 'client-view', 'client-export', 'client-timeline', 'client-evolution', 'factures', 'facture-view', 'facture-export', 'phv-beta-print', 'export-complet'];
$lectureSeule = !in_array($page, $publicPages, true) && !isAdmin() && !hasActiveSubscription(currentUserId());
if ($lectureSeule && !in_array($page, $subscriptionExemptPages, true) && !in_array($page, $pagesLecture, true)) {
    redirect('abonnement');
}

// Fonctions réservées aux formules Pro et Premium (voir /praticiens)
$pagesPro = ['ma-page-publique', 'demandes', 'reservation', 'page-publique-photo'];
if (in_array($page, $pagesPro, true) && !isAdmin()) {
    require_once __DIR__ . '/data/formules.php';
    if (!formuleAuMoins(currentUserId(), 'pro')) {
        flashSet('error', 'La page praticien et les demandes de rendez-vous sont comprises dans les formules Pro et Premium.');
        redirect('abonnement');
    }
}

// API endpoints (AJAX, JSON response, pas de layout)
$apiPages = ['apercu-site', 'admin-site-export', 'matiere-api', 'recherche-api', 'automatismes', 'visio-api', 'catalogue-api', 'stripe-webhook', 'transcription-api', 'consultation-beta-api', 'suggestions-api', 'agenda-api', 'rdv-notes-save', 'aide-tchat-api', 'page-publique-photo', 'phv-style-api', 'tableau-api'];
if (in_array($page, $apiPages)) {
    if ($page === 'suggestions-api') {
        $apiFile = '/pages/actions/suggestions-api.php';
    } elseif ($page === 'visio-api') {
        $apiFile = '/pages/actions/visio-api.php';
    } elseif ($page === 'catalogue-api') {
        $apiFile = '/pages/actions/catalogue-api.php';
    } elseif ($page === 'stripe-webhook') {
        $apiFile = '/pages/actions/stripe-webhook.php';
    } elseif ($page === 'transcription-api') {
        $apiFile = '/pages/actions/transcription-api.php';
    } elseif ($page === 'consultation-beta-api') {
        $apiFile = '/pages/actions/consultation-beta-api.php';
    } elseif ($page === 'matiere-api') {
        $apiFile = '/pages/actions/matiere-api.php';
    } elseif ($page === 'recherche-api') {
        $apiFile = '/pages/actions/recherche-api.php';
    } elseif ($page === 'automatismes') {
        $apiFile = '/pages/actions/automatismes-cron.php';
    } elseif ($page === 'rdv-notes-save') {
        $apiFile = '/pages/actions/rdv-notes-save.php';
    } else {
        $apiFile = '/pages/' . $page . '.php';
    }
    require __DIR__ . $apiFile;
    exit;
}

// Envois automatiques (rappels, suivis) : si la tâche planifiée n'est pas
// en place, l'appli fait le tour elle-même, en fin de page, au plus toutes
// les 30 minutes.
if (isLoggedIn() && $_SERVER['REQUEST_METHOD'] === 'GET') {
    require_once __DIR__ . '/data/automatismes.php';
    $autoDernier = autoEtat(getDB(), 'dernier_passage');
    if ($autoDernier === null || strtotime($autoDernier['maj_at']) < time() - AUTO_INTERVALLE_MIN * 60) {
        autoPasserEnFond();
    }
    // Sauvegarde quotidienne de la base, elle aussi en fin de page
    require_once __DIR__ . '/data/sauvegardes.php';
    if (sauvegardeDue()) {
        sauvegardeEnFond();
    }
}

// Routing
$validPages = [
    'login',
    'logout',
    'reprise',
    'install',
    'dashboard',
    'demarrage',
    // Clients
    'clients',
    'client-new',
    'client-edit',
    'client-view',
    'client-export',
    'export-complet',
    'client-evolution',
    'client-objectifs',
    'client-timeline',
    // Consultations
    'consultations',
    'consultation-new',
    'consultation-step1',
    'consultation-step2',
    'consultation-step3',
    'consultation-step4',
    'consultation-step5',
    'consultation-step6',
    'consultation-v2',
    'consultation-view',
    'consultation-beta',
    'interactions',
    'aide',
    'questionnaire',
    'visio',
    'transcription-test',
    'transcription-voxtral',
    'programme',
    // Agenda
    'agenda',
    'agenda-api',
    // Facturation
    'factures',
    'facture-new',
    'facture-view',
    'facture-export',
    // Ressources
    'bibliotheque',
    'fiches',
    'fiche-view',
    'fiche-edit',
    'fiche-import',
    'admin-fiches',
    'ressources',
    'ressource-view',
    'phv-export',
    'phv-pdf',
    'phv-pdf-praticien',
    'pdf-test',
    'phv-templates',
    'phv-template-edit',
    'protocoles',
    'protocole-edit',
    'recettes',
    'recette-edit',
    'produits',
    'produit-edit',
    'phv-beta',
    'phv-beta-ancien',
    'phv-beta-print',
    'phv-modeles',
    // Statistiques
    'statistiques',
    // Paramètres
    'parametres',
    // Abonnement
    'abonnement',
    // Site public NaturoVisio
    'ma-page-publique',
    'demandes',
    // Administration (accès admin uniquement, vérifié plus bas)
    'admin',
    'admin-users',
    'admin-user-edit',
    'admin-systeme',
    'admin-codes',
    'admin-ia',
    'admin-paiements',
    'admin-abonnements',
    'admin-emails',
    'admin-visio',
    'admin-catalogue',
    'admin-site',
    'inscription',
    'mot-de-passe',
    'double-auth',
    'securite',
    'paiements',
    'reglements',
    'payer',
    'reservation',
    'rdv-client',
];

// Déconnexion (avant le contrôle ci-dessous : il n'y a pas de fichier pages/logout.php)
if ($page === 'logout') {
    if (in_array($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '', ['cross-site', 'same-site'], true)) {
        redirect('dashboard'); // lien piégé placé sur un autre site
    }
    logout();
    redirect('login');
}

// Ancienne adresse de la mise en page des PHV : elle est dans le constructeur (onglet
// « Mise en page ») ; les modèles se préparent dans « Modèles de PHV » (phv-modeles).
if ($page === 'phv-style') {
    $retourStyle = (int)getGet('retour');
    redirect('phv-beta', $retourStyle ? ['id' => $retourStyle, 'onglet' => 'style'] : ['modele' => 'nouveau', 'onglet' => 'style']);
}

if (!in_array($page, $validPages) || !file_exists(__DIR__ . '/pages/' . $page . '.php')) {
    $page = 'dashboard';
}

// Saisie envoyée après la fin de la session : proposée dès le retour
if ($page === 'dashboard' && $_SERVER['REQUEST_METHOD'] === 'GET' && envoiGarde()) {
    redirect('reprise');
}

// Actions POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isLoggedIn()) {
        unset($_SESSION['envoi_garde']);
    }
    $action = getPost('action');
    // Depuis une page publique (contrôles de connexion et d'abonnement non faits),
    // seules les étapes de connexion passent ; ces pages traitent elles-mêmes leurs formulaires.
    if (in_array($page, $publicPages, true) && !in_array($action, ['login', 'totp-verifier'], true)) {
        $action = '';
    }
    // Mot de passe d'origine : seul son changement est possible
    if (!empty($_SESSION['mdp_a_changer']) && !in_array($action, ['login', 'totp-verifier', 'securite-mdp'], true)) {
        $action = '';
    }

    // Essai ou abonnement terminé : seuls le compte et l'abonnement se modifient encore
    if ($lectureSeule && !in_array($action, ['abonnement-activer-code', 'abonnement-souscrire', 'abonnement-portail', 'securite-mdp',
        'securite-totp-preparer', 'securite-totp-annuler', 'securite-totp-activer', 'securite-totp-desactiver', 'compte-supprimer', 'client-delete'], true)) {
        flashSet('error', 'Votre accès est en lecture seule : choisissez une formule pour modifier vos dossiers.');
        redirect('abonnement');
    }

    if (in_array($action, ['page-publique-save', 'demande-statut', 'demande-planifier', 'resa-accepter', 'resa-refuser'], true) && isLoggedIn() && !isAdmin()) {
        require_once __DIR__ . '/data/formules.php';
        if (!formuleAuMoins(currentUserId(), 'pro')) {
            flashSet('error', 'Fonction comprise dans les formules Pro et Premium.');
            redirect('abonnement');
        }
    }

    switch ($action) {
        case 'login':
            require_once __DIR__ . '/data/comptes.php';
            $identLogin = trim((string)getPost('username'));
            if (loginBloque(getDB(), $identLogin)) {
                flashSet('error', 'Trop de tentatives : la connexion est suspendue un quart d\'heure. Mot de passe oublié ? Utilisez le lien ci-dessous.');
                redirect('login');
            }
            $mdpLogin = getPost('password');
            $compteLogin = $identLogin !== '' ? loginVerifier($identLogin, $mdpLogin) : null;
            if ($compteLogin) {
                loginReussi(getDB(), $identLogin);
                $mdpOrigine = hash_equals(MDP_ORIGINE, $mdpLogin);
                if (!empty($compteLogin['totp_cle'])) {
                    session_regenerate_id(true);
                    $_SESSION['totp_attente'] = ['id' => (int)$compteLogin['id'], 'expire' => time() + 600, 'mdp_origine' => $mdpOrigine];
                    redirect('double-auth');
                }
                loginOuvrir($compteLogin, $mdpOrigine);
                redirect($mdpOrigine ? 'securite' : 'dashboard');
            } else {
                loginEchec(getDB(), $identLogin);
                flashSet('error', 'Identifiants incorrects.');
                redirect('login');
            }
            break;

        // Deuxième étape de la connexion : code de l'appli d'authentification
        case 'totp-verifier':
            require_once __DIR__ . '/data/double-auth.php';
            $attente = $_SESSION['totp_attente'] ?? null;
            if (!$attente || $attente['expire'] < time()) {
                unset($_SESSION['totp_attente']);
                flashSet('error', 'Délai dépassé : recommencez la connexion.');
                redirect('login');
            }
            $cleTotp = compteCle('totp', (string)$attente['id']);
            if (compteTentatives(getDB(), $cleTotp, false) >= LOGIN_MAX_IDENTIFIANT) {
                unset($_SESSION['totp_attente']);
                flashSet('error', 'Trop de codes incorrects : réessayez dans un quart d\'heure.');
                redirect('login');
            }
            if (!totpVerifier(getDB(), $attente['id'], (string)getPost('code'))) {
                compteNoterTentative(getDB(), $cleTotp);
                flashSet('error', 'Code incorrect ou déjà utilisé : attendez le suivant.');
                redirect('double-auth');
            }
            $stTotp = getDB()->prepare('SELECT * FROM users WHERE id = ?');
            $stTotp->execute([$attente['id']]);
            loginOuvrir($stTotp->fetch(), $attente['mdp_origine']);
            redirect($attente['mdp_origine'] ? 'securite' : 'dashboard');
            break;

        case 'securite-mdp':
        case 'securite-totp-preparer':
        case 'securite-totp-annuler':
        case 'securite-totp-activer':
        case 'securite-totp-desactiver':
        case 'compte-supprimer':
            require __DIR__ . '/pages/actions/securite.php';
            break;

        case 'sauvegarde-creer':
        case 'sauvegarde-telecharger':
            requireAdmin();
            require __DIR__ . '/pages/actions/sauvegarde.php';
            break;

        case 'client-save':
            require __DIR__ . '/pages/actions/client-save.php';
            break;

        case 'client-sante-reprendre':
            require_once __DIR__ . '/data/profil-sante.php';
            $n = santeAjouterFiche(getDB(), currentUserId(), (int)getPost('client_id'));
            flashSet('success', $n ? 'Fiche complétée. Relisez-la et retirez ce qui n\'est plus d\'actualité.' : 'Rien à ajouter.');
            redirect('client-view', ['id' => (int)getPost('client_id')]);
            break;

        case 'client-delete':
            require __DIR__ . '/pages/actions/client-delete.php';
            break;

        case 'consultation-delete':
            require __DIR__ . '/pages/actions/consultation-delete.php';
            break;

        case 'consultation-create':
            require __DIR__ . '/pages/actions/consultation-create.php';
            break;

        case 'consultation-save-step':
            require __DIR__ . '/pages/actions/consultation-save-step.php';
            break;

        case 'consultation-save-step-v2':
            require __DIR__ . '/pages/actions/consultation-save-step-v2.php';
            break;

        case 'synthese-save':
            require __DIR__ . '/pages/actions/synthese-save.php';
            break;

        case 'consultation-beta-finish':
            require __DIR__ . '/pages/actions/consultation-beta-finish.php';
            break;

        case 'phv-save':
            require __DIR__ . '/pages/actions/phv-save.php';
            break;

        // Agenda
        case 'rdv-save':
            require __DIR__ . '/pages/actions/rdv-save.php';
            break;

        case 'automatismes-reglages':
            try {
                getDB()->prepare("UPDATE users SET auto_rappel = ?, auto_avant = ?, auto_suivi = ? WHERE id = ?")
                    ->execute([getPost('auto_rappel') === '1' ? 1 : 0, getPost('auto_avant') === '1' ? 1 : 0, getPost('auto_suivi') === '1' ? 1 : 0, currentUserId()]);
                flashSet('success', 'Envois automatiques enregistrés.');
            } catch (PDOException $e) {
                flashSet('error', 'Relancez le déploiement pour activer les envois automatiques.');
            }
            redirect('parametres');
            break;

        case 'rdv-visio':
            require __DIR__ . '/pages/actions/rdv-visio.php';
            break;

        case 'rdv-confirm':
            $rdvId = (int)getPost('rdv_id');
            $db = getDB();
            require_once __DIR__ . '/data/reservation-suite.php';
            $resa = resaDuPraticien($db, currentUserId(), $rdvId);
            if ($resa && $resa['statut'] === 'planifie') {
                require __DIR__ . '/pages/actions/reservation-repondre.php';
            }
            $stmt = $db->prepare("UPDATE rendez_vous SET statut = 'confirme' WHERE id = ? AND user_id = ?");
            $stmt->execute([$rdvId, currentUserId()]);
            flashSet('success', 'Rendez-vous confirmé.');
            redirect('agenda');
            break;

        case 'rdv-cancel':
            $rdvId = (int)getPost('rdv_id');
            $db = getDB();
            require_once __DIR__ . '/data/reservation-suite.php';
            require_once __DIR__ . '/data/paiements.php';
            // Pris en ligne : le client est prévenu
            if (($resa = resaDuPraticien($db, currentUserId(), $rdvId)) && !resaPasse($resa)) {
                resaAnnuler($db, $resa, 'praticien');
                $regle = payCumul(payDuRdv($db, currentUserId(), $rdvId, 'paye'));
                flashSet($regle ? 'warning' : 'success', (emailPret() ? 'Rendez-vous annulé, le client est prévenu par e-mail.' : 'Rendez-vous annulé. L\'envoi d\'e-mails n\'est pas configuré : prévenez le client.')
                    . ($regle ? ' ' . rdvTexteRembourser($regle) : ''));
                redirect('agenda');
            }
            $stmt = $db->prepare("UPDATE rendez_vous SET statut = 'annule' WHERE id = ? AND user_id = ?");
            $stmt->execute([$rdvId, currentUserId()]);
            $regle = $stmt->rowCount() ? rdvFermerSuites($db, $rdvId, (int)currentUserId()) : null;
            flashSet($regle ? 'warning' : 'success', ($resa ? "Rendez-vous annulé. Son heure est passée : aucun e-mail n'est parti au client." : 'Rendez-vous annulé. Aucun e-mail n\'est parti : prévenez le client.')
                . ($regle ? ' ' . rdvTexteRembourser($regle) : ''));
            redirect('agenda');
            break;

        case 'rdv-statut':
            // Séance passée : faite, ou client absent
            $rdvId = (int)getPost('rdv_id');
            $nouveau = getPost('statut') === 'no_show' ? 'no_show' : 'termine';
            $stmt = getDB()->prepare("UPDATE rendez_vous SET statut = ? WHERE id = ? AND user_id = ? AND statut <> 'annule' AND TIMESTAMP(date_rdv, heure_debut) <= NOW()");
            $stmt->execute([$nouveau, $rdvId, currentUserId()]);
            flashSet('success', $nouveau === 'no_show' ? 'Absence notée.' : 'Séance notée comme faite.');
            redirect('agenda');
            break;

        case 'rdv-questionnaire':
            require_once __DIR__ . '/data/agenda.php';
            try {
                $erreur = rdvEnvoyerQuestionnaire(getDB(), (int)getPost('rdv_id'), currentUserId());
            } catch (PDOException $e) {
                $erreur = 'Relancez le déploiement pour envoyer les questionnaires.';
            }
            flashSet($erreur === null ? 'success' : 'error', $erreur ?? 'Questionnaire envoyé au client. Ses réponses apparaîtront dans sa séance.');
            redirect('agenda', ['voir' => (int)getPost('rdv_id')]);
            break;

        // Factures
        case 'facture-save':
            require __DIR__ . '/pages/actions/facture-save.php';
            break;

        case 'facture-delete':
            require __DIR__ . '/pages/actions/facture-delete.php';
            break;

        case 'facture-emettre':
            require __DIR__ . '/pages/actions/facture-emettre.php';
            break;

        case 'facture-payer':
            require __DIR__ . '/pages/actions/facture-payer.php';
            break;

        case 'facture-avoir':
            require __DIR__ . '/pages/actions/facture-avoir.php';
            break;

        // Client - Mesures et objectifs
        case 'mesure-save':
            require __DIR__ . '/pages/actions/mesure-save.php';
            break;

        case 'objectif-save':
            require __DIR__ . '/pages/actions/objectif-save.php';
            break;

        // Templates et protocoles
        case 'phv-template-save':
            require __DIR__ . '/pages/actions/phv-template-save.php';
            break;

        case 'protocole-save':
            require __DIR__ . '/pages/actions/protocole-save.php';
            break;

        // Paramètres
        case 'site-update':
            requireAdmin();
            require __DIR__ . '/pages/actions/site-update.php';
            break;

        // Administration (praticiens)
        case 'admin-user-save':
            requireAdmin();
            require __DIR__ . '/pages/actions/admin-user-save.php';
            break;

        case 'admin-user-grant-trial':
            requireAdmin();
            require __DIR__ . '/pages/actions/admin-user-grant-trial.php';
            break;

        case 'admin-user-toggle':
            requireAdmin();
            require __DIR__ . '/pages/actions/admin-user-toggle.php';
            break;

        // Site public NaturoVisio
        case 'page-publique-save':
            require __DIR__ . '/pages/actions/page-publique-save.php';
            break;

        case 'resa-accepter':
        case 'resa-refuser':
            require __DIR__ . '/pages/actions/reservation-repondre.php';
            break;

        case 'demande-planifier': // fiche reprise ou créée, puis agenda prérempli
            require_once __DIR__ . '/data/demandes.php';
            $dem = demandeLire(getDB(), (int)currentUserId(), (int)getPost('demande_id'));
            if (!$dem) {
                redirect('demandes');
            }
            redirect('agenda', ['nouveau' => demandeClientOuCreer(getDB(), (int)currentUserId(), $dem), 'demande' => (int)$dem['id']]);
            break;

        case 'demande-statut':
            $statut = getPost('statut');
            if (in_array($statut, ['nouvelle', 'traitee', 'archivee'], true)) {
                getDB()->prepare("UPDATE demandes_rdv SET statut = ? WHERE id = ? AND user_id = ?")
                    ->execute([$statut, (int) getPost('demande_id'), currentUserId()]);
            }
            $retour = getPost('retour');
            redirect('demandes', ['statut' => in_array($retour, ['nouvelle', 'traitee', 'archivee'], true) ? $retour : 'nouvelle']);
            break;

        // Abonnement
        case 'abonnement-activer-code':
            require __DIR__ . '/pages/actions/abonnement-activer-code.php';
            break;

        case 'admin-code-save':
            requireAdmin();
            require __DIR__ . '/pages/actions/admin-code-save.php';
            break;

        case 'admin-attente-supprimer':
        case 'admin-attente-prevenue':
        case 'admin-candidature-statut':
        case 'admin-relecteurs-save':
        case 'admin-tchat-reglages':
        case 'admin-tchat-repondre':
        case 'admin-tchat-supprimer':
            requireAdmin();
            require __DIR__ . '/pages/actions/admin-site.php';
            break;

        case 'admin-ia-save':
            requireAdmin();
            require __DIR__ . '/pages/actions/admin-ia-save.php';
            break;

        case 'admin-paiements-save':
            requireAdmin();
            require __DIR__ . '/pages/actions/admin-paiements-save.php';
            break;

        case 'admin-abonnements-save':
            requireAdmin();
            require __DIR__ . '/pages/actions/admin-abonnements-save.php';
            break;

        case 'fiche-save':
        case 'fiche-masquer':
        case 'fiche-supprimer':
        case 'fiche-import':
        case 'fiche-import-confirmer':
        case 'fiche-import-annuler':
        case 'admin-fiche':
            require __DIR__ . '/pages/actions/fiche-actions.php';
            break;

        case 'admin-visio-save':
            requireAdmin();
            require __DIR__ . '/pages/actions/admin-visio-save.php';
            break;

        case 'admin-emails-save':
            requireAdmin();
            require __DIR__ . '/pages/actions/admin-emails-save.php';
            break;

        // Abonnement du praticien : page de paiement Stripe, espace client Stripe
        case 'abonnement-souscrire':
        case 'abonnement-portail':
            require __DIR__ . '/pages/actions/abonnement-stripe.php';
            break;

        // Crédits IA achetés (paiement unique Stripe)
        case 'ia-credits-acheter':
            require __DIR__ . '/pages/actions/ia-credits-acheter.php';
            break;

        // Moyens de paiement du praticien (+ inscription Stripe Connect)
        // Demande de règlement (facture, demande de RDV) et suivi
        case 'paiement-demander':
        case 'paiement-maj':
            require __DIR__ . '/pages/actions/paiement-demander.php';
            break;

        case 'paiements-save':
        case 'stripe-connect':
        case 'stripe-actualiser':
            require __DIR__ . '/pages/actions/paiements-save.php';
            break;

        case 'admin-code-envoyer':
            requireAdmin();
            require __DIR__ . '/pages/actions/admin-code-envoyer.php';
            break;

        case 'admin-code-toggle':
            requireAdmin();
            require __DIR__ . '/pages/actions/admin-code-toggle.php';
            break;

        // Recettes
        case 'phv-beta-save':
            require __DIR__ . '/pages/actions/phv-beta-save.php';
            break;

        case 'phv-beta-partager':
            require __DIR__ . '/pages/actions/phv-beta-partager.php';
            break;

        case 'phv-modele-save':
            require __DIR__ . '/pages/actions/phv-modele-save.php';
            break;

        case 'phv-modele':
            require __DIR__ . '/pages/actions/phv-modele.php';
            break;

        case 'produit-save':
            require __DIR__ . '/pages/actions/produit-save.php';
            break;

        case 'produit-delete':
            require_once __DIR__ . '/data/produits-schema.php';
            $db = getDB();
            $pid = (int)getPost('produit_id');
            $st = $db->prepare("SELECT photo FROM produits WHERE id = ? AND user_id = ?");
            $st->execute([$pid, currentUserId()]);
            if ($row = $st->fetch()) {
                if ($row['photo'] && produitPhotoUrl($row['photo'])) {
                    @unlink(__DIR__ . '/uploads/' . $row['photo']);
                }
                $db->prepare("DELETE FROM produits WHERE id = ? AND user_id = ?")->execute([$pid, currentUserId()]);
                flashSet('success', 'Produit supprimé.');
            }
            redirect('produits');
            break;

        case 'recette-save':
            require __DIR__ . '/pages/actions/recette-save.php';
            break;

        case 'recette-delete':
            $recetteId = (int)getPost('recette_id');
            $db = getDB();
            $del = $db->prepare("DELETE FROM recettes WHERE id = ? AND user_id = ?");
            $del->execute([$recetteId, currentUserId()]);
            if ($del->rowCount() > 0) {
                flashSet('success', 'Recette supprimée.');
            } else {
                flashSet('error', "Élément introuvable, ou élément de la bibliothèque commune (non supprimable).");
            }
            redirect('recettes');
            break;

        // Protocoles
        case 'protocole-delete':
            $protocoleId = (int)getPost('protocole_id');
            $db = getDB();
            $del = $db->prepare("DELETE FROM protocoles WHERE id = ? AND user_id = ?");
            $del->execute([$protocoleId, currentUserId()]);
            if ($del->rowCount() > 0) {
                flashSet('success', 'Protocole supprimé.');
            } else {
                flashSet('error', "Élément introuvable, ou élément de la bibliothèque commune (non supprimable).");
            }
            redirect('protocoles');
            break;

        // Bibliothèque reliée au PHV en cours
        case 'biblio-phv':
            require __DIR__ . '/pages/actions/biblio-phv.php';
            break;
        case 'biblio-assistant':
            require __DIR__ . '/pages/actions/biblio-assistant.php';
            break;

        // Ensembles de conseils (anciens « modèles de contenu »)
        case 'phv-template-delete':
            $templateId = (int)getPost('template_id');
            $db = getDB();
            $del = $db->prepare("DELETE FROM phv_templates WHERE id = ? AND user_id = ?");
            $del->execute([$templateId, currentUserId()]);
            if ($del->rowCount() > 0) {
                flashSet('success', 'Ensemble de conseils supprimé.');
            } else {
                flashSet('error', "Élément introuvable, ou élément de la bibliothèque commune (non supprimable).");
            }
            redirect('phv-templates');
            break;
    }
}

// Pages sans layout (login, install, export PDF, questionnaire public, visio client)
$noLayout = ['demarrage', 'double-auth', 'client-export', 'export-complet', 'payer', 'rdv-client', 'inscription', 'mot-de-passe', 'consultation-view', 'transcription-test', 'transcription-voxtral', 'phv-beta-print', 'login', 'install', 'phv-export', 'phv-pdf', 'phv-pdf-praticien', 'pdf-test', 'facture-export', 'questionnaire', 'visio', 'programme'];

if (in_array($page, $noLayout)) {
    require __DIR__ . '/pages/' . $page . '.php';
    exit;
}

// Bibliothèque en une seule page : les rubriques se chargent dans la même page
// (seul le contenu change ; menu, PHV en cours et assistant restent en place)
$pagesBiblioZone = ['bibliotheque', 'fiches', 'fiche-view', 'ressources', 'ressource-view', 'produits', 'protocoles', 'recettes', 'phv-templates'];
if (in_array($page, $pagesBiblioZone, true) && ($_SERVER['HTTP_X_BIBLIO'] ?? '') === '1') {
    header('Cache-Control: no-store');
    header('Vary: X-Biblio');
    $flash = flashGet();
    if ($flash) {
        echo '<div class="alert alert-' . e($flash['type']) . '" role="status" style="margin:0 0 1rem"><span style="white-space:pre-line">' . e(trim($flash['message'])) . '</span></div>';
    }
    require __DIR__ . '/pages/' . $page . '.php';
    exit;
}

// Pages avec layout sidebar (mis en tampon : une page peut encore rediriger)
ob_start();
require __DIR__ . '/includes/header.php';
if (in_array($page, $pagesBiblioZone, true)) {
    echo '<div id="blZone" aria-live="polite">';
    require __DIR__ . '/pages/' . $page . '.php';
    echo '</div>';
} else {
    require __DIR__ . '/pages/' . $page . '.php';
}
require __DIR__ . '/includes/footer.php';
