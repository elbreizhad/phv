<?php
/**
 * Programme d'hygiène vitale partagé avec la cliente (lien à jeton, sans
 * compte). Même mise en page que l'aperçu imprimable du PHV bêta ; la cliente
 * voit toujours la dernière version relue par sa naturopathe (jamais un brouillon de l'IA).
 */
require_once __DIR__ . '/../data/phv-beta.php';

header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');

$token = (string)getGet('t', '');
$programmePartage = null;
if (preg_match('/^[a-f0-9]{32}$/', $token)) {
    try {
        $st = getDB()->prepare("SELECT p.consultation_id, p.user_id FROM phv_beta p JOIN users u ON u.id = p.user_id AND u.actif = 1 WHERE p.partage_token = ?");
        $st->execute([$token]);
        $programmePartage = $st->fetch() ?: null;
    } catch (PDOException $e) {
    }
}
if (!$programmePartage) {
    http_response_code(404);
    echo '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>Programme</title></head>'
        . '<body style="font:17px/1.5 system-ui,sans-serif;max-width:560px;margin:40px auto;padding:0 16px"><h1>Lien expiré ou inconnu</h1><p>Demandez un nouveau lien à votre naturopathe.</p></body></html>';
    return;
}
if (phvBetaContenuClient(getDB(), (int)$programmePartage['consultation_id']) === null) {
    echo '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>Programme</title></head>'
        . '<body style="font:17px/1.5 system-ui,sans-serif;max-width:560px;margin:40px auto;padding:0 16px"><h1>Programme en cours de mise à jour</h1><p>Votre naturopathe le relit. Revenez un peu plus tard avec ce même lien.</p></body></html>';
    return;
}
require __DIR__ . '/phv-beta-print.php';
