<?php
/**
 * Lien entre l'appli et les contenus du site public (dossier du site
 * naturovisio.fr) : liste des articles, pour l'administration des relecteurs.
 */

/** Dossier du site public, s'il est accessible depuis l'appli. */
function siteDossierPublic(): ?string
{
    $candidats = [];
    if (defined('SITE_TARGET_DIR') && SITE_TARGET_DIR !== '') {
        $candidats[] = SITE_TARGET_DIR;
    }
    $candidats[] = dirname(__DIR__, 2); // public_html/app/data -> public_html (ou racine du dépôt)
    $candidats[] = dirname(__DIR__) . '/site'; // installation par défaut dans app/site
    foreach ($candidats as $d) {
        if (is_file($d . '/data/questions.php')) {
            return $d;
        }
    }
    return null;
}

/** Articles du site : [slug => ['q' => ..., 'cat' => ..., 'cat_label' => ...]], groupés par thème. */
function siteArticlesPublic(): array
{
    $d = siteDossierPublic();
    if (!$d) {
        return [];
    }
    if (!function_exists('siteToutesQuestions')) {
        require_once $d . '/data/questions.php';
    }
    $cats = siteCategories();
    $out = [];
    foreach (array_keys($cats) as $cat) {
        foreach (siteToutesQuestions() as $q) {
            if ($q['cat'] === $cat) {
                $out[$q['slug']] = ['q' => $q['q'], 'cat' => $cat, 'cat_label' => $cats[$cat]['label']];
            }
        }
    }
    return $out;
}

/** Libellé d'un thème du site (liste d'attente, candidatures). */
function siteThemeLibelle(string $cle): string
{
    $d = siteDossierPublic();
    if ($d && !function_exists('siteCategories')) {
        require_once $d . '/data/questions.php';
    }
    if ($cle === 'autre') {
        return 'Autre / ne sait pas';
    }
    if ($cle === 'generaliste') {
        return 'Généraliste';
    }
    return function_exists('siteCategories') ? (siteCategories()[$cle]['label'] ?? $cle) : $cle;
}

/** La prise de rendez-vous est-elle ouverte sur le site public (data/ouverture.php du site) ? */
function siteRdvOuvert(): bool
{
    $f = (siteDossierPublic() ?? '') . '/data/ouverture.php';
    if (!defined('SITE_RDV_OUVERT') && is_file($f)) {
        require_once $f;
    }
    return defined('SITE_RDV_OUVERT') && SITE_RDV_OUVERT;
}
