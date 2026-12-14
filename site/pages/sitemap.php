<?php
header('Content-Type: application/xml; charset=utf-8');

$urls = [siteUrl('/'), siteUrl('/questions'), siteUrl('/naturopathes'), siteUrl('/praticiens'), siteUrl('/mentions-legales')];
foreach (siteQuestions() as $q) {
    $urls[] = questionUrl($q['slug']);
}
try {
    foreach (getPraticiens() as $p) {
        $urls[] = praticienUrl($p['slug']);
    }
} catch (Throwable $e) {
    // base indisponible : le plan du site reste valable sans les praticiens
}

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as $u) {
    echo '  <url><loc>' . htmlspecialchars($u, ENT_XML1, 'UTF-8') . "</loc></url>\n";
}
echo "</urlset>\n";
