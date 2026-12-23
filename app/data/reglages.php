<?php
/** Réglages du praticien et Administration : listes, retours et petits calculs partagés. */

/** Lien de retour « ‹ … » en tête d'une rubrique. */
function reglagesLienRetour(string $lien, string $texte): string
{
    return '<a class="ios-retour" href="' . e($lien) . '"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg>' . e($texte) . '</a>';
}

function reglagesRetour(string $rub = ''): string
{
    return reglagesLienRetour(url('parametres', $rub !== '' ? ['rub' => $rub] : []), $rub === 'seances' ? 'Séances et tarifs' : 'Réglages');
}

function adminRetour(): string
{
    return reglagesLienRetour(url('admin'), 'Administration');
}

/** Dessin d'un pictogramme (Réglages, Administration, menu). */
function reglagesSvg(string $cle): string
{
    static $svg = [
        'cabinet' => '<path d="M3 21h18M5 21V8l7-5 7 5v13M9 21v-6h6v6"/>',
        'seances' => '<path d="M20.6 13.4l-7.2 7.2a2 2 0 0 1-2.8 0L2 12V2h10l8.6 8.6a2 2 0 0 1 0 2.8z"/><path d="M7 7h.01"/>',
        'agenda' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        'paiements' => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/>',
        'rappel' => '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9M13.7 21a2 2 0 0 1-3.4 0"/>',
        'suivi' => '<path d="M4 4h16v16H4zM8 9h8M8 13h8M8 17h4"/>',
        'page' => '<circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15 15 0 0 1 0 20 15 15 0 0 1 0-20z"/>',
        'phv' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8M8 17h5"/>',
        'abo' => '<path d="M12 2l3 7 7 .6-5.3 4.7 1.6 7.2L12 17.8 5.7 21.5l1.6-7.2L2 9.6 9 9z"/>',
        'ia' => '<path d="M13 2L4 14h7l-1 8 9-12h-7z"/>',
        'securite' => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'export' => '<path d="M12 3v12M7 10l5 5 5-5M4 21h16"/>',
        'aide' => '<circle cx="12" cy="12" r="10"/><path d="M9.1 9a3 3 0 0 1 5.8 1c0 2-3 3-3 3M12 17h.01"/>',
        'guide' => '<path d="M9 11l3 3 8-8M20 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h9"/>',
        'compte' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'services' => '<rect x="3" y="3" width="18" height="7" rx="2"/><rect x="3" y="14" width="18" height="7" rx="2"/><path d="M7 6.5h.01M7 17.5h.01"/>',
        'praticiens' => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2M23 21v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8"/><circle cx="9" cy="7" r="4"/>',
        'attente' => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
        'tchat' => '<path d="M21 12a8 8 0 0 1-8 8H4l2-3a8 8 0 1 1 15-5z"/>',
        'relire' => '<path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
        'voir' => '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8S1 12 1 12z"/><circle cx="12" cy="12" r="3"/>',
        'catalogue' => '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>',
        'maj' => '<path d="M23 4v6h-6M20.5 15a9 9 0 1 1-2.1-9.4L23 10"/>',
        'email' => '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="M22 6l-10 7L2 6"/>',
    ];
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $svg[$cle] . '</svg>';
}

/** Pictogramme coloré en tête d'une ligne. */
function reglagesIcone(string $cle, string $couleur): string
{
    return '<span class="ios-ic" style="background:' . $couleur . '" aria-hidden="true">' . reglagesSvg($cle) . '</span>';
}

/**
 * Menu de gauche : thèmes de Réglages (parametres) ou d'Administration (admin).
 * Thème => [titre, icône, [[rubrique, page, paramètres, à traiter, ancre], …]].
 */
function menuRubriques(string $cle, bool $pro, array $faire = []): array
{
    if ($cle === 'admin') {
        return [
            'praticiens' => ['Praticiens', 'praticiens', [['Comptes', 'admin-users'], ['Abonnements', 'admin-abonnements'], ["Codes d'essai", 'admin-codes']]],
            'site' => ['Site public', 'page', [
                ['Candidatures', 'admin-site', ['onglet' => 'candidatures'], $faire['candidatures'] ?? 0],
                ['Tchat du site', 'admin-site', ['onglet' => 'tchat'], $faire['tchat'] ?? 0],
                ["Liste d'attente", 'admin-site', ['onglet' => 'attente']],
                ['Relecteurs', 'admin-site', ['onglet' => 'relecteurs']],
            ]],
            'contenus' => ['Contenus', 'catalogue', [['Fiches proposées', 'admin-fiches', [], $faire['fiches'] ?? 0], ['Catalogue officiel', 'admin-catalogue']]],
            'services' => ['Services', 'services', [['Paiements par carte', 'admin-paiements'], ['IA', 'admin-ia'], ['E-mails', 'admin-emails']]],
            'systeme' => ['Système', 'maj', [['Mise à jour du site', 'admin-systeme'], ['Sauvegardes', 'admin-systeme', [], 0, 'sauvegardes']]],
        ];
    }
    return [
        'activite' => ['Mon activité', 'cabinet', [
            ['Cabinet et factures', 'parametres', ['rub' => 'cabinet']], ['Séances et tarifs', 'parametres', ['rub' => 'seances']],
            ['Agenda', 'parametres', ['rub' => 'agenda']], ['Moyens de paiement', 'paiements'],
        ]],
        'envois' => ['Envois automatiques', 'rappel', []],
        'image' => ['Mon image', 'phv', array_merge($pro ? [['Ma page publique', 'ma-page-publique']] : [], [['Modèles de PHV', 'phv-modeles']])],
        'compte' => ['Mon compte', 'compte', array_merge([['Profil', 'parametres', ['rub' => 'profil']], ['Abonnement', 'abonnement']],
            $pro ? [['Crédits IA', 'abonnement', [], 0, 'ia-credits']] : [], [['Sécurité', 'securite']])],
    ];
}

/** Sous-menu dépliable à deux niveaux ; la rubrique ouverte est dépliée et signalée. */
function menuSous(string $cle, bool $ouvert, string $page, bool $pro, array $faire = []): string
{
    $page = $page === 'admin-user-edit' ? 'admin-users' : $page;
    $ici = $page === 'admin-site' ? ['onglet' => (string)(getGet('onglet') ?: 'attente')]
        : ($page === 'parametres' && getGet('rub') ? ['rub' => getGet('rub') === 'seance' ? 'seances' : (string)getGet('rub')] : []);
    $plier = static fn(string $id, string $nom, bool $o): string => '<button type="button" class="nav-plier" aria-expanded="' . ($o ? 'true' : 'false') . '" aria-controls="' . $id
        . '" aria-label="Rubriques : ' . e($nom) . '"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></button>';
    $pastille = static fn(int $n): string => $n ? ' <span class="badge badge-warning">' . $n . '</span>' : '';
    $h = $plier("sous-$cle", $cle === 'admin' ? 'Administration' : 'Réglages', $ouvert) . '</div><div class="nav-sous" id="sous-' . $cle . '"' . ($ouvert ? '' : ' hidden') . '>';
    foreach (menuRubriques($cle, $pro, $faire) as $id => [$titre, $ic, $liens]) {
        $actif = false;
        $total = 0;
        $l = '';
        foreach ($liens as $r) {
            $ancre = $r[4] ?? '';
            // une ancre (Sauvegardes, Crédits IA) partage la page d'une autre ligne : seule celle-ci est signalée
            $courant = $r[1] === $page && ($r[2] ?? []) === $ici && $ancre === '';
            $actif = $actif || $courant;
            $total += $r[3] ?? 0;
            $l .= '<a href="' . e(url($r[1], $r[2] ?? []) . ($ancre !== '' ? '#' . $ancre : '')) . '"' . ($courant ? ' aria-current="page"' : '') . '>' . e($r[0]) . $pastille($r[3] ?? 0) . '</a>';
        }
        $h .= '<div class="nav-groupe"><a class="nav-theme" href="' . e(url($cle)) . '#' . $id . '">' . reglagesSvg($ic) . e($titre) . $pastille($total) . '</a>'
            . ($l !== '' ? $plier("sous-$cle-$id", $titre, $actif) . '</div><div class="nav-sous2" id="sous-' . $cle . '-' . $id . '"' . ($actif ? '' : ' hidden') . '>' . $l : '') . '</div>';
    }
    return $h . '</div>';
}

/** Ligne d'une liste groupée : nom à gauche, état à droite, ouvre une page. */
function reglagesLigne(string $ic, string $couleur, string $nom, string $valeur, string $lien, bool $alerte = false, bool $onglet = false): string
{
    return '<a class="ios-ligne" href="' . e($lien) . '"' . ($onglet ? ' target="_blank" rel="noopener"' : '') . '>' . reglagesIcone($ic, $couleur) . '<span class="ios-nom">' . e($nom) . '</span><span class="ios-val' . ($alerte ? ' ios-alerte' : '') . '">' . e($valeur) . '</span><i class="ios-fl"></i></a>';
}

/** Ce qui attend l'administrateur : candidatures, tchat du site, fiches des praticiens. */
function adminATraiter(PDO $db): array
{
    $n = [];
    foreach (['candidatures' => "candidatures_fondateurs WHERE statut = 'nouvelle'", 'tchat' => 'tchat_fils WHERE lu = 0',
        'fiches' => "fiches_perso WHERE admin_statut = 'nouvelle' AND masque = 0"] as $k => $q) {
        try {
            $n[$k] = (int)$db->query('SELECT COUNT(*) FROM ' . $q)->fetchColumn();
        } catch (PDOException $e) {
            $n[$k] = 0; // table créée au prochain déploiement
        }
    }
    return $n;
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
