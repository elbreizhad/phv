<?php
/**
 * Ce que l'on sait déjà de la santé d'un client, quelle que soit la séance :
 * sa fiche, plus ce qui a été noté ou répondu (séances précédentes,
 * questionnaires) sans avoir été recopié dans la fiche. Sert aux alertes, aux
 * repères de séance et au contexte de l'IA : un traitement cité une fois ne
 * doit plus être oublié.
 */
require_once __DIR__ . '/consultation-beta.php';

/**
 * Lignes de santé absentes de la fiche, les plus récentes d'abord :
 * [['champ' => 'traitements'|'antecedents', 'texte', 'date' => 'AAAA-MM-JJ', 'ia' => bool], …]
 * « ia » : le client avait accepté l'IA ce jour-là (sinon la ligne ne lui est jamais envoyée).
 */
function santeReprise(PDO $db, int $userId, int $clientId, int $saufConsult = 0): array
{
    $st = $db->prepare('SELECT traitements_en_cours, antecedents_medicaux, allergies FROM clients WHERE id = ? AND user_id = ?');
    $st->execute([$clientId, $userId]);
    $fiche = $st->fetch(PDO::FETCH_ASSOC);
    if (!$fiche) {
        return [];
    }
    $connu = consultBetaNormaliser(implode("\n", array_map('strval', $fiche)));
    $brutes = [];
    try {
        $st = $db->prepare('SELECT c.date_consultation, b.notes, b.consentement_at FROM consultation_beta b JOIN consultations c ON c.id = b.consultation_id
            WHERE b.user_id = ? AND c.client_id = ? AND c.id <> ? ORDER BY c.date_consultation DESC, c.id DESC LIMIT 12');
        $st->execute([$userId, $clientId, $saufConsult]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $s) {
            foreach (json_decode((string)$s['notes'], true) ?: [] as $n) {
                $champ = ($n['qui'] ?? '') === 'naturo' ? '' : santeChamp((string)($n['texte'] ?? ''), (string)($n['theme'] ?? ''));
                if ($champ !== '') {
                    $brutes[] = [$champ, (string)$n['texte'], substr((string)$s['date_consultation'], 0, 10), $s['consentement_at'] !== null];
                }
            }
        }
        $st = $db->prepare("SELECT reponses, rempli_at FROM questionnaires_cliente WHERE user_id = ? AND client_id = ? AND type = 'avant' AND reponses IS NOT NULL ORDER BY rempli_at DESC LIMIT 6");
        $st->execute([$userId, $clientId]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $q) {
            $t = trim((string)((json_decode((string)$q['reponses'], true) ?: [])['traitements'] ?? ''));
            // « aucun », « non » : rien à surveiller
            if ($t !== '' && !preg_match('/^(aucun[es]*|non|rien|ras|neant|pas de traitement)\W*$/', consultBetaNormaliser($t))) {
                $brutes[] = ['traitements', $t, substr((string)$q['rempli_at'], 0, 10), true];
            }
        }
    } catch (PDOException $e) {
        // tables créées à la prochaine mise à niveau
    }
    usort($brutes, static fn($a, $b) => $b[2] <=> $a[2]);
    $vues = [];
    $out = [];
    foreach ($brutes as [$champ, $texte, $date, $ia]) {
        $texte = mb_strimwidth(trim(preg_replace('/\s+/u', ' ', $texte)), 0, 240, '…');
        $cle = consultBetaNormaliser($texte);
        if (isset($vues[$cle]) || str_contains($connu, $cle)) {
            continue;
        }
        $vues[$cle] = true;
        $out[] = ['champ' => $champ, 'texte' => $texte, 'date' => $date, 'ia' => $ia];
        if (count($out) >= 20) {
            break;
        }
    }
    return $out;
}

/** Champ de la fiche concerné par une note de séance ('' : la note n'a pas à être reprise). */
function santeChamp(string $texte, string $theme): string
{
    if (in_array($theme, ['traitements', 'antecedents'], true)) {
        return $theme;
    }
    $t = consultBetaNormaliser($texte);
    foreach (interactionsBase() as $i) {
        if (preg_match('/' . str_replace('/', '\/', $i[4]) . '/u', $t)) {
            return 'traitements';
        }
    }
    foreach (consultBetaAlertes() as [$niveau, , , $motif]) {
        if ($niveau === 'vigilance' && preg_match('/' . str_replace('/', '\/', $motif) . '/u', $t)) {
            return 'antecedents';
        }
    }
    return preg_match('/\b(traitement|medicament|ordonnance)/u', $t) ? 'traitements' : '';
}

/** Textes repris pour un champ de la fiche, un par ligne ('' : aucun). */
function santeTexte(array $reprise, ?string $champ = null, bool $pourIa = false): string
{
    $lignes = [];
    foreach ($reprise as $r) {
        if (($champ === null || $r['champ'] === $champ) && (!$pourIa || $r['ia'])) {
            $lignes[] = $r['texte'];
        }
    }
    return implode("\n", $lignes);
}

/** Recopie dans la fiche du client les lignes reprises. Renvoie leur nombre. */
function santeAjouterFiche(PDO $db, int $userId, int $clientId, int $saufConsult = 0): int
{
    $reprise = santeReprise($db, $userId, $clientId, $saufConsult);
    foreach (['traitements' => 'traitements_en_cours', 'antecedents' => 'antecedents_medicaux'] as $champ => $col) {
        $texte = santeTexte($reprise, $champ);
        if ($texte !== '') {
            $db->prepare("UPDATE clients SET $col = TRIM(LEADING '\n' FROM CONCAT(COALESCE($col, ''), '\n', ?)) WHERE id = ? AND user_id = ?")->execute([$texte, $clientId, $userId]);
        }
    }
    return count($reprise);
}
