<?php
/**
 * NaturoVisio, site public : routeur.
 *
 * /                         accueil
 * /questions                toutes les questions
 * /questions/{slug}         une question
 * /questions/theme/{cat}    toutes les questions d'un thème
 * /naturopathes             annuaire des praticiens
 * /naturopathes/{theme}     annuaire par thème (?theme=... redirige ici)
 * /naturopathe/{slug}       page d'un praticien (ou {slug}.naturovisio.fr)
 * /demande                  POST : demande de rendez-vous
 * /creneaux, /reserver      POST : créneaux libres (JSON), prise de rendez-vous
 * /praticiens               page pour les naturopathes
 * /liste-attente (POST)    inscription « me prévenir de l'ouverture »
 * /tchat                   bulle de discussion (JSON) ; /telegram-webhook : réponses de l'équipe
 * /fondateurs               invitation naturopathes fondateurs (non référencée)
 * /plan-du-site             plan du site lisible (version Google : /sitemap.xml)
 * /a-propos                 qui sommes-nous, charte éditoriale
 * /mentions-legales (site et appli)
 * /confidentialite-site : données recueillies par le site public
 * /conditions, /confidentialite, /contrat-donnees : textes de l'appli (praticiens et clients)
 * /sitemap.xml, /robots.txt
 */
require __DIR__ . '/includes/bootstrap.php';

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = '/' . trim(rawurldecode($path), '/');

// Site installé dans un sous-dossier (ex. https://naturo.pertec.fr/site) :
// on retire ce préfixe pour router.
$base = siteBasePath();
if ($base !== '' && ($path === $base || strpos($path, $base . '/') === 0)) {
    $path = '/' . trim(substr($path, strlen($base)), '/');
}

// Une seule adresse par page pour Google : sans « www » et sans « / » final.
$query = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_QUERY);
$hoteDemande = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
$methode = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (in_array($methode, ['GET', 'HEAD'], true)) {
    $uriBrute = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $avecSlash = $path !== '/' && substr($uriBrute, -1) === '/';
    $hoteWww = strpos($hoteDemande, 'www.') === 0 && !SITE_SUBDOMAINS;
    if ($avecSlash || $hoteWww) {
        header('Location: ' . siteUrl($path === '/' ? '/' : $path) . ($query ? '?' . $query : ''), true, 301);
        exit;
    }
}

// Sous-domaine praticien : stephanie-perrin.naturovisio.fr
if (SITE_SUBDOMAINS) {
    $mainHost = parse_url(SITE_URL, PHP_URL_HOST);
    $host = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
    if ($host !== $mainHost && substr($host, -strlen('.' . $mainHost)) === '.' . $mainHost) {
        $sub = substr($host, 0, -strlen('.' . $mainHost));
        if ($sub === 'www') {
            header('Location: ' . siteUrl($path === '/' ? '/' : $path), true, 301);
            exit;
        }
        if ($path === '/') {
            $slug = $sub;
            require __DIR__ . '/pages/praticien.php';
            exit;
        }
        if ($path === '/demande' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            require __DIR__ . '/pages/demande.php';
            exit;
        }
        if (in_array($path, ['/creneaux', '/reserver'], true) && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            require __DIR__ . '/pages' . $path . '.php';
            exit;
        }
        // Toute autre adresse sur un sous-domaine renvoie vers le site principal.
        header('Location: ' . siteUrl($path), true, 301);
        exit;
    }
}

if ($path === '/') {
    require __DIR__ . '/pages/home.php';
} elseif ($path === '/questions') {
    require __DIR__ . '/pages/questions.php';
} elseif (preg_match('#^/questions/theme/([a-z]+)$#', $path, $m)) {
    $categorie = $m[1];
    require __DIR__ . '/pages/categorie.php';
} elseif (preg_match('#^/questions/([a-z0-9-]+)$#', $path, $m)) {
    $slug = $m[1];
    require __DIR__ . '/pages/question.php';
} elseif ($path === '/naturopathes') {
    if (isset($_GET['theme']) && array_key_exists($_GET['theme'], siteThemes())) {
        header('Location: ' . siteUrl('/naturopathes/' . $_GET['theme']), true, 301);
        exit;
    }
    $theme = null;
    require __DIR__ . '/pages/naturopathes.php';
} elseif (preg_match('#^/naturopathes/([a-z]+)$#', $path, $m) && array_key_exists($m[1], siteThemes())) {
    $theme = $m[1];
    require __DIR__ . '/pages/naturopathes.php';
} elseif (preg_match('#^/naturopathe/([a-z0-9-]+)$#', $path, $m)) {
    $slug = $m[1];
    if (SITE_SUBDOMAINS) {
        header('Location: ' . praticienUrl($slug), true, 301);
        exit;
    }
    require __DIR__ . '/pages/praticien.php';
} elseif ($path === '/apercu-praticien' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    require __DIR__ . '/pages/apercu-praticien.php';
} elseif ($path === '/demande' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    require __DIR__ . '/pages/demande.php';
} elseif (in_array($path, ['/creneaux', '/reserver'], true) && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    require __DIR__ . '/pages' . $path . '.php';
} elseif ($path === '/praticiens') {
    require __DIR__ . '/pages/praticiens.php';
} elseif ($path === '/apercu') {
    apercuTraiter();
} elseif ($path === '/a-propos') {
    require __DIR__ . '/pages/a-propos.php';
} elseif ($path === '/mentions-legales') {
    require __DIR__ . '/pages/mentions.php';
} elseif ($path === '/conditions') {
    require __DIR__ . '/pages/conditions.php';
} elseif ($path === '/confidentialite') {
    require __DIR__ . '/pages/confidentialite.php';
} elseif ($path === '/confidentialite-site') {
    require __DIR__ . '/pages/confidentialite-site.php';
} elseif ($path === '/contrat-donnees') {
    require __DIR__ . '/pages/contrat-donnees.php';
} elseif (in_array($path, ['/cgv', '/cgu'], true)) {
    header('Location: ' . siteUrl('/conditions'), true, 301);
    exit;
} elseif ($path === '/tchat') {
    require __DIR__ . '/pages/tchat-api.php';
} elseif ($path === '/telegram-webhook' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    require __DIR__ . '/pages/telegram-webhook.php';
} elseif ($path === '/liste-attente' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    require __DIR__ . '/pages/liste-attente.php';
} elseif ($path === '/fondateurs') {
    require __DIR__ . '/pages/fondateurs.php';
} elseif ($path === '/plan-du-site') {
    require __DIR__ . '/pages/plan-du-site.php';
} elseif ($path === '/sitemap.xml') {
    require __DIR__ . '/pages/sitemap.php';
} elseif ($path === '/robots.txt') {
    header('Content-Type: text/plain; charset=utf-8');
    echo siteNoindex()
        ? "User-agent: *\nDisallow: /\n"
        : "User-agent: *\nAllow: /\nDisallow: /demande\nDisallow: /creneaux\nDisallow: /reserver\n\nSitemap: " . siteUrl('/sitemap.xml') . "\n";
} else {
    notFound();
}
