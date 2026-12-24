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
