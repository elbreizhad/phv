<?php
require_once __DIR__ . '/../data/reglages.php';
/**
 * Fonctions utilitaires
 */

function e(?string $str): string {
    return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
}

function redirect(string $page, array $params = []): void {
    $url = APP_URL . '/index.php?page=' . $page;
    if (!empty($params)) {
        $url .= '&' . http_build_query($params);
    }
    header('Location: ' . $url);
    exit;
}

function url(string $page, array $params = []): string {
    $url = APP_URL . '/index.php?page=' . $page;
    if (!empty($params)) {
        $url .= '&' . http_build_query($params);
    }
    return $url;
}

/** Lien « Vos données » des pages ouvertes par les clients (questionnaire, visio, programme, règlement). */
function lienDonneesClient(string $style = ''): string {
    return '<a href="' . SITE_PUBLIC_URL . '/confidentialite#clients" target="_blank" rel="noopener"' . ($style ? ' style="' . $style . '"' : '') . '>Vos données</a>';
}

/** Textes légaux du site public : adresse => libellé. */
function textesLegaux(): array {
    require_once __DIR__ . '/../data/abonnements.php';
    return [
        SITE_PUBLIC_URL . '/mentions-legales' => 'Mentions légales',
        SITE_PUBLIC_URL . '/confidentialite#praticiens' => 'Confidentialité (RGPD)',
        aboConfig()['url_conditions'] ?: SITE_PUBLIC_URL . '/conditions' => 'Conditions d\'utilisation et de vente',
        SITE_PUBLIC_URL . '/contrat-donnees' => 'Contrat sur les données clients',
    ];
}

/** Ligne de liens légaux, en bas des pages de l'appli et des écrans de connexion. */
function liensLegaux(): string {
    $l = [];
    foreach (textesLegaux() as $adresse => $nom) {
        $l[] = '<a href="' . e($adresse) . '" target="_blank" rel="noopener">' . e($nom) . '</a>';
    }
    return '<nav class="liens-legaux" aria-label="Informations légales">' . implode('', $l) . '</nav>';
}

function flashSet(string $type, string $message): void {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function flashGet(): ?array {
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

function formatDate(?string $date): string {
    if (!$date) return '-';
    return date('d/m/Y', strtotime($date));
}

function timeAgo(string $datetime): string {
    $diff = time() - strtotime($datetime);
    if ($diff < 60) return "à l'instant";
    if ($diff < 3600) return floor($diff / 60) . ' min';
    if ($diff < 86400) return floor($diff / 3600) . 'h';
    if ($diff < 604800) return floor($diff / 86400) . 'j';
    return formatDate($datetime);
}

function getPost(string $key, $default = ''): string {
    $v = $_POST[$key] ?? $default;
    return is_scalar($v) ? trim((string)$v) : (string)$default;
}

function getGet(string $key, $default = ''): string {
    $v = $_GET[$key] ?? $default;
    return is_scalar($v) ? trim((string)$v) : (string)$default;
}

// Sauvegarder les réponses d'une section du questionnaire
function saveReponses(int $consultationId, string $section, array $questions): void {
    $db = getDB();

    // Supprimer les anciennes réponses de cette section
    $stmt = $db->prepare('DELETE FROM consultation_reponses WHERE consultation_id = ? AND section = ?');
    $stmt->execute([$consultationId, $section]);

    // Insérer les nouvelles
    $stmt = $db->prepare('INSERT INTO consultation_reponses (consultation_id, section, sous_section, question_key, question_label, reponse, score) VALUES (?, ?, ?, ?, ?, ?, ?)');

    foreach ($questions as $q) {
        $value = getPost($q['key'], '');
        if ($value !== '') {
            $stmt->execute([
                $consultationId,
                $section,
                $q['sous_section'] ?? null,
                $q['key'],
                $q['label'],
                $value,
                $q['score'] ?? null,
            ]);
        }
    }
}

// Récupérer les réponses d'une consultation
function getReponses(int $consultationId, ?string $section = null): array {
    $db = getDB();
    if ($section) {
        $stmt = $db->prepare('SELECT * FROM consultation_reponses WHERE consultation_id = ? AND section = ? ORDER BY id');
        $stmt->execute([$consultationId, $section]);
    } else {
        $stmt = $db->prepare('SELECT * FROM consultation_reponses WHERE consultation_id = ? ORDER BY id');
        $stmt->execute([$consultationId]);
    }
    $rows = $stmt->fetchAll();

    // Indexer par question_key
    $indexed = [];
    foreach ($rows as $row) {
        $indexed[$row['question_key']] = $row;
    }
    return $indexed;
}

// Récupérer la valeur d'une réponse
function getReponseValue(array $reponses, string $key, string $default = ''): string {
    return $reponses[$key]['reponse'] ?? $default;
}

/**
 * Message d'une erreur, sans danger pour l'écran : une erreur de base de
 * données (PDOException est aussi une RuntimeException) part dans le journal
 * et laisse place à une phrase claire.
 */
function messageErreur(Throwable $e): string {
    if ($e instanceof PDOException) {
        error_log('Base de données : ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
        return 'Un problème technique est survenu : réessayez dans un instant. S\'il persiste, écrivez-nous.';
    }
    return $e->getMessage();
}

// Tronquer un texte à une longueur maximale
function truncateText(?string $text, int $maxLength = 100): string {
    if ($text === null || $text === '') return '';
    $text = trim($text);
    if (mb_strlen($text) <= $maxLength) return $text;
    return mb_substr($text, 0, $maxLength) . '...';
}

/**
 * Petit encadré « À quoi sert cette page ? », refermable (le choix est
 * retenu sur l'appareil). $cle identifie la page, $html est du HTML écrit
 * dans le code (jamais de saisie utilisateur).
 */
function aidePage(string $cle, string $titre, string $html): string
{
    $id = 'aide-' . preg_replace('/[^a-z0-9-]/', '', strtolower($cle));
    return '<details class="aide-page" id="' . $id . '" open>'
        . '<summary><span class="aide-page-i" aria-hidden="true">?</span>' . e($titre) . '</summary>'
        . '<div class="aide-page-corps">' . $html . '</div></details>'
        . '<script>(function(){var d=document.getElementById(' . json_encode($id) . ');if(!d)return;'
        . 'try{if(localStorage.getItem(d.id)==="0")d.open=false}catch(e){}'
        . 'd.addEventListener("toggle",function(){try{localStorage.setItem(d.id,d.open?"1":"0")}catch(e){}})})();</script>';
}

/** Nombre saisi (« 70,5 ») : null si vide, false s'il est hors limites ou illisible. */
function nombreSaisi(string $v, float $min, float $max): float|false|null
{
    $v = str_replace([',', ' ', "\u{a0}"], ['.', '', ''], trim($v));
    if ($v === '') {
        return null;
    }
    return is_numeric($v) && (float)$v >= $min && (float)$v <= $max ? (float)$v : false;
}

/** Vraie date AAAA-MM-JJ. */
function dateSaisie(string $v): bool
{
    $d = DateTime::createFromFormat('!Y-m-d', $v);
    return $d !== false && $d->format('Y-m-d') === $v && $v >= '1900-01-01' && $v <= '2100-12-31';
}

/** Garde ce qui vient d'être tapé pour le remettre dans le formulaire après un refus. */
function saisieGarder(string $formulaire): void
{
    $_SESSION['saisie'] = [$formulaire, array_diff_key($_POST, ['action' => 1, 'mdp_actuel' => 1, 'password' => 1])];
}

/**
 * Enregistre une image envoyée sans rien de caché dedans (position GPS, appareil, date),
 * redressée et réduite à $max pixels. Faux si elle est illisible ou démesurée.
 */
function imageEnregistrer(string $source, string $mime, string $cible, int $max = 1600): bool
{
    $dim = @getimagesize($source);
    if (!$dim || $dim[0] * $dim[1] > 40000000 || !function_exists('imagecreatefromstring') || !($src = @imagecreatefromstring((string)file_get_contents($source)))) {
        return false;
    }
    if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
        $angle = [3 => 180, 6 => -90, 8 => 90][(int)(@exif_read_data($source)['Orientation'] ?? 1)] ?? 0;
        $src = $angle ? imagerotate($src, $angle, 0) : $src;
    }
    [$l, $h] = [imagesx($src), imagesy($src)];
    $r = min(1, $max / max($l, $h));
    [$nl, $nh] = [max(1, (int)round($l * $r)), max(1, (int)round($h * $r))];
    $dst = imagecreatetruecolor($nl, $nh);
    if ($mime !== 'image/jpeg') { // fond transparent gardé
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
    }
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nl, $nh, $l, $h);
    return match ($mime) {
        'image/png' => imagepng($dst, $cible, 6),
        'image/webp' => function_exists('imagewebp') && imagewebp($dst, $cible, 86),
        default => imagejpeg($dst, $cible, 86),
    };
}

/** Rend (une seule fois) la saisie gardée pour ce formulaire. */
function saisieReprise(string $formulaire): ?array
{
    $s = $_SESSION['saisie'] ?? null;
    if (!$s || $s[0] !== $formulaire) {
        return null;
    }
    unset($_SESSION['saisie']);
    return $s[1];
}

/**
 * Recherche mot par mot : chaque mot doit se trouver dans une des colonnes, quel
 * que soit l'ordre (« Prénom Nom » ou « Nom Prénom »). % et _ sont pris tels quels.
 * @param list<string> $colonnes
 * @param string|null $telephone colonne de téléphone, comparée sans espaces ni points
 * @return array{0:string,1:list<string>} condition SQL et paramètres
 */
function rechercheMots(string $texte, array $colonnes, ?string $telephone = null): array
{
    $conds = [];
    $params = [];
    $chiffres = preg_replace('/[\s.\-()]+/', '', $texte);
    if ($telephone !== null && preg_match('/^\+?\d{4,}$/', $chiffres)) {
        $chiffres = preg_replace('/^(\+33|0033)0?/', '0', $chiffres);
        $nu = "REPLACE(REPLACE(REPLACE(REPLACE($telephone, ' ', ''), '.', ''), '-', ''), '+33', '0')";
        return ["$nu LIKE ?", ['%' . $chiffres . '%']];
    }
    foreach (array_slice(preg_split('/\s+/u', trim($texte), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 8) as $mot) {
        $ou = [];
        foreach ($colonnes as $c) {
            $ou[] = "$c LIKE ?";
            $params[] = '%' . addcslashes($mot, '%_\\') . '%';
        }
        $conds[] = '(' . implode(' OR ', $ou) . ')';
    }
    return [$conds ? implode(' AND ', $conds) : '1=1', $params];
}
