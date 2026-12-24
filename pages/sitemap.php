<?php
header('Content-Type: application/xml; charset=utf-8');

// [adresse, date de dernière modification AAAA-MM-JJ]
$urls = [];
foreach (['/', '/questions', '/praticiens', '/a-propos', '/plan-du-site', '/mentions-legales', '/confidentialite-site', '/confidentialite', '/conditions', '/contrat-donnees'] as $chemin) {
    $urls[] = [siteUrl($chemin), SITE_CONTENU_MAJ];
}
foreach (array_keys(siteCategories()) as $cat) {
    $urls[] = [categorieUrl($cat), SITE_CONTENU_MAJ];
}
foreach (siteToutesQuestions() as $q) {
    $urls[] = [questionUrl($q['slug']), questionMaj($q)];
}
try {
    if (SITE_RDV_OUVERT && getPraticiens()) {
        $urls[] = [siteUrl('/naturopathes'), SITE_CONTENU_MAJ];
    }
    foreach (SITE_RDV_OUVERT ? siteThemes() : [] as $theme => $label) {
        // Un thème sans naturopathe n'est pas référencé (page en noindex) : pas dans le plan.
        if (getPraticiens($theme)) {
            $urls[] = [siteUrl('/naturopathes/' . $theme), SITE_CONTENU_MAJ];
        }
    }
    foreach (getPraticiens() as $p) {
        $urls[] = [praticienUrl($p['slug']), substr((string) $p['updated_at'], 0, 10)];
    }
} catch (Throwable $e) {
    // base indisponible : le plan du site reste valable sans les praticiens
}

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as [$u, $d]) {
    echo '  <url><loc>' . htmlspecialchars($u, ENT_XML1, 'UTF-8') . '</loc>'
        . (preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? '<lastmod>' . $d . '</lastmod>' : '') . "</url>\n";
}
echo "</urlset>\n";
