<?php
/**
 * « Voir le site (aperçu) » : envoie un administrateur sur le site public avec
 * un jeton signé (5 minutes) qui lui montre la prise de rendez-vous même
 * fermée au public. Vérifié par apercuVerifier() dans includes/bootstrap.php
 * du site ; même calcul de signature des deux côtés.
 */
requireAdmin();

$id = (int) $_SESSION['user_id'];
$st = getDB()->prepare('SELECT password_hash FROM users WHERE id = ?');
$st->execute([$id]);
$expire = time() + 300;
$signature = hash_hmac('sha256', 'apercu-site|' . $id . '|' . $expire, (string) $st->fetchColumn());

header('Cache-Control: no-store');
header('Location: ' . rtrim(SITE_PUBLIC_URL, '/') . '/apercu?t=' . $id . '.' . $expire . '.' . $signature, true, 303);
exit;
