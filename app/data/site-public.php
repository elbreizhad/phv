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

function pagePubliqueSlug(string $s): string {
    $s = strtr(mb_strtolower($s, 'UTF-8'), [
        'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ã' => 'a', 'ç' => 'c',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'í' => 'i',
        'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ú' => 'u',
        'ÿ' => 'y', 'ñ' => 'n', 'œ' => 'oe', 'æ' => 'ae',
    ]);
    return trim(preg_replace('/[^a-z0-9]+/', '-', $s), '-');
}

/**
 * Page publique du praticien, avec son jeton d'aperçu. Brouillon non publié
 * créé s'il n'existe pas ($nouvelle passe alors à true). @throws PDOException
 */
function pagePubliqueObtenir(PDO $db, int $userId, bool &$nouvelle = false): array
{
    $stmt = $db->prepare("SELECT * FROM praticien_pages WHERE user_id = ?");
    $stmt->execute([$userId]);
    $pp = $stmt->fetch() ?: null;
    if (!$pp) {
        $st = $db->prepare("SELECT prenom, nom, email, siret, adresse FROM users WHERE id = ?");
        $st->execute([$userId]);
        $user = $st->fetch() ?: [];
        require_once __DIR__ . '/adresses.php';
        $st = $db->prepare('SELECT * FROM user_settings WHERE user_id = ?');
        $st->execute([$userId]);
        $reg = $st->fetch() ?: [];
        $nom = trim(($user['prenom'] ?? '') . ' ' . ($user['nom'] ?? ''));
        $base = pagePubliqueSlug($nom) ?: 'naturopathe';
        $base = strlen($base) < 3 ? $base . '-naturo' : substr($base, 0, 54);
        $slug = $base;
        $pris = $db->prepare("SELECT 1 FROM praticien_pages WHERE slug = ?");
        for ($i = 2; $i < 50; $i++) {
            $pris->execute([$slug]);
            if (!$pris->fetch()) {
                break;
            }
            $slug = $base . '-' . $i;
        }
        $db->prepare("INSERT INTO praticien_pages (user_id, slug, publie, nom_affiche, email_public, siret, ville) VALUES (?, ?, 0, ?, ?, ?, ?)")
            ->execute([$userId, $slug, $nom ?: 'Naturopathe', $user['email'] ?? null, $user['siret'] ?? null, adresseCabinet($reg, $user)['ville'] ?: null]);
        $stmt->execute([$userId]);
        $pp = $stmt->fetch();
        $nouvelle = true;
    }
    if (empty($pp['apercu_jeton'])) {
        $pp['apercu_jeton'] = bin2hex(random_bytes(16));
        $db->prepare("UPDATE praticien_pages SET apercu_jeton = ? WHERE id = ?")->execute([$pp['apercu_jeton'], $pp['id']]);
    }
    return $pp;
}

/** Adresse publique de la page. */
function pagePubliqueUrl(string $slug): string
{
    return SITE_PUBLIC_SUBDOMAINS
        ? preg_replace('#^(https?://)#', '$1' . $slug . '.', SITE_PUBLIC_URL) . '/'
        : SITE_PUBLIC_URL . '/naturopathe/' . $slug;
}
