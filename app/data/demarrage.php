<?php
/**
 * Parcours de configuration du praticien (page « demarrage ») : cabinet,
 * séances et tarifs, règlement, page publique. L'avancement est déduit de ce
 * qui est réellement renseigné : rien n'est enregistré à part, et un réglage
 * fait ailleurs dans l'appli compte aussi.
 */
require_once __DIR__ . '/adresses.php';
require_once __DIR__ . '/formules.php';
require_once __DIR__ . '/factures.php';
require_once __DIR__ . '/paiements.php';
require_once __DIR__ . '/site-public.php';

/**
 * Étapes du praticien : cle => [titre, fait, facultatif].
 * La page publique n'est proposée qu'aux formules qui la comprennent.
 */
function demarrageEtapes(PDO $db, int $userId): array
{
    $valeur = static function (string $sql) use ($db, $userId) {
        try {
            $st = $db->prepare($sql);
            $st->execute([$userId]);
            return $st->fetchColumn();
        } catch (PDOException $e) {
            return false; // table pas encore créée
        }
    };
    $etapes = [
        'cabinet' => ['titre' => 'Cabinet', 'fait' => factureEmetteur($db, $userId)['adresse'] !== '', 'facultatif' => false],
        'seances' => ['titre' => 'Séances et tarifs', 'fait' => (bool)$valeur('SELECT 1 FROM prestations WHERE user_id = ? AND actif = 1 LIMIT 1'), 'facultatif' => false],
        'reglement' => ['titre' => 'Règlement', 'fait' => (string)$valeur('SELECT modes FROM praticien_paiements WHERE user_id = ?') !== '', 'facultatif' => false],
    ];
    if (!payConfig()['modes_autorises']) {
        unset($etapes['reglement']);
    }
    $site = siteDossierPublic();
    if ((isAdmin() || formuleAuMoins($userId, 'pro')) && $site && is_file($site . '/includes/page-praticien.php')) {
        $etapes['page'] = ['titre' => 'Page publique', 'facultatif' => true,
            'fait' => (bool)$valeur("SELECT 1 FROM praticien_pages WHERE user_id = ? AND (publie = 1 OR COALESCE(accroche, '') <> '' OR COALESCE(themes, '') <> '')")];
    }
    return $etapes;
}

/** Première étape indispensable restant à faire (null : configuration terminée). */
function demarrageReste(array $etapes): ?string
{
    foreach ($etapes as $cle => $e) {
        if (!$e['fait'] && !$e['facultatif']) {
            return $cle;
        }
    }
    return null;
}

/** À appeler quand l'accès vient de s'ouvrir : vers le parcours s'il reste à faire. */
function demarrageOuRien(PDO $db, int $userId): void
{
    if (!isAdmin() && hasActiveSubscription($userId) && demarrageReste(demarrageEtapes($db, $userId)) !== null) {
        redirect('demarrage');
    }
}

/** Enregistre seulement ces réglages du cabinet, sans toucher aux autres. */
function demarrageReglages(PDO $db, int $userId, array $champs): void
{
    $cols = array_keys($champs); // noms fixes, jamais saisis
    $db->prepare('INSERT INTO user_settings (user_id, ' . implode(', ', $cols) . ') VALUES (?' . str_repeat(', ?', count($cols)) . ')
        ON DUPLICATE KEY UPDATE ' . implode(', ', array_map(fn($c) => "$c = VALUES($c)", $cols)))
        ->execute([$userId, ...array_values($champs)]);
}

/**
 * Coordonnées du cabinet : une seule saisie, reprise sur les factures, les PHV
 * et la page publique. @throws RuntimeException message lisible
 */
function demarrageCabinet(PDO $db, int $userId, array $in, bool $adresseObligatoire = true): void
{
    $t = static fn(string $k, int $max) => mb_substr(trim((string)($in[$k] ?? '')), 0, $max);
    $siret = preg_replace('/\D+/', '', $t('siret', 40));
    $email = mb_strtolower($t('email_cabinet', 255));
    [$rue, $cp, $ville] = [$t('rue_cabinet', 255), preg_replace('/\s+/', '', $t('code_postal_cabinet', 10)), $t('ville_cabinet', 100)];
    if (($adresseObligatoire || $rue . $cp . $ville !== '') && ($rue === '' || $cp === '' || $ville === '')) {
        throw new RuntimeException('Indiquez l\'adresse complète : rue, code postal et ville. Elle est obligatoire sur vos factures.');
    }
    if ($cp !== '' && !preg_match('/^\d{5}$/', $cp)) {
        throw new RuntimeException('Un code postal compte 5 chiffres.');
    }
    if ($siret !== '' && strlen($siret) !== 14) {
        throw new RuntimeException('Un SIRET compte 14 chiffres. Laissez le champ vide si vous ne l\'avez pas encore.');
    }
    if (($tel = $t('telephone_cabinet', 40)) !== '' && !preg_match('/^\+?[\d\s.()\-]{8,20}$/', $tel)) {
        throw new RuntimeException('Le téléphone ne doit contenir que des chiffres (ex. : 06 12 34 56 78).');
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('L\'adresse e-mail du cabinet n\'est pas valide.');
    }
    $champs = [
        'nom_cabinet' => $t('nom_cabinet', 255),
        'adresse_cabinet' => adresseComposer($rue, $cp, $ville),
        'rue_cabinet' => $rue,
        'code_postal_cabinet' => $cp,
        'ville_cabinet' => $ville,
        'telephone_cabinet' => $t('telephone_cabinet', 20),
        'email_cabinet' => $email,
        'siret' => $siret,
    ];
    if (isset($in['site_web'])) {
        $site = $t('site_web', 255);
        $site = $site !== '' && !preg_match('#^https?://#i', $site) ? 'https://' . $site : $site;
        if ($site !== '' && !filter_var($site, FILTER_VALIDATE_URL)) {
            throw new RuntimeException('L\'adresse du site web n\'est pas valide.');
        }
        $champs['site_web'] = $site;
    }
    if (isset($in['mentions_facture'])) {
        $champs['mentions_facture'] = $t('mentions_facture', 2000);
    }
    demarrageReglages($db, $userId, $champs);
    // Repris par le profil et la page publique : une seule valeur partout
    $db->prepare('UPDATE users SET siret = ?, adresse = ?, telephone = ? WHERE id = ?')
        ->execute([$siret, $champs['adresse_cabinet'], $champs['telephone_cabinet'], $userId]);
    try {
        $db->prepare('UPDATE praticien_pages SET siret = ? WHERE user_id = ?')->execute([$siret ?: null, $userId]);
    } catch (PDOException $e) {
        // table créée au prochain déploiement
    }
}

/**
 * Prestations (lignes sans tarif ignorées) et horaires de l'agenda.
 * @throws RuntimeException message lisible
 */
function demarrageSeances(PDO $db, int $userId, array $in): void
{
    $lignes = [];
    foreach (array_slice((array)($in['prestations'] ?? []), 0, 30) as $p) {
        $p = (array)$p;
        $nom = mb_substr(trim((string)($p['nom'] ?? '')), 0, 255);
        $tarif = trim((string)($p['tarif'] ?? ''));
        $duree = (int)($p['duree'] ?? 0);
        if ($tarif === '') {
            if ((int)($p['id'] ?? 0)) {
                throw new RuntimeException('Indiquez le tarif de « ' . $nom . ' » (0 si elle est offerte).');
            }
            continue;
        }
        if ($nom === '') {
            throw new RuntimeException('Donnez un nom à chaque séance qui a un tarif.');
        }
        $tarif = reglagesTarif($tarif);
        if ($tarif === null) {
            throw new RuntimeException('Tarif de « ' . $nom . ' » : écrivez un montant, par exemple 70 ou 62,50.');
        }
        if ($duree < 5 || $duree > 480) {
            throw new RuntimeException('Durée de « ' . $nom . ' » : entre 5 et 480 minutes.');
        }
        $lignes[] = [(int)($p['id'] ?? 0), $nom, $duree, $tarif];
    }
    if (!$lignes) {
        throw new RuntimeException('Indiquez le tarif d\'au moins une séance.');
    }
    [$debut, $fin] = [(string)($in['heure_debut'] ?? ''), (string)($in['heure_fin'] ?? '')];
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $debut) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $fin) || $debut >= $fin) {
        throw new RuntimeException('Vérifiez vos horaires : la fin de journée doit être après le début.');
    }
    $db->beginTransaction();
    try {
        // Page renvoyée deux fois (retour du navigateur) : pas de séance en double
        $existe = $db->prepare('SELECT id FROM prestations WHERE user_id = ? AND actif = 1 AND nom = ? LIMIT 1');
        $maj = $db->prepare('UPDATE prestations SET nom = ?, duree_minutes = ?, tarif = ? WHERE id = ? AND user_id = ?');
        $ajout = $db->prepare('INSERT INTO prestations (user_id, nom, duree_minutes, tarif) VALUES (?, ?, ?, ?)');
        foreach ($lignes as [$id, $nom, $duree, $tarif]) {
            if (!$id) {
                $existe->execute([$userId, $nom]);
                $id = (int)$existe->fetchColumn();
            }
            $id ? $maj->execute([$nom, $duree, $tarif, $id, $userId]) : $ajout->execute([$userId, $nom, $duree, $tarif]);
        }
        demarrageReglages($db, $userId, ['premiere_heure_agenda' => $debut, 'derniere_heure_agenda' => $fin]);
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}

/** @throws RuntimeException message lisible (ce qui est valable est déjà enregistré) */
function demarrageReglement(PDO $db, int $userId, array $in): void
{
    $p = payPraticien($db, $userId);
    $modes = array_intersect((array)($in['modes'] ?? []), ['virement', 'lien']);
    if (!empty($in['cabinet'])) {
        $modes[] = 'sur_place';
    }
    if (in_array('stripe', $p['modes'], true)) {
        $modes[] = 'stripe'; // réglé dans « Paiements » : on n'y touche pas
    }
    $r = payChoixEnregistrer($db, $userId, ['modes' => $modes, 'moments' => $p['moments'], 'instructions' => $p['instructions'], 'virement_bic' => $p['bic']] + $in);
    if ($r['avertir']) {
        throw new RuntimeException(implode(' ', $r['avertir']));
    }
    if (!$r['modes']) {
        throw new RuntimeException('Cochez au moins un moyen de paiement, ou passez cette étape.');
    }
}

/** Durée lisible : 75 -> « 1 h 15 ». */
function demarrageDuree(int $min): string
{
    return $min < 60 ? $min . ' min' : intdiv($min, 60) . ' h' . ($min % 60 ? ' ' . str_pad((string)($min % 60), 2, '0', STR_PAD_LEFT) : '');
}

/** Texte de présentation déjà écrit dans les modules de la page. */
function demarragePresentation(array $pp): string
{
    foreach (ppBlocs($pp) as $b) {
        if ($b['type'] === 'presentation') {
            return (string)$b['texte'];
        }
    }
    return '';
}

/** Page publique : en-tête, thèmes, présentation et tarifs repris des prestations. @throws RuntimeException */
function demarragePage(PDO $db, int $userId, array $in): void
{
    $email = trim((string)($in['email_public'] ?? ''));
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('L\'adresse e-mail affichée n\'est pas valide.');
    }
    $pp = pagePubliqueObtenir($db, $userId);
    $premiere = trim((string)($pp['blocs'] ?? '')) === '';
    $champs = array_intersect_key($in, array_flip(['titre', 'accroche', 'ville', 'modalites', 'email_public', 'certification', 'photo'])) + ['themes' => (array)($in['themes'] ?? [])];
    $identite = ppIdentiteNettoyer($champs + $pp, array_keys(siteThemes()), $userId);
    $publie = !empty($in['publie']);
    if ($publie && $identite['accroche'] === null) {
        throw new RuntimeException('Pour publier votre page, écrivez votre phrase d\'accroche.');
    }

    $blocs = ppBlocs($identite + $pp);
    $texte = ppTexte($in['presentation'] ?? '', 5000, true);
    $vu = false;
    foreach ($blocs as &$b) {
        if ($b['type'] === 'presentation' && !$vu) {
            $vu = true;
            if ($texte !== $b['texte']) {
                $b['texte'] = $texte;
                $b['visible'] = $texte !== '' || !empty($b['photo']);
            }
        } elseif ($b['type'] === 'themes' && !array_filter(array_column($b['cartes'], 'texte')) && !array_diff(array_column($b['cartes'], 'titre'), siteThemes())) {
            $b['cartes'] = ppBlocNouveau('themes', $identite)['cartes']; // pas encore personnalisé
        } elseif ($b['type'] === 'seances' && $premiere) {
            $b['source'] = 'prestations'; // la page suit les tarifs des Réglages ; la copie ci-dessous sert si on revient à « Écrit ici »
            $st = $db->prepare('SELECT nom, duree_minutes, tarif FROM prestations WHERE user_id = ? AND actif = 1 ORDER BY id LIMIT 6');
            $st->execute([$userId]);
            $prestations = $st->fetchAll();
            foreach ($prestations as $i => $p) {
                $b['offres'][$i] = [
                    'nom' => $p['nom'],
                    'duree' => 'Environ ' . demarrageDuree((int)$p['duree_minutes']),
                    'prix' => (float)$p['tarif'] > 0 ? rtrim(rtrim(number_format((float)$p['tarif'], 2, ',', ' '), '0'), ',') . ' €' : 'Offert',
                    'lieu' => $b['offres'][0]['lieu'],
                    'points' => $b['offres'][$i]['points'] ?? '',
                    'avant' => $i === 0,
                ];
            }
            if (count($prestations) === 1) {
                $b['offres'] = [$b['offres'][0]];
            }
        }
    }
    unset($b);
    if (!$vu && $texte !== '') {
        array_unshift($blocs, ppBlocNouveau('presentation', ['presentation' => $texte]));
    }
    $blocs = ppBlocsNettoyer($blocs, $userId);
    $data = $identite + ['publie' => $publie ? 1 : 0, 'blocs' => json_encode($blocs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)] + ppColonnesHeritees($blocs);
    $siret = factureEmetteur($db, $userId)['siret'];
    if (trim((string)$pp['siret']) === '' && $siret !== '') {
        $data['siret'] = $siret;
    }
    $db->prepare('UPDATE praticien_pages SET ' . implode(', ', array_map(fn($c) => "$c = ?", array_keys($data))) . ' WHERE user_id = ?')
        ->execute([...array_values($data), $userId]);
}
