<?php
/**
 * Socle du site public : configuration, base de données, utilitaires.
 */

$configFile = __DIR__ . '/../config/site-config.php';
if (!file_exists($configFile)) {
    http_response_code(503);
    exit('Site en cours de configuration (config/site-config.php manquant).');
}
require $configFile;
date_default_timezone_set('Europe/Paris'); // quel que soit le réglage du serveur
require __DIR__ . '/../data/questions.php';
require __DIR__ . '/../data/editeur.php';
require_once __DIR__ . '/logo.php';

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(
            'mysql:host=' . SITE_DB_HOST . ';dbname=' . SITE_DB_NAME . ';charset=utf8mb4',
            SITE_DB_USER,
            SITE_DB_PASS,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
        $pdo->exec("SET time_zone = '" . date('P') . "'"); // NOW() à l'heure de Paris, comme l'appli
    }
    return $pdo;
}

function h(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

/** Adresse absolue d'un chemin du site principal. */
/** Préfixe de chemin du site (ex. '/site'), vide s'il est à la racine du domaine. */
function siteBasePath(): string
{
    return rtrim((string) parse_url(SITE_URL, PHP_URL_PATH), '/');
}

/** Seul le site de production est référencé ; une installation de test (autre adresse) ne l'est jamais. */
const SITE_HOTE_PRODUCTION = 'naturovisio.fr';

/**
 * Pages exclues de Google : toute installation dont SITE_URL n'est pas
 * naturovisio.fr (ex. naturo.pertec.fr/site), ou si SITE_NOINDEX_FORCE vaut true.
 * L'ancien réglage SITE_NOINDEX n'est plus lu : le site de production est
 * toujours référencé, l'appli (app.naturovisio.fr) jamais.
 */
function siteNoindex(): bool
{
    if (defined('SITE_NOINDEX_FORCE') && SITE_NOINDEX_FORCE) {
        return true;
    }
    $hote = strtolower((string) parse_url(SITE_URL, PHP_URL_HOST));
    return preg_replace('/^www\./', '', $hote) !== SITE_HOTE_PRODUCTION;
}

/**
 * Prise de rendez-vous en ligne : fermée tant que l'ouverture n'est pas annoncée.
 * Fermée : boutons « Prendre RDV », annuaire et formulaires remplacés par un
 * message « bientôt » ; l'annuaire n'est pas référencé. Se règle dans data/ouverture.php.
 */
require_once __DIR__ . '/../data/ouverture.php';

function rdvOuvert(): bool
{
    return SITE_RDV_OUVERT || apercuAdmin();
}

/*
 * Aperçu administrateur : un admin connecté à l'appli clique sur « Voir le
 * site (aperçu) » ; l'appli l'envoie sur /apercu avec un jeton signé valable
 * 5 minutes. Le site pose alors un cookie de 30 jours qui lui montre le site
 * comme s'il était ouvert (prise de RDV comprise). La signature utilise
 * l'empreinte du mot de passe de l'admin (table users, lue par les deux
 * côtés) : changer de mot de passe ou retirer le rôle admin coupe l'aperçu.
 */
const APERCU_COOKIE = 'NV_APERCU';

function apercuSignature(int $id, int $expire, string $empreinte): string
{
    return hash_hmac('sha256', 'apercu-site|' . $id . '|' . $expire, $empreinte);
}

/** Vérifie un jeton « id.expiration.signature » ; renvoie l'id de l'admin ou null. */
function apercuVerifier(string $jeton): ?int
{
    if (!preg_match('/^(\d{1,10})\.(\d{10})\.([a-f0-9]{64})$/', $jeton, $m) || (int) $m[2] < time()) {
        return null;
    }
    try {
        // SELECT * : reste valable si la colonne « actif » n'existe pas encore.
        $st = db()->prepare('SELECT * FROM users WHERE id = ?');
        $st->execute([(int) $m[1]]);
        $u = $st->fetch();
        $empreinte = ($u && ($u['role'] ?? '') === 'admin' && (!isset($u['actif']) || $u['actif'])) ? $u['password_hash'] : null;
    } catch (Throwable $e) {
        return null;
    }
    if (!$empreinte || !hash_equals(apercuSignature((int) $m[1], (int) $m[2], (string) $empreinte), $m[3])) {
        return null;
    }
    return (int) $m[1];
}

function apercuAdmin(): bool
{
    static $actif = null;
    if ($actif === null) {
        $jeton = (string) ($_COOKIE[APERCU_COOKIE] ?? '');
        $actif = $jeton !== '' && apercuVerifier($jeton) !== null;
        if ($actif && !headers_sent()) {
            // Page propre à l'admin : ni mise en cache partagée, ni indexation.
            header('Cache-Control: private, no-store');
            header('X-Robots-Tag: noindex, nofollow', true);
        }
    }
    return $actif;
}

/** Ouvre (jeton de l'appli) ou ferme (?quitter) l'aperçu, puis renvoie à l'accueil. */
function apercuTraiter(): void
{
    $cookie = ['path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])];
    if (isset($_GET['quitter'])) {
        setcookie(APERCU_COOKIE, '', ['expires' => time() - 3600] + $cookie);
        header('Location: ' . siteUrl('/'), true, 303);
        exit;
    }
    $id = apercuVerifier((string) ($_GET['t'] ?? ''));
    if ($id === null) {
        header('Location: ' . siteUrl('/'), true, 303);
        exit;
    }
    $st = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
    $st->execute([$id]);
    $expire = time() + 30 * 86400;
    $jeton = $id . '.' . $expire . '.' . apercuSignature($id, $expire, (string) $st->fetchColumn());
    setcookie(APERCU_COOKIE, $jeton, ['expires' => $expire] + $cookie);
    header('Cache-Control: no-store');
    header('Location: ' . siteUrl('/'), true, 303);
    exit;
}

/**
 * E-mail envoyé avec les réglages de l'appli (Administration > E-mails) ;
 * faux si l'envoi n'y est pas configuré.
 */
function siteEmail(string $a, string $sujet, array $paragraphes, ?array $bouton = null, string $pied = ''): bool
{
    $fichier = __DIR__ . '/../app/data/email.php';
    if (!filter_var($a, FILTER_VALIDATE_EMAIL) || !is_file($fichier)) {
        return false;
    }
    if (!defined('APP_NAME')) {
        define('APP_NAME', 'NaturoVisio');
    }
    require_once $fichier;
    return emailPret() && emailEnvoyer($a, $sujet, emailGabarit($sujet, $paragraphes, $bouton, $pied));
}

/** Charge le moteur de réservation de l'appli ; false s'il est introuvable (site installé à part). */
function siteReservation(): bool
{
    $f = __DIR__ . '/../app/data/reservation.php';
    if (is_file($f)) {
        require_once $f;
    }
    return function_exists('resaOuverte');
}

/** Le praticien propose-t-il ses créneaux en ligne sur sa page (réservation activée et module réglé ainsi) ? */
function siteCreneaux(int $userId, array $blocRdv): bool
{
    try {
        return ($blocRdv['mode'] ?? 'creneaux') !== 'demande' && siteReservation() && resaOuverte(db(), $userId);
    } catch (Throwable $e) {
        return false; // tables pas encore créées : le formulaire de demande prend le relais
    }
}

/** Formats du module « Séances et tarifs » : ceux écrits sur la page, ou les séances des Réglages. */
function siteOffres(array $bloc, int $userId): array
{
    try {
        if (($bloc['source'] ?? 'libre') === 'prestations' && siteReservation() && ($p = resaPrestations(db(), $userId, false))) {
            return ppOffresPrestations($p);
        }
    } catch (Throwable $e) {
        // colonnes pas encore créées : la copie écrite sur la page est affichée
    }
    return $bloc['offres'];
}

/** Encadré affiché à la place de la prise de rendez-vous tant qu'elle est fermée. */
function rdvBientot(string $titre = 'La prise de rendez-vous en visio ouvre bientôt', string $theme = ''): string
{
    return '<div class="soon" id="liste-attente"><span class="soon-badge">Bientôt</span>'
        . '<strong>' . h($titre) . '</strong>'
        . '<p>Nous préparons l\'arrivée des premiers naturopathes sur NaturoVisio. Laissez votre e-mail : nous vous prévenons dès l\'ouverture, une seule fois.</p>'
        . listeAttenteForm($theme) . '</div>';
}

/*
 * Formulaires publics sans session (pas de cookie sur les pages d'articles) :
 * jeton signé horodaté + champ piège + délai minimal + limite par IP hachée.
 */
function formJeton(): string
{
    $t = (string) time();
    return $t . '.' . hash_hmac('sha256', 'form|' . $t, 'nv-form|' . SITE_DB_PASS . '|' . SITE_DB_NAME);
}

/** Vrai si le jeton est valide et que le formulaire a été rempli en plus de 3 s et moins de 6 h. Faux : à renvoyer, jamais « c'est noté ». */
function formJetonValide(string $jeton): bool
{
    if (!preg_match('/^(\d{10})\.([a-f0-9]{64})$/', $jeton, $m)) {
        return false;
    }
    $age = time() - (int) $m[1];
    return $age >= 3 && $age <= 6 * 3600
        && hash_equals(hash_hmac('sha256', 'form|' . $m[1], 'nv-form|' . SITE_DB_PASS . '|' . SITE_DB_NAME), $m[2]);
}

function ipHash(): string
{
    return hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . SITE_DB_NAME);
}

/** Chemin de la page courante, pour revenir après l'envoi d'un formulaire. */
function cheminCourant(): string
{
    $p = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    $base = siteBasePath();
    if ($base !== '' && str_starts_with($p, $base)) {
        $p = substr($p, strlen($base));
    }
    return preg_match('#^/[a-z0-9/-]*$#', $p) ? $p : '/';
}

/** Formulaire « Être prévenu(e) de l'ouverture » ($theme : catégorie présélectionnée). */
function listeAttenteForm(string $theme = ''): string
{
    $etat = $_GET['attente'] ?? '';
    if ($etat === 'ok') {
        return '<p class="attente-ok" role="status">C\'est noté : vous recevrez un e-mail à l\'ouverture des rendez-vous. Vous pourrez vous désinscrire à tout moment.</p>';
    }
    $opts = '';
    foreach (siteCategories() as $k => $c) {
        $label = $k === 'naturo' ? 'Autre / je ne sais pas encore' : $c['label'];
        $opts .= '<option value="' . h($k) . '"' . ($k === $theme ? ' selected' : '') . '>' . h($label) . '</option>';
    }
    $err = $etat === 'erreur' ? '<p class="attente-err" role="alert">Merci d\'indiquer une adresse e-mail valide et de cocher la case.</p>' : '';
    if ($etat === 'renvoyer') {
        $err = '<p class="attente-err" role="alert">La page était ouverte depuis trop longtemps : votre adresse n\'a pas été enregistrée. Merci de la saisir de nouveau.</p>';
    }
    return $err . '<form class="attente" method="post" action="' . h(siteUrl('/liste-attente')) . '">'
        . '<input type="hidden" name="jeton" value="' . h(formJeton()) . '">'
        . '<input type="hidden" name="retour" value="' . h(cheminCourant()) . '">'
        . '<div class="hp" aria-hidden="true"><label>Site web <input type="text" name="site_web" tabindex="-1" autocomplete="off"></label></div>'
        . '<div class="attente-row"><label class="sr" for="att-email">Votre e-mail</label>'
        . '<input id="att-email" type="email" name="email" required placeholder="Votre e-mail" autocomplete="email">'
        . '<label class="sr" for="att-theme">Ce qui vous amène</label><select id="att-theme" name="theme">' . $opts . '</select>'
        . '<button class="btn btn-primary" type="submit">Me prévenir</button></div>'
        . '<label class="attente-ok-rgpd"><input type="checkbox" name="ok_rgpd" value="1" required><span>J\'accepte que NaturoVisio conserve mon e-mail pour me prévenir de l\'ouverture (<a href="' . h(siteUrl('/confidentialite-site#liste-attente')) . '">confidentialité</a>).</span></label>'
        . '</form>';
}

/** Naturopathe relecteur d'un article (null si aucun ou si sa page n'est pas visible). */
function articleRelecteur(string $slug): ?array
{
    try {
        // En deux temps : le relecteur, puis sa page s'il est visible sur le site.
        $q = db()->prepare('SELECT user_id, relu_le FROM article_relecteurs WHERE slug = ?');
        $q->execute([$slug]);
        $r = $q->fetch();
        if (!$r) {
            return null;
        }
        $p = db()->prepare(praticiensVisiblesSql() . ' AND pp.user_id = ?');
        $p->execute([(int) $r['user_id']]);
        $pr = $p->fetch();
        return $pr ? $pr + ['relu_le' => $r['relu_le']] : null;
    } catch (Throwable $e) {
        return null;
    }
}

/** Slugs des articles relus par un praticien. */
function articlesReluesPar(int $userId): array
{
    try {
        $q = db()->prepare('SELECT slug FROM article_relecteurs WHERE user_id = ? ORDER BY relu_le DESC');
        $q->execute([$userId]);
        return $q->fetchAll(PDO::FETCH_COLUMN);
    } catch (Throwable $e) {
        return [];
    }
}

/** Date de dernière révision des pages fixes (accueil, praticiens, à propos…), AAAA-MM-JJ. */
const SITE_CONTENU_MAJ = '2026-12-21';

/** Date AAAA-MM-JJ en toutes lettres : « 21 décembre 2026 ». */
function dateFr(string $iso): string
{
    $mois = ['', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    [$a, $m, $j] = array_map('intval', explode('-', $iso));
    return ($j === 1 ? '1er' : $j) . ' ' . $mois[$m] . ' ' . $a;
}

/** Date de dernière révision d'une question (champ « maj », sinon la date des pages fixes). */
function questionMaj(array $q): string
{
    return $q['maj'] ?? SITE_CONTENU_MAJ;
}

/** L'organisation NaturoVisio, pour les données structurées (auteur, éditeur des pages). */
function siteOrganisationLd(): array
{
    $ed = siteEditeur();
    return [
        '@type' => 'Organization',
        'name' => 'NaturoVisio',
        'url' => siteUrl('/'),
        'logo' => ['@type' => 'ImageObject', 'url' => siteUrl('/assets/logo-naturovisio.png?v=2'), 'width' => 512, 'height' => 512],
        'email' => SITE_CONTACT,
        'parentOrganization' => ['@type' => 'Organization', 'name' => $ed['nom'], 'url' => $ed['site']],
    ];
}

/** Auteur des contenus du site. */
function siteAuteurLd(): array
{
    return ['@type' => 'Organization', 'name' => SITE_AUTEUR, 'url' => siteUrl('/a-propos')];
}

function siteUrl(string $path = '/'): string
{
    return rtrim(SITE_URL, '/') . $path;
}

/** Adresse publique de la page d'un praticien. */
function praticienUrl(string $slug): string
{
    if (SITE_SUBDOMAINS) {
        $parts = parse_url(SITE_URL);
        return ($parts['scheme'] ?? 'https') . '://' . $slug . '.' . $parts['host'] . '/';
    }
    return siteUrl('/naturopathe/' . rawurlencode($slug));
}

function questionUrl(string $slug): string
{
    return siteUrl('/questions/' . rawurlencode($slug));
}

function categorieUrl(string $cat): string
{
    return siteUrl('/questions/theme/' . rawurlencode($cat));
}

/** Libellés des thèmes (identiques à app/data/site-schema.php). */
function siteThemes(): array
{
    return [
        'digestion' => 'Digestion',
        'energie'   => 'Fatigue & sommeil',
        'stress'    => 'Stress & émotions',
        'hormones'  => 'Hormones & féminin',
        'peau'      => 'Peau',
        'immunite'  => 'Immunité & inflammation',
    ];
}

/**
 * Praticiens visibles : page publiée, compte actif, abonnement en cours et
 * formule Pro ou Premium (la page praticien n'est pas dans Essentiel), ou
 * administrateur.
 */
function praticiensVisiblesSql(): string
{
    return "SELECT pp.* FROM praticien_pages pp
            JOIN users u ON u.id = pp.user_id
            LEFT JOIN subscriptions s ON s.user_id = pp.user_id
            WHERE pp.publie = 1 AND u.actif = 1
              AND (u.role = 'admin'
                   OR (s.statut IN ('essai','actif') AND (s.date_fin IS NULL OR s.date_fin >= CURDATE())
                       AND (u.ia_premium = 1 OR u.formule IS NULL OR u.formule <> 'essentiel')))";
}

function getPraticien(string $slug): ?array
{
    $stmt = db()->prepare(praticiensVisiblesSql() . " AND pp.slug = ?");
    $stmt->execute([$slug]);
    return $stmt->fetch() ?: null;
}

function getPraticiens(?string $theme = null): array
{
    $sql = praticiensVisiblesSql();
    $params = [];
    if ($theme !== null) {
        $sql .= " AND FIND_IN_SET(?, pp.themes)";
        $params[] = $theme;
    }
    $stmt = db()->prepare($sql . " ORDER BY pp.updated_at DESC");
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function startSession(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        // Cookie propre au site public : ne se mélange pas avec la session de
        // l'appli quand les deux sont sur le même domaine.
        session_name('NVSESS');
        session_set_cookie_params(['path' => (SITE_SUBDOMAINS ? '/' : (siteBasePath() ?: '/')), 'httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
        session_start();
    }
}

function csrfToken(): string
{
    startSession();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function notFound(): void
{
    http_response_code(404);
    $meta = ['title' => 'Page introuvable | NaturoVisio', 'description' => '', 'canonical' => null, 'noindex' => true];
    require __DIR__ . '/header.php';
    echo '<section><div class="wrap"><h1>Page introuvable</h1><p class="lead">Cette page n\'existe pas ou n\'est plus en ligne.</p>'
       . '<p><a class="btn btn-primary" href="' . h(siteUrl('/')) . '">Retour à l\'accueil</a></p></div></section>';
    require __DIR__ . '/footer.php';
    exit;
}

/** Où consulte ce praticien : « en visio », « au cabinet à Rennes », « à Rennes et en visio ». */
function praticienOu(array $p): string
{
    $ville = (string) ($p['ville'] ?? '');
    return match ($p['modalites'] ?? 'visio') {
        'cabinet' => 'au cabinet' . ($ville !== '' ? ' à ' . $ville : ''),
        'mixte' => ($ville !== '' ? 'à ' . $ville . ' et ' : 'au cabinet et ') . 'en visio',
        default => 'en visio',
    };
}

/** Le visiteur choisit-il son créneau en ligne sur la page de ce praticien ? */
function praticienReservable(array $p): bool
{
    require_once __DIR__ . '/page-praticien.php';
    foreach (ppBlocs($p) as $b) {
        if ($b['type'] === 'rdv' && $b['visible']) {
            return siteCreneaux((int) $p['user_id'], $b);
        }
    }
    return siteCreneaux((int) $p['user_id'], []);
}

/** Carte de présentation d'un praticien (annuaire, accueil). */
function praticienCard(array $p): string
{
    $themes = siteThemes();
    $tags = '';
    foreach (array_filter(explode(',', (string) $p['themes'])) as $t) {
        if (isset($themes[$t])) {
            $tags .= '<span>' . h($themes[$t]) . '</span>';
        }
    }
    return '<a class="card" href="' . h(praticienUrl($p['slug'])) . '">'
        . '<h3 style="margin:0">' . h($p['nom_affiche']) . '</h3>'
        . '<span class="meta">' . h($p['titre']) . ' · ' . h(praticienOu($p)) . (($p['modalites'] ?? 'visio') === 'visio' && $p['ville'] ? ' · ' . h($p['ville']) : '') . '</span>'
        . ($p['accroche'] ? '<span>' . h($p['accroche']) . '</span>' : '')
        . ($tags ? '<span class="tags">' . $tags . '</span>' : '')
        . '<span style="margin-top:auto;padding-top:.6em;font-weight:600;color:var(--sage)">' . (praticienReservable($p) ? 'Voir la page et réserver' : 'Voir la page et demander un rendez-vous') . ' →</span>'
        . '</a>';
}

/** Liste de questions groupées par catégorie, filtrable (site.js). */
/** Liste groupée par thème ; $max limite le nombre affiché par thème (lien vers la page thème). */
function questionsList(array $questions, int $max = 0): string
{
    $html = '';
    foreach (siteCategories() as $key => $c) {
        $items = array_values(array_filter($questions, fn($q) => $q['cat'] === $key));
        if (!$items) {
            continue;
        }
        $total = count($items);
        if ($max > 0) {
            // Les articles longs d'abord.
            usort($items, fn($a, $b) => (int) empty($a['sections']) <=> (int) empty($b['sections']));
        }
        $html .= '<div class="faq-group" data-qgroup><h3><span aria-hidden="true">' . $c['icon'] . '</span><a href="' . h(categorieUrl($key)) . '">' . h($c['label']) . '</a></h3><ul class="qlist">';
        foreach ($items as $i => $q) {
            // Au-delà de $max : masquée, mais trouvée par la recherche et les filtres.
            $extra = $max > 0 && $i >= $max ? ' data-extra hidden' : '';
            $html .= '<li data-qitem' . $extra . ' data-cat="' . h($q['cat']) . '" data-k="' . h(strip_tags(implode(' ', $q['r']))) . '"><a href="' . h(questionUrl($q['slug'])) . '">' . h($q['q']) . '</a></li>';
        }
        $html .= '</ul>';
        if ($max > 0 && $total > $max) {
            $html .= '<p class="qmore"><a href="' . h(categorieUrl($key)) . '">Voir les ' . $total . ' questions : ' . h($c['label']) . ' →</a></p>';
        }
        $html .= '</div>';
    }
    return $html;
}

function questionsFilters(): string
{
    $html = '<div class="searchbox"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5" stroke-linecap="round"/></svg>'
          . '<input type="search" id="q" placeholder="Ex. : pourquoi suis-je toujours fatigué ?" aria-label="Rechercher une question"></div>'
          . '<div class="chips" role="group" aria-label="Filtrer par thème"><button class="chip" aria-pressed="true" data-cat="all">Tout</button>';
    foreach (siteCategories() as $key => $c) {
        $html .= '<button class="chip" aria-pressed="false" data-cat="' . h($key) . '">' . h($c['label']) . '</button>';
    }
    return $html . '</div>';
}
