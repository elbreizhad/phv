<?php
/**
 * Mise en page du PHV réglée depuis le constructeur (onglet « Mise en page ») :
 * enregistre la préconfiguration du praticien (tous ses PHV) et renvoie le rendu
 * à jour (feuille de style du document, classes, en-tête, fin), identique au PDF.
 *
 * POST JSON {op: 'reglages', reglages: {...}} | {op: 'logo_retirer'}
 * POST multipart op=logo, logo=<fichier>
 */
require_once __DIR__ . '/../data/phv-style.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$rep = function (int $code, array $d): void {
    http_response_code($code);
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    $rep(405, ['erreur' => 'Méthode non autorisée.']);
}
// Requêtes venant d'un autre site : refusées (cookie de session SameSite, pas de jeton)
$origine = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origine !== '') {
    $hote = parse_url($origine, PHP_URL_HOST) . (parse_url($origine, PHP_URL_PORT) ? ':' . parse_url($origine, PHP_URL_PORT) : '');
    if (strcasecmp($hote, $_SERVER['HTTP_HOST'] ?? '') !== 0) {
        $rep(403, ['erreur' => 'Origine non autorisée.']);
    }
}
$db = getDB();
$userId = (int) currentUserId();
$style = phvStyleCharger($db, $userId);
$ancienLogo = $style['logo'];

$entree = (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false)
    ? (json_decode((string) file_get_contents('php://input'), true) ?: []) : $_POST;
$op = (string) ($entree['op'] ?? '');

if ($op === 'reglages') {
    $in = is_array($entree['reglages'] ?? null) ? $entree['reglages'] : [];
    unset($in['logo']); // le logo ne vient que d'un envoi de fichier
    $in['citation_afficher'] = !empty($in['citation_afficher']) ? 1 : 0;
    $in['infos'] = array_values((array) ($in['infos'] ?? []));
    if (isset($in['modele_defaut']) && $in['modele_defaut'] !== 'base' && $in['modele_defaut'] !== 'vide') {
        require_once __DIR__ . '/../data/phv-beta.php';
        if (!isset(phvModeles($db, $userId)[(int) $in['modele_defaut']])) {
            unset($in['modele_defaut']);
        }
    }
    $style = phvStyleNettoyer($in, $style);
} elseif ($op === 'logo') {
    $f = $_FILES['logo'] ?? null;
    $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = ($f && ($f['error'] ?? 1) === UPLOAD_ERR_OK && is_uploaded_file($f['tmp_name'])) ? (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) : null;
    if (!$mime || !isset($types[$mime]) || $f['size'] > 2 * 1024 * 1024 || !@getimagesize($f['tmp_name'])) {
        $rep(400, ['erreur' => 'Logo refusé : image JPEG, PNG ou WebP de 2 Mo maximum.']);
    }
    $nom = bin2hex(random_bytes(12)) . '.' . $types[$mime];
    if (!imageEnregistrer($f['tmp_name'], $mime, phvStyleLogoDir($userId) . '/' . $nom, 1200)) {
        $rep(500, ['erreur' => "Le logo n'a pas pu être enregistré sur le serveur."]);
    }
    $style['logo'] = 'phv/' . $userId . '/' . $nom;
} elseif ($op === 'logo_retirer') {
    $style['logo'] = null;
} else {
    $rep(400, ['erreur' => 'Demande inconnue.']);
}

phvStyleEnregistrer($db, $userId, $style);
if ($ancienLogo && $ancienLogo !== $style['logo'] && strpos($ancienLogo, 'phv/' . $userId . '/') === 0) {
    @unlink(dirname(__DIR__) . '/uploads/' . $ancienLogo);
}
$rep(200, [
    'ok' => true,
    'css' => phvStyleCssPortee($style),
    'classes' => phvStyleClasses($style),
    'entete' => phvStyleRenduEntete($style, phvStylePraticien($db, $userId, $style)),
    'fin' => phvStyleRenduFin($style),
    'logo' => phvStyleLogoUrl($style['logo']),
    'style' => $style,
]);
