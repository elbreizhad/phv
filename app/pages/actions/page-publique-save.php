<?php
/**
 * Action : enregistrer la page publique du praticien (constructeur par modules).
 * Les modules, l'apparence et l'en-tête sont nettoyés par includes/page-praticien.php
 * du site (même code que l'affichage et l'aperçu).
 */
require_once __DIR__ . '/../../data/site-schema.php';
require_once __DIR__ . '/../../data/site-public.php';
require_once __DIR__ . '/../../data/factures.php';

$db = getDB();
$userId = (int) currentUserId();

$dossierSite = siteDossierPublic();
if (!$dossierSite || !is_file($dossierSite . '/includes/page-praticien.php')) {
    flashSet('error', 'Page non enregistrée : le site public est introuvable depuis l\'appli (réglez SITE_TARGET_DIR).');
    redirect('ma-page-publique');
}
require_once $dossierSite . '/includes/page-praticien.php';

$identite = ppIdentiteNettoyer($_POST, array_keys(siteThemes()), $userId);
$slug = strtolower(mb_substr(trim((string) getPost('slug')), 0, 60, 'UTF-8'));
$emailSaisi = trim((string) getPost('email_public'));

$reserves = ['www', 'app', 'admin', 'api', 'mail', 'smtp', 'ftp', 'webmail', 'cpanel', 'blog', 'questions', 'naturopathes', 'praticiens', 'demande', 'static', 'assets', 'apercu', 'apercu-praticien'];
$erreurs = [];
if ($identite['nom_affiche'] === '') {
    $erreurs[] = 'le nom affiché est obligatoire';
}
if (!preg_match('/^[a-z0-9](?:[a-z0-9-]{1,58})[a-z0-9]$/', $slug) || strpos($slug, '--') !== false) {
    $erreurs[] = "l'adresse de la page doit contenir 3 à 60 caractères : lettres minuscules, chiffres et tirets simples (ni au début ni à la fin)";
} elseif (in_array($slug, $reserves, true)) {
    $erreurs[] = "cette adresse de page est réservée, choisissez-en une autre";
} else {
    $dup = $db->prepare("SELECT 1 FROM praticien_pages WHERE slug = ? AND user_id != ?");
    $dup->execute([$slug, $userId]);
    if ($dup->fetch()) {
        $erreurs[] = "cette adresse de page est déjà prise par un autre praticien";
    }
}
if ($emailSaisi !== '' && $identite['email_public'] === null) {
    $erreurs[] = "l'e-mail affiché n'est pas valide";
}

$blocs = ppBlocsNettoyer((string) getPost('blocs_json'), $userId);
$apparence = ppApparenceNettoyer(['couleur' => getPost('couleur'), 'entete' => getPost('entete'), 'police' => getPost('police')]);

if ($erreurs) {
    // Le travail en cours n'est pas perdu : brouillon gardé en session, rendu au rechargement.
    $_SESSION['page_publique_brouillon'] = ['post' => $_POST, 'blocs' => $blocs];
    flashSet('error', 'Page non enregistrée : ' . implode(' ; ', $erreurs) . '.');
    redirect('ma-page-publique');
}

$data = $identite + [
    'slug' => $slug,
    'publie' => !empty($_POST['publie']) ? 1 : 0,
    'blocs' => json_encode($blocs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    'apparence' => json_encode($apparence),
] + ppColonnesHeritees($blocs);
// SIRET : celui du cabinet (Réglages) ; s'il est vide, la page garde le sien
if ($siret = factureEmetteur($db, $userId)['siret']) {
    $data['siret'] = mb_substr($siret, 0, 20);
}

$cols = array_keys($data);
$existe = $db->prepare("SELECT 1 FROM praticien_pages WHERE user_id = ?");
$existe->execute([$userId]);
try {
    if ($existe->fetch()) {
        // UPDATE ciblé sur ce praticien : jamais la page d'un autre.
        $sql = "UPDATE praticien_pages SET " . implode(', ', array_map(fn($c) => "$c = ?", $cols)) . " WHERE user_id = ?";
        $db->prepare($sql)->execute(array_merge(array_values($data), [$userId]));
    } else {
        $sql = "INSERT INTO praticien_pages (user_id, " . implode(', ', $cols) . ")
                VALUES (?, " . implode(', ', array_fill(0, count($cols), '?')) . ")";
        $db->prepare($sql)->execute(array_merge([$userId], array_values($data)));
    }
} catch (PDOException $e) {
    if (($e->errorInfo[1] ?? 0) !== 1062) {
        throw $e;
    }
    $_SESSION['page_publique_brouillon'] = ['post' => $_POST, 'blocs' => $blocs];
    flashSet('error', "Page non enregistrée : cette adresse de page vient d'être prise, choisissez-en une autre.");
    redirect('ma-page-publique');
}

// Photos qui ne servent plus : supprimées (uniquement celles de ce praticien)
$utilisees = [$identite['photo']];
array_walk_recursive($blocs, function ($v, $k) use (&$utilisees) {
    if ($k === 'photo' && $v) {
        $utilisees[] = $v;
    }
});
$dir = dirname(__DIR__, 2) . '/uploads/page/' . $userId;
foreach (glob($dir . '/*.jpg') ?: [] as $fichier) {
    // marge d'une heure : une photo tout juste envoyée dans un autre onglet n'est pas effacée
    if (!in_array('page/' . $userId . '/' . basename($fichier), $utilisees, true) && filemtime($fichier) < time() - 3600) {
        @unlink($fichier);
    }
}

flashSet('success', $data['publie'] ? 'Page enregistrée et publiée.' : 'Page enregistrée (non publiée).');
redirect('ma-page-publique');
