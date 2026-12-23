<?php
/**
 * Page praticien construite par modules (comme le PHV).
 *
 * Partagé entre le site (affichage, aperçu) et l'appli (constructeur,
 * enregistrement) : la liste des modules, leurs champs et le nettoyage des
 * données sont définis UNE fois ici.
 *
 * Stockage : praticien_pages.blocs (JSON, liste ordonnée de modules) et
 * praticien_pages.apparence (JSON : couleur, en-tête, police).
 * Chaque module : ['id' => 'b1a2…', 'type' => 'faq', 'visible' => true, 'titre' => '…', …champs].
 */

const PP_MAX_BLOCS = 24;

/** Modules disponibles : libellé, description, titre par défaut, unique (une seule fois), fixe (non supprimable). */
function ppModules(): array
{
    return [
        'presentation' => ['label' => 'Présentation', 'icone' => '👋', 'desc' => 'Qui vous êtes, ce qui vous a menée à la naturopathie.', 'titre' => 'Présentation'],
        'approche'     => ['label' => 'Mon approche', 'icone' => '🌱', 'desc' => 'Votre façon d\'accompagner, en quelques étapes.', 'titre' => 'Mon approche'],
        'themes'       => ['label' => 'Ce que j\'accompagne', 'icone' => '🎯', 'desc' => 'Vos spécialités, en cartes.', 'titre' => 'Ce que j\'accompagne'],
        'seances'      => ['label' => 'Séances et tarifs', 'icone' => '💶', 'desc' => 'Vos formats : durée, tarif, visio ou cabinet.', 'titre' => 'Séances et tarifs', 'unique' => true],
        'deroule'      => ['label' => 'Déroulé d\'une séance', 'icone' => '🗓', 'desc' => 'Rassurer : ce qui se passe avant, pendant, après.', 'titre' => 'Comment se passe une séance'],
        'parcours'     => ['label' => 'Formation et parcours', 'icone' => '🎓', 'desc' => 'École, certifications, formations complémentaires.', 'titre' => 'Formation et parcours'],
        'cabinet'      => ['label' => 'Mon cabinet', 'icone' => '📍', 'desc' => 'Adresse, accès, horaires et photo du lieu.', 'titre' => 'Mon cabinet'],
        'infos'        => ['label' => 'Infos pratiques', 'icone' => 'ℹ️', 'desc' => 'Mutuelles, règlement, annulation…', 'titre' => 'Infos pratiques'],
        'faq'          => ['label' => 'Questions fréquentes', 'icone' => '❓', 'desc' => 'Vos réponses aux questions qu\'on vous pose (bon pour Google).', 'titre' => 'Questions fréquentes'],
        'citation'     => ['label' => 'Citation', 'icone' => '❝', 'desc' => 'Une phrase qui vous ressemble.', 'titre' => ''],
        'texte'        => ['label' => 'Texte libre', 'icone' => '✏️', 'desc' => 'Un paragraphe sur ce que vous voulez.', 'titre' => ''],
        'articles'     => ['label' => 'Articles relus', 'icone' => '📚', 'desc' => 'Les articles NaturoVisio que vous avez relus (automatique).', 'titre' => 'Articles que j\'ai relus', 'unique' => true],
        'contact'      => ['label' => 'Contact et réseaux', 'icone' => '🔗', 'desc' => 'Instagram, Facebook, LinkedIn, votre site.', 'titre' => 'Me suivre', 'unique' => true],
        'rdv'          => ['label' => 'Prise de rendez-vous', 'icone' => '📅', 'desc' => 'Vos créneaux en ligne, ou un formulaire de demande.', 'titre' => 'Prendre rendez-vous', 'unique' => true, 'fixe' => true],
    ];
}

/**
 * Champs de chaque module (hors titre et visible, communs à tous).
 * k : clé ; t : text | textarea | url | select | case | photo | liste ; max : longueur ;
 * liste : 'max' éléments et 'champs' (mêmes formats).
 */
function ppChamps(): array
{
    $etape = ['titre' => ['t' => 'text', 'label' => 'Titre', 'max' => 80], 'texte' => ['t' => 'textarea', 'label' => 'Texte', 'max' => 400]];
    return [
        'presentation' => ['texte' => ['t' => 'textarea', 'label' => 'Texte', 'max' => 5000, 'lignes' => 8, 'aide' => 'Séparez les paragraphes par une ligne vide.'],
                           'photo' => ['t' => 'photo', 'label' => 'Photo (facultative)']],
        'approche'     => ['intro' => ['t' => 'textarea', 'label' => 'Introduction', 'max' => 1000],
                           'etapes' => ['t' => 'liste', 'label' => 'Étapes', 'max' => 6, 'ajout' => 'Ajouter une étape', 'champs' => $etape]],
        'themes'       => ['intro' => ['t' => 'textarea', 'label' => 'Introduction (facultative)', 'max' => 600],
                           'cartes' => ['t' => 'liste', 'label' => 'Cartes', 'max' => 9, 'ajout' => 'Ajouter une carte', 'champs' => ['titre' => ['t' => 'text', 'label' => 'Titre', 'max' => 80], 'texte' => ['t' => 'textarea', 'label' => 'Texte', 'max' => 300]]]],
        'seances'      => ['source' => ['t' => 'select', 'label' => 'Contenu', 'choix' => ['libre' => 'Écrit ici', 'prestations' => 'Mes séances des Réglages (toujours à jour)']],
                           'offres' => ['t' => 'liste', 'label' => 'Formats', 'max' => 6, 'ajout' => 'Ajouter un format', 'champs' => [
                               'nom' => ['t' => 'text', 'label' => 'Nom', 'max' => 80],
                               'duree' => ['t' => 'text', 'label' => 'Durée', 'max' => 30],
                               'prix' => ['t' => 'text', 'label' => 'Tarif', 'max' => 30],
                               'lieu' => ['t' => 'select', 'label' => 'Où', 'choix' => ['visio' => 'En visio', 'cabinet' => 'Au cabinet', 'les-deux' => 'Visio ou cabinet']],
                               'points' => ['t' => 'textarea', 'label' => 'Ce qui est compris (une ligne = un point)', 'max' => 600],
                               'avant' => ['t' => 'case', 'label' => 'Mettre en avant'],
                           ]],
                           'note' => ['t' => 'textarea', 'label' => 'Note sous les tarifs', 'max' => 400]],
        'deroule'      => ['etapes' => ['t' => 'liste', 'label' => 'Étapes', 'max' => 6, 'ajout' => 'Ajouter une étape', 'champs' => $etape]],
        'parcours'     => ['elements' => ['t' => 'liste', 'label' => 'Lignes', 'max' => 12, 'ajout' => 'Ajouter une ligne', 'champs' => [
                               'annee' => ['t' => 'text', 'label' => 'Année', 'max' => 20],
                               'libelle' => ['t' => 'text', 'label' => 'Formation, école, expérience', 'max' => 200],
                           ]]],
        'cabinet'      => ['adresse' => ['t' => 'text', 'label' => 'Adresse', 'max' => 200],
                           'acces' => ['t' => 'textarea', 'label' => 'Accès (transports, parking, accessibilité)', 'max' => 400],
                           'horaires' => ['t' => 'textarea', 'label' => 'Jours et horaires', 'max' => 400],
                           'photo' => ['t' => 'photo', 'label' => 'Photo du cabinet']],
        'infos'        => ['lignes' => ['t' => 'liste', 'label' => 'Infos', 'max' => 10, 'ajout' => 'Ajouter une info', 'champs' => ['titre' => ['t' => 'text', 'label' => 'Titre', 'max' => 80], 'texte' => ['t' => 'textarea', 'label' => 'Texte', 'max' => 300]]]],
        'faq'          => ['questions' => ['t' => 'liste', 'label' => 'Questions', 'max' => 10, 'ajout' => 'Ajouter une question', 'champs' => ['q' => ['t' => 'text', 'label' => 'Question', 'max' => 200], 'r' => ['t' => 'textarea', 'label' => 'Réponse', 'max' => 800]]]],
        'citation'     => ['texte' => ['t' => 'textarea', 'label' => 'Citation', 'max' => 300], 'auteur' => ['t' => 'text', 'label' => 'Auteur (facultatif)', 'max' => 100]],
        'texte'        => ['texte' => ['t' => 'textarea', 'label' => 'Texte', 'max' => 3000, 'lignes' => 6, 'aide' => 'Une ligne qui commence par « - » devient une puce.']],
        'articles'     => [],
        'contact'      => ['instagram' => ['t' => 'url', 'label' => 'Instagram', 'max' => 200], 'facebook' => ['t' => 'url', 'label' => 'Facebook', 'max' => 200],
                           'linkedin' => ['t' => 'url', 'label' => 'LinkedIn', 'max' => 200], 'site' => ['t' => 'url', 'label' => 'Votre site', 'max' => 200]],
        'rdv'          => ['mode' => ['t' => 'select', 'label' => 'Ce que voient les visiteurs', 'choix' => ['creneaux' => 'Mes créneaux, si la réservation en ligne est activée', 'demande' => 'Un formulaire de demande']],
                           'intro' => ['t' => 'textarea', 'label' => 'Texte d\'accueil', 'max' => 400]],
    ];
}

/** Apparence : couleurs (clair / sombre), en-têtes et polices proposés. */
function ppCouleurs(): array
{
    return [
        'sauge'      => ['label' => 'Sauge',      'a' => ['#3f6b4f', '#8fc3a0'], 'd' => ['#2c4d38', '#b5dcc0'], 't' => ['#e3ede4', '#22352a'], 'c' => ['#b85c38', '#e3936f']],
        'terracotta' => ['label' => 'Terracotta', 'a' => ['#a4532f', '#e8a07c'], 'd' => ['#7c3c20', '#f3c3a8'], 't' => ['#f6e3d8', '#3a2a22'], 'c' => ['#3f6b4f', '#8fc3a0']],
        'ocean'      => ['label' => 'Océan',      'a' => ['#2f5d73', '#8cc0d6'], 'd' => ['#1f4253', '#b8dbe9'], 't' => ['#dde9ee', '#1d2e36'], 'c' => ['#c07a3a', '#e6aa72']],
        'prune'      => ['label' => 'Prune',      'a' => ['#6b3f5e', '#d1a2c3'], 'd' => ['#4e2c44', '#e6c6dc'], 't' => ['#efe1ea', '#33232e'], 'c' => ['#b85c38', '#e3936f']],
        'olive'      => ['label' => 'Olive',      'a' => ['#5f6a2a', '#c2cc86'], 'd' => ['#454e1c', '#dbe2ab'], 't' => ['#eceed9', '#2c3020'], 'c' => ['#9a5b2e', '#dca170']],
        'lavande'    => ['label' => 'Lavande',    'a' => ['#55538a', '#b3b1e3'], 'd' => ['#3d3b6b', '#d4d3f2'], 't' => ['#e6e5f2', '#2a2a3c'], 'c' => ['#b4654a', '#e39d82']],
    ];
}

function ppEntetes(): array
{
    return ['classique' => 'Texte à gauche, photo à droite', 'centre' => 'Centré, photo ronde', 'bandeau' => 'Bandeau coloré'];
}

function ppPolices(): array
{
    return ['elegante' => 'Élégante (titres avec empattements)', 'moderne' => 'Moderne (titres sans empattements)'];
}

function ppModalites(): array
{
    return ['visio' => 'En visio', 'cabinet' => 'Au cabinet', 'mixte' => 'En visio et au cabinet'];
}

function ppApparenceNettoyer($in): array
{
    $in = is_array($in) ? $in : [];
    return [
        'couleur' => isset(ppCouleurs()[$in['couleur'] ?? '']) ? $in['couleur'] : 'sauge',
        'entete' => isset(ppEntetes()[$in['entete'] ?? '']) ? $in['entete'] : 'classique',
        'police' => isset(ppPolices()[$in['police'] ?? '']) ? $in['police'] : 'elegante',
    ];
}

/** Chemin d'une photo envoyée par le praticien (dossier uploads de l'appli), ou null. */
function ppPhotoValide($v, ?int $userId = null): ?string
{
    if (!is_string($v) || !preg_match('#^page/(\d+)/[a-f0-9]{24}\.jpg$#', $v, $m)) {
        return null;
    }
    return ($userId === null || (int) $m[1] === $userId) ? $v : null;
}

function ppTexte($v, int $max, bool $multi = false): string
{
    $v = is_scalar($v) ? (string) $v : '';
    $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $v) ?? '';
    $v = $multi ? preg_replace("/\r\n?/", "\n", $v) : preg_replace('/\s+/u', ' ', $v);
    return mb_substr(trim((string) $v), 0, $max, 'UTF-8');
}

function ppUrl($v, int $max): string
{
    $v = ppTexte($v, $max);
    if ($v !== '' && !preg_match('#^https?://#i', $v)) {
        $v = 'https://' . $v;
    }
    return ($v !== '' && filter_var($v, FILTER_VALIDATE_URL) && preg_match('#^https?://[^/\s]+\.[^/\s]+#i', $v)) ? $v : '';
}

/** Nettoie une valeur selon la définition de son champ. */
function ppChampNettoyer(array $def, $v, ?int $userId)
{
    switch ($def['t']) {
        case 'textarea': return ppTexte($v, $def['max'], true);
        case 'url':      return ppUrl($v, $def['max']);
        case 'case':     return !empty($v);
        case 'photo':    return ppPhotoValide($v, $userId) ?? '';
        case 'select':   return isset($def['choix'][$v]) ? $v : array_key_first($def['choix']);
        case 'liste':
            $out = [];
            foreach (array_slice(is_array($v) ? array_values($v) : [], 0, $def['max']) as $el) {
                $ligne = [];
                foreach ($def['champs'] as $k => $sous) {
                    $ligne[$k] = ppChampNettoyer($sous, is_array($el) ? ($el[$k] ?? '') : '', $userId);
                }
                $out[] = $ligne;
            }
            return $out;
        default:         return ppTexte($v, $def['max'] ?? 200);
    }
}

/**
 * Nettoie la liste des modules reçue du constructeur (JSON ou tableau).
 * Types inconnus écartés, modules uniques dédoublonnés, module « rdv » toujours présent.
 */
function ppBlocsNettoyer($blocs, ?int $userId = null): array
{
    if (is_string($blocs)) {
        $blocs = json_decode($blocs, true);
    }
    $modules = ppModules();
    $champs = ppChamps();
    $out = [];
    $vus = [];
    foreach (is_array($blocs) ? $blocs : [] as $b) {
        $type = is_array($b) ? ($b['type'] ?? '') : '';
        if (!isset($modules[$type]) || (!empty($modules[$type]['unique']) && isset($vus[$type])) || count($out) >= PP_MAX_BLOCS) {
            continue;
        }
        $vus[$type] = true;
        $n = [
            'id' => preg_match('/^[a-z0-9]{4,16}$/', (string) ($b['id'] ?? '')) ? $b['id'] : substr(bin2hex(random_bytes(5)), 0, 8),
            'type' => $type,
            'visible' => !empty($modules[$type]['fixe']) || !array_key_exists('visible', $b) || !empty($b['visible']),
            'titre' => ppTexte($b['titre'] ?? $modules[$type]['titre'], 100),
        ];
        foreach ($champs[$type] as $k => $def) {
            $n[$k] = ppChampNettoyer($def, $b[$k] ?? null, $userId);
        }
        $out[] = $n;
    }
    if (!isset($vus['rdv'])) {
        $out[] = ppBlocNouveau('rdv');
    }
    return $out;
}

/** Un module neuf, avec un contenu de départ utile quand il y en a un. */
function ppBlocNouveau(string $type, array $p = []): array
{
    $m = ppModules()[$type];
    $b = ['id' => substr(bin2hex(random_bytes(5)), 0, 8), 'type' => $type, 'visible' => true, 'titre' => $m['titre']];
    foreach (ppChamps()[$type] as $k => $def) {
        $b[$k] = $def['t'] === 'liste' ? [] : ($def['t'] === 'case' ? false : '');
    }
    switch ($type) {
        case 'presentation':
            $b['texte'] = (string) ($p['presentation'] ?? '');
            break;
        case 'themes':
            $libelles = function_exists('siteThemes') ? siteThemes() : [];
            foreach (array_filter(explode(',', (string) ($p['themes'] ?? ''))) as $t) {
                if (isset($libelles[$t])) {
                    $b['cartes'][] = ['titre' => $libelles[$t], 'texte' => ''];
                }
            }
            break;
        case 'seances':
            $lieu = ($p['modalites'] ?? 'visio') === 'cabinet' ? 'cabinet' : (($p['modalites'] ?? 'visio') === 'mixte' ? 'les-deux' : 'visio');
            $b['offres'] = [
                ['nom' => 'Première séance', 'duree' => 'Environ ' . ($p['duree_premiere'] ?? '1 h 15'), 'prix' => (string) ($p['prix_premiere'] ?? ''), 'lieu' => $lieu,
                 'points' => "Bilan complet de votre hygiène de vie\nVos objectifs et vos priorités\nProgramme d'hygiène vitale personnalisé et écrit", 'avant' => true],
                ['nom' => 'Séance de suivi', 'duree' => 'Environ ' . ($p['duree_suivi'] ?? '45 min'), 'prix' => (string) ($p['prix_suivi'] ?? ''), 'lieu' => $lieu,
                 'points' => "Point sur ce qui a changé\nAjustement du programme\nNouvelles étapes adaptées", 'avant' => false],
            ];
            $b['source'] = 'prestations';
            $b['note'] = 'Facture remise après chaque séance. Renseignez-vous auprès de votre mutuelle pour une éventuelle prise en charge.';
            break;
        case 'deroule':
            $b['etapes'] = [
                ['titre' => 'Votre rendez-vous', 'texte' => 'Vous prenez rendez-vous depuis cette page.'],
                ['titre' => 'Le bilan', 'texte' => 'Nous faisons le point sur votre hygiène de vie, vos habitudes et vos objectifs.'],
                ['titre' => 'Votre programme', 'texte' => 'Vous recevez un programme d\'hygiène vitale écrit, adapté à votre rythme.'],
                ['titre' => 'Le suivi', 'texte' => 'Nous ajustons ensemble au fil des semaines.'],
            ];
            break;
        case 'infos':
            $b['lignes'] = [
                ['titre' => 'Mutuelle', 'texte' => 'Certaines mutuelles remboursent une partie des séances : renseignez-vous auprès de la vôtre.'],
                ['titre' => 'Règlement', 'texte' => 'Facture remise après chaque séance.'],
            ];
            break;
        case 'faq':
            $b['questions'] = [
                ['q' => 'La naturopathie remplace-t-elle un traitement médical ?', 'r' => 'Non. La naturopathie accompagne votre hygiène de vie, en complément de votre suivi médical. Ne modifiez jamais un traitement sans l\'avis de votre médecin.'],
            ];
            break;
        case 'rdv':
            $b['intro'] = '';
            break;
    }
    return $b;
}

/** Modules d'une page : ceux enregistrés, ou une composition de départ tirée des anciens champs. */
function ppBlocs(array $p): array
{
    $j = isset($p['blocs']) && $p['blocs'] !== null ? json_decode((string) $p['blocs'], true) : null;
    if (is_array($j) && $j) {
        return ppBlocsNettoyer($j);
    }
    $out = [];
    foreach (['presentation', 'themes', 'seances', 'deroule', 'articles', 'rdv'] as $t) {
        $b = ppBlocNouveau($t, $p);
        if ($t === 'seances' && (!empty($p['publie']) || !empty($p['prix_premiere']) || !empty($p['prix_suivi']))) {
            $b['source'] = 'libre'; // page d'avant les modules : tarifs déjà écrits
        }
        if ($t === 'presentation' && trim($b['texte']) === '') {
            $b['visible'] = false;
        }
        $out[] = $b;
    }
    return $out;
}

/**
 * Séances des Réglages présentées comme les formats du module « Séances et
 * tarifs ». $prestations : resaPrestations() (app/data/reservation.php).
 */
function ppOffresPrestations(array $prestations): array
{
    $out = [];
    foreach ($prestations as $i => $p) {
        $lieux = array_map(fn($l) => RESA_LIEUX[$l], $p['lieux']);
        $out[] = ['nom' => $p['nom'], 'duree' => resaDuree((int) $p['duree_minutes']), 'prix' => resaPrix($p['tarif']), 'lieu' => '',
            'lieu_texte' => implode(' ou ', array_map(fn($l, $k) => $k ? mb_strtolower($l) : $l, $lieux, array_keys($lieux))),
            'points' => (string) $p['description'], 'avant' => $i === 0, 'prestation' => (int) $p['reservable'] === 1 ? (int) $p['id'] : 0];
    }
    return $out;
}

/** Données d'identité (en-tête de la page), nettoyées. Le slug est vérifié à part (unicité). */
function ppIdentiteNettoyer(array $in, array $themesValides, ?int $userId = null): array
{
    $email = ppTexte($in['email_public'] ?? '', 255);
    return [
        'nom_affiche' => ppTexte($in['nom_affiche'] ?? '', 150),
        'titre' => ppTexte($in['titre'] ?? '', 150) ?: 'Naturopathe',
        'accroche' => ppTexte($in['accroche'] ?? '', 255) ?: null,
        'ville' => ppTexte($in['ville'] ?? '', 100) ?: null,
        'modalites' => isset(ppModalites()[$in['modalites'] ?? '']) ? $in['modalites'] : 'visio',
        'email_public' => ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) ? $email : null,
        'telephone_public' => ppTexte($in['telephone_public'] ?? '', 30) ?: null,
        'certification' => ppTexte($in['certification'] ?? '', 255) ?: null,
        'themes' => implode(',', array_values(array_intersect($themesValides, (array) ($in['themes'] ?? [])))) ?: null,
        'photo' => ppPhotoValide($in['photo'] ?? null, $userId),
    ];
}

/** Anciennes colonnes tenues à jour (annuaire, données structurées) à partir des modules. */
function ppColonnesHeritees(array $blocs): array
{
    $c = ['presentation' => null, 'duree_premiere' => '1 h 15', 'prix_premiere' => null, 'duree_suivi' => '45 min', 'prix_suivi' => null];
    foreach ($blocs as $b) {
        if ($b['type'] === 'presentation' && $c['presentation'] === null && $b['visible'] && $b['texte'] !== '') {
            $c['presentation'] = $b['texte'];
        }
        if ($b['type'] === 'seances' && $b['visible']) {
            foreach (array_slice($b['offres'], 0, 2) as $i => $o) {
                $suffixe = $i === 0 ? 'premiere' : 'suivi';
                $c['duree_' . $suffixe] = mb_substr(preg_replace('/^environ\s+/iu', '', $o['duree']) ?: $c['duree_' . $suffixe], 0, 30);
                $c['prix_' . $suffixe] = $o['prix'] !== '' ? mb_substr($o['prix'], 0, 30) : null;
            }
        }
    }
    return $c;
}

/**
 * Module sans rien à montrer : il n'est pas publié (sinon, un titre seul).
 * Mêmes règles que l'affichage de pages/praticien.php ; « articles » et
 * « seances » dépendent d'autres données et sont vérifiés là-bas.
 */
function ppBlocVide(array $b, array $p = []): bool
{
    $rempli = static function ($liste, string ...$cles): bool {
        foreach ((array) $liste as $x) {
            foreach ($cles as $c) {
                if (trim((string) ($x[$c] ?? '')) !== '') {
                    return true;
                }
            }
        }
        return false;
    };
    return match ($b['type']) {
        'presentation' => !$rempli([$b], 'texte', 'photo'),
        'texte', 'citation' => !$rempli([$b], 'texte'),
        'approche', 'deroule' => !$rempli([$b], 'intro') && !$rempli($b['etapes'] ?? [], 'titre', 'texte'),
        'themes' => !$rempli([$b], 'intro') && !$rempli($b['cartes'] ?? [], 'titre'),
        'parcours' => !$rempli($b['elements'] ?? [], 'libelle'),
        'cabinet' => !$rempli([$b], 'adresse', 'acces', 'horaires', 'photo'),
        'infos' => !$rempli($b['lignes'] ?? [], 'titre', 'texte'),
        'faq' => !$rempli($b['questions'] ?? [], 'q'),
        'contact' => !$rempli([$b], 'instagram', 'facebook', 'linkedin', 'site') && !$rempli([$p], 'email_public', 'telephone_public'),
        default => false,
    };
}
