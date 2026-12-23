<?php
/**
 * Créneaux libres d'un praticien, une semaine à la fois (JSON, lu par
 * assets/creneaux.js). L'aperçu du constructeur y accède avec le jeton de la
 * page, même si elle n'est pas publiée. Ne renvoie que des heures libres.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
$rep = function (int $code, array $d): void {
    http_response_code($code);
    echo json_encode($d, JSON_UNESCAPED_UNICODE);
    exit;
};
try {
    $uid = 0;
    if (isset($_POST['jeton'])) {
        $st = db()->prepare('SELECT user_id, apercu_jeton FROM praticien_pages WHERE id = ?');
        $st->execute([(int) ($_POST['id'] ?? 0)]);
        $row = $st->fetch();
        if ($row && strlen((string) $row['apercu_jeton']) === 32 && hash_equals($row['apercu_jeton'], (string) $_POST['jeton'])) {
            $uid = (int) $row['user_id'];
        }
    } elseif (rdvOuvert()) {
        $slug = (string) ($_POST['slug'] ?? '');
        $p = preg_match('/^[a-z0-9-]{1,80}$/', $slug) ? getPraticien($slug) : null;
        $uid = $p ? (int) $p['user_id'] : 0;
    }
    if (!$uid || !siteReservation() || !resaOuverte(db(), $uid)) {
        $rep(404, ['erreur' => 'La réservation en ligne est fermée pour le moment.']);
    }
    foreach (resaPrestations(db(), $uid) as $s) {
        if ((int) $s['id'] === (int) ($_POST['prestation'] ?? 0) && in_array($_POST['lieu'] ?? '', $s['lieux'], true)) {
            $rep(200, resaSemaine(db(), $uid, $s, $_POST['lieu'], (string) ($_POST['du'] ?? '')));
        }
    }
    $rep(404, ['erreur' => 'Cette séance n\'est plus proposée. Rechargez la page.']);
} catch (Throwable $e) {
    error_log('Créneaux : ' . $e->getMessage());
    $rep(500, ['erreur' => 'Les créneaux ne s\'affichent pas pour le moment.']);
}
