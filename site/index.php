<?php
/**
 * NaturoVisio, site public : routeur.
 *
 * /                         accueil
 * /questions                toutes les questions
 * /questions/{slug}         une question
 * /naturopathes             annuaire des praticiens (?theme=...)
 * /naturopathe/{slug}       page d'un praticien (ou {slug}.naturovisio.fr)
 * /demande                  POST : demande de rendez-vous
 * /praticiens               page pour les naturopathes
 * /mentions-legales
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
        // Toute autre adresse sur un sous-domaine renvoie vers le site principal.
        header('Location: ' . siteUrl($path), true, 301);
        exit;
    }
}

if ($path === '/') {
    require __DIR__ . '/pages/home.php';
} elseif ($path === '/questions') {
    require __DIR__ . '/pages/questions.php';
} elseif (preg_match('#^/questions/([a-z0-9-]+)$#', $path, $m)) {
    $slug = $m[1];
    require __DIR__ . '/pages/question.php';
} elseif ($path === '/naturopathes') {
    require __DIR__ . '/pages/naturopathes.php';
} elseif (preg_match('#^/naturopathe/([a-z0-9-]+)$#', $path, $m)) {
    $slug = $m[1];
    if (SITE_SUBDOMAINS) {
        header('Location: ' . praticienUrl($slug), true, 301);
        exit;
    }
    require __DIR__ . '/pages/praticien.php';
} elseif ($path === '/demande' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    require __DIR__ . '/pages/demande.php';
} elseif ($path === '/praticiens') {
    require __DIR__ . '/pages/praticiens.php';
} elseif ($path === '/mentions-legales') {
    require __DIR__ . '/pages/mentions.php';
} elseif ($path === '/sitemap.xml') {
    require __DIR__ . '/pages/sitemap.php';
} elseif ($path === '/robots.txt') {
    header('Content-Type: text/plain; charset=utf-8');
    echo siteNoindex()
        ? "User-agent: *\nDisallow: /\n"
        : "User-agent: *\nAllow: /\nDisallow: /demande\n\nSitemap: " . siteUrl('/sitemap.xml') . "\n";
} else {
    notFound();
}
