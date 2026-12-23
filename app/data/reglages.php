<?php
/** Réglages du praticien : lien de retour et petits calculs partagés. */

/** Lien « ‹ Réglages » en tête d'une rubrique. */
function reglagesRetour(string $rub = ''): string
{
    return '<a class="ios-retour" href="' . e(url('parametres', $rub !== '' ? ['rub' => $rub] : [])) . '"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg>' . ($rub === 'seances' ? 'Séances et tarifs' : 'Réglages') . '</a>';
}

/** Montant saisi (« 62,50 € ») en « 62.50 » ; null s'il n'est pas valable. */
function reglagesTarif(string $saisie): ?string
{
    $t = str_replace([' ', "\u{00A0}", "\u{202F}", '€', ','], ['', '', '', '', '.'], $saisie);
    return preg_match('/^\d{1,5}(\.\d{1,2})?$/', $t) ? $t : null;
}

/** Durée par défaut des rendez-vous (suivi, téléconsultation, autre). */
function reglagesDureeRdv(PDO $db, int $userId): int
{
    $st = $db->prepare('SELECT duree_rdv_defaut FROM user_settings WHERE user_id = ?');
    $st->execute([$userId]);
    $d = (int)$st->fetchColumn();
    return $d >= 5 && $d <= 480 ? $d : 60;
}

/** Onglets Factures / Règlements. */
function facturationOnglets(string $actif): string
{
    $h = '<nav class="ios-segment" aria-label="Facturation">';
    foreach (['factures' => 'Factures', 'reglements' => 'Règlements'] as $p => $l) {
        $h .= '<a href="' . e(url($p)) . '"' . ($p === $actif ? ' aria-current="page"' : '') . '>' . $l . '</a>';
    }
    return $h . '</nav>';
}
