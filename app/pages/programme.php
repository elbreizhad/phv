<?php
/**
 * Programme d'hygiène de vie partagé avec la cliente (lien à jeton, sans
 * compte). Même mise en page que l'aperçu imprimable du PHV bêta ; la cliente
 * voit toujours la dernière version enregistrée par sa naturopathe.
 */
require_once __DIR__ . '/../data/phv-beta.php';

header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');

$token = (string)getGet('t', '');
$programmePartage = null;
if (preg_match('/^[a-f0-9]{32}$/', $token)) {
    try {
        $st = getDB()->prepare("SELECT consultation_id, user_id FROM phv_beta WHERE partage_token = ?");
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
require __DIR__ . '/phv-beta-print.php';
