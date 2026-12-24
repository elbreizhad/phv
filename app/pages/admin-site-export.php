<?php
/** Export CSV de la liste d'attente (admin). */
requireAdmin();
require_once __DIR__ . '/../data/site-public.php';
$rows = getDB()->query("SELECT email, theme, created_at FROM liste_attente ORDER BY created_at")->fetchAll();
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="liste-attente-' . date('Y-m-d') . '.csv"');
header('Cache-Control: no-store');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // pour Excel
fputcsv($out, ['email', 'theme', 'inscription'], ';');
foreach ($rows as $r) {
    fputcsv($out, [(strpbrk((string)$r['email'][0], '=+-@') !== false ? "'" : '') . $r['email'], siteThemeLibelle($r['theme']), $r['created_at']], ';');
}
fclose($out);
exit;
