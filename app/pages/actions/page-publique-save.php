<?php
/**
 * Action : enregistrer la page publique du praticien.
 */
require_once __DIR__ . '/../../data/site-schema.php';

$db = getDB();
$userId = currentUserId();

$champ = fn(string $k, int $max) => mb_substr(trim(getPost($k)), 0, $max, 'UTF-8');

$slug = strtolower($champ('slug', 60));
$nomAffiche = $champ('nom_affiche', 150);
$email = $champ('email_public', 255);

$reserves = ['www', 'app', 'admin', 'api', 'mail', 'smtp', 'ftp', 'webmail', 'cpanel', 'blog', 'questions', 'naturopathes', 'praticiens', 'demande', 'static', 'assets'];
$erreurs = [];
if ($nomAffiche === '') {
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
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $erreurs[] = "l'e-mail affiché n'est pas valide";
}
if ($erreurs) {
    flashSet('error', 'Page non enregistrée : ' . implode(' ; ', $erreurs) . '.');
    redirect('ma-page-publique');
}

$themes = array_values(array_intersect(array_keys(siteThemes()), (array) ($_POST['themes'] ?? [])));

$data = [
    'slug' => $slug,
    'publie' => !empty($_POST['publie']) ? 1 : 0,
    'nom_affiche' => $nomAffiche,
    'titre' => $champ('titre', 150) ?: 'Naturopathe',
    'accroche' => $champ('accroche', 255) ?: null,
    'presentation' => $champ('presentation', 5000) ?: null,
    'ville' => $champ('ville', 100) ?: null,
    'email_public' => $email ?: null,
    'telephone_public' => $champ('telephone_public', 30) ?: null,
    'duree_premiere' => $champ('duree_premiere', 30) ?: '1 h 15',
    'prix_premiere' => $champ('prix_premiere', 30) ?: null,
    'duree_suivi' => $champ('duree_suivi', 30) ?: '45 min',
    'prix_suivi' => $champ('prix_suivi', 30) ?: null,
    'certification' => $champ('certification', 255) ?: null,
    'siret' => $champ('siret', 20) ?: null,
    'themes' => implode(',', $themes) ?: null,
];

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
    // Course rare : un autre praticien a pris l'adresse entre-temps (index unique).
    flashSet('error', "Page non enregistrée : cette adresse de page vient d'être prise, choisissez-en une autre.");
    redirect('ma-page-publique');
}

flashSet('success', $data['publie'] ? 'Page enregistrée et publiée.' : 'Page enregistrée (non publiée).');
redirect('ma-page-publique');
