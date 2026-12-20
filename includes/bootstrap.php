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
require __DIR__ . '/../data/questions.php';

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

/** Pages exclues de Google tant que le site est en test (SITE_NOINDEX). */
function siteNoindex(): bool
{
    return defined('SITE_NOINDEX') && SITE_NOINDEX;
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
        . '<span class="meta">' . h($p['titre']) . ' · en visio' . ($p['ville'] ? ' · ' . h($p['ville']) : '') . '</span>'
        . ($p['accroche'] ? '<span>' . h($p['accroche']) . '</span>' : '')
        . ($tags ? '<span class="tags">' . $tags . '</span>' : '')
        . '<span style="margin-top:auto;padding-top:.6em;font-weight:600;color:var(--sage)">Voir la page et réserver →</span>'
        . '</a>';
}

/** Liste de questions groupées par catégorie, filtrable (site.js). */
function questionsList(array $questions): string
{
    $html = '';
    foreach (siteCategories() as $key => $c) {
        $items = array_filter($questions, fn($q) => $q['cat'] === $key);
        if (!$items) {
            continue;
        }
        $html .= '<div class="faq-group" data-qgroup><h3><span aria-hidden="true">' . $c['icon'] . '</span>' . h($c['label']) . '</h3><ul class="qlist">';
        foreach ($items as $q) {
            $html .= '<li data-qitem data-cat="' . h($q['cat']) . '" data-k="' . h(strip_tags(implode(' ', $q['r']))) . '"><a href="' . h(questionUrl($q['slug'])) . '">' . h($q['q']) . '</a></li>';
        }
        $html .= '</ul></div>';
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
