<?php
/**
 * Action : enregistrer ou supprimer une mesure du client.
 */
$db = getDB();
$userId = currentUserId();
$clientId = (int)getPost('client_id');

// Le client doit appartenir au praticien
$st = $db->prepare("SELECT taille_cm FROM clients WHERE id = ? AND user_id = ?");
$st->execute([$clientId, $userId]);
$client = $st->fetch();
if (!$client) {
    flashSet('error', 'Client invalide.');
    redirect('clients');
}

/** Le poids de la fiche est celui de la mesure la plus récente. */
$poidsFiche = static function () use ($db, $clientId): void {
    $st = $db->prepare("SELECT poids_kg FROM client_mesures WHERE client_id = ? AND poids_kg IS NOT NULL ORDER BY date_mesure DESC, id DESC LIMIT 1");
    $st->execute([$clientId]);
    if ($poids = $st->fetchColumn()) {
        $db->prepare("UPDATE clients SET poids_kg = ? WHERE id = ?")->execute([$poids, $clientId]);
    }
};

if ((int)getPost('supprimer')) {
    $db->prepare("DELETE FROM client_mesures WHERE id = ? AND client_id = ?")->execute([(int)getPost('supprimer'), $clientId]);
    $poidsFiche();
    flashSet('success', 'Mesure supprimée.');
    redirect('client-evolution', ['id' => $clientId]);
}

$date = getPost('date_mesure');
$refus = [];
if (!dateSaisie($date) || $date > date('Y-m-d')) {
    $refus[] = "la date doit être celle d'aujourd'hui ou une date passée";
}
$v = [];
foreach (['poids_kg' => ['le poids', 1, 400], 'tour_taille_cm' => ['le tour de taille', 20, 300], 'niveau_stress' => ['le stress', 0, 10],
    'qualite_sommeil' => ['le sommeil', 0, 10], 'niveau_energie' => ["l'énergie", 0, 10]] as $k => [$quoi, $min, $max]) {
    $v[$k] = nombreSaisi(getPost($k), $min, $max);
    if ($v[$k] === false) {
        $refus[] = "$quoi doit être entre $min et $max";
    }
}
$notes = getPost('notes');
if (!$refus && $notes === '' && array_filter($v, static fn($x) => $x !== null) === []) {
    $refus[] = 'remplissez au moins une valeur';
}
if ($refus) {
    saisieGarder('mesure');
    flashSet('error', 'Mesure non enregistrée : ' . implode(' ; ', $refus) . '.');
    redirect('client-evolution', ['id' => $clientId, 'mesure' => 1]);
}
$entier = static fn($x) => $x === null ? null : (int)round($x);
$imc = $v['poids_kg'] !== null && (int)$client['taille_cm'] >= 30 ? round($v['poids_kg'] / (($client['taille_cm'] / 100) ** 2), 1) : null;
$db->prepare("INSERT INTO client_mesures (client_id, date_mesure, poids_kg, tour_taille_cm, imc, niveau_stress, qualite_sommeil, niveau_energie, notes)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)")
    ->execute([$clientId, $date, $v['poids_kg'], $entier($v['tour_taille_cm']), $imc !== null && $imc < 1000 ? $imc : null, $entier($v['niveau_stress']),
        $entier($v['qualite_sommeil']), $entier($v['niveau_energie']), $notes]);
if ($v['poids_kg'] !== null) {
    $poidsFiche();
}
flashSet('success', 'Mesure enregistrée.');
redirect('client-evolution', ['id' => $clientId]);
