<?php
/**
 * Bibliothèque de fiches (matière médicale et pathologies) :
 *  - base commune : les fiches livrées avec l'appli, plus les ajouts et
 *    corrections de l'administration (user_id NULL) ;
 *  - fiches du praticien : ses versions personnalisées d'une fiche commune
 *    (base_cle renseignée), ses propres fiches, et celles qu'il a masquées.
 * Chaque praticien voit : commune, remplacée par sa version là où il en a
 * une, plus ses fiches, moins les masquées. L'administration voit les fiches
 * créées ou modifiées par les praticiens et peut les verser dans la base commune.
 */

function syncFichesBiblioSchema(PDO $db): array
{
    $db->exec("CREATE TABLE IF NOT EXISTS fiches_perso (
        id INT AUTO_INCREMENT PRIMARY KEY,
        type VARCHAR(20) NOT NULL,
        user_id INT NULL,
        base_cle VARCHAR(190) NULL,
        masque TINYINT(1) NOT NULL DEFAULT 0,
        nom VARCHAR(200) NOT NULL DEFAULT '',
        groupe VARCHAR(150) NOT NULL DEFAULT '',
        categorie VARCHAR(150) NOT NULL DEFAULT '',
        contenu MEDIUMTEXT NULL,
        origine VARCHAR(20) NOT NULL DEFAULT 'manuel',
        a_relire TINYINT(1) NOT NULL DEFAULT 0,
        admin_statut VARCHAR(20) NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_type_user (type, user_id),
        INDEX idx_admin (admin_statut),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    return ['Bibliothèque de fiches (communes et personnelles) vérifiée.'];
}

/** Libellés des types. */
function fbTypes(): array
{
    return ['matiere' => 'Ressource', 'pathologie' => 'Fiche pathologie'];
}

/** Champs de contenu de chaque type, dans l'ordre d'affichage. */
function fbChamps(string $type): array
{
    if ($type === 'matiere') {
        return ['partie_utilisee' => 'Partie utilisée', 'description' => 'Description', 'indication' => 'Indications',
            'proprietes' => 'Propriétés', 'contre_indications' => 'Contre-indications et précautions', 'posologie' => 'Posologie',
            'synergies' => 'Synergies', 'sources_alimentaires' => 'Sources alimentaires', 'conseil_du_moment' => 'Conseil', 'notes' => 'Notes', 'source' => 'Source'];
    }
    return ['description' => 'Description', 'causes' => 'Causes', 'signes_cliniques' => 'Signes cliniques',
        'conseils_alimentation' => 'Conseils alimentation', 'aliments_eviter' => 'Aliments à éviter', 'aliments_privilegier' => 'Aliments à privilégier',
        'conseils_activite' => 'Activité physique', 'conseils_stress' => 'Gestion du stress', 'conseils_routine' => 'Routine',
        'complements' => 'Compléments', 'phytotherapie' => 'Phytothérapie', 'aromatherapie' => 'Aromathérapie', 'notes' => 'Notes', 'source' => 'Source'];
}

/** Clé du champ « groupe » : section (matière médicale) ou système (pathologie). */
function fbChampGroupe(string $type): string
{
    return $type === 'matiere' ? 'section' : 'systeme';
}

function fbUtilisateur(): ?int
{
    return (function_exists('isLoggedIn') && isLoggedIn()) ? (int)currentUserId() : null;
}

function fbSlug(string $t): string
{
    require_once __DIR__ . '/matiere-medicale.php';
    return trim(preg_replace('/[^a-z0-9]+/', '-', mmSansAccents($t)), '-');
}

/** Fiches livrées avec l'appli, indexées par une clé tirée du nom (stable si la liste bouge). */
function fbBase(string $type): array
{
    static $cache = [];
    if (isset($cache[$type])) {
        return $cache[$type];
    }
    $res = [];
    if ($type === 'matiere') {
        require_once __DIR__ . '/matiere-medicale.php';
        foreach (mmListeBase() as $r) {
            $cle = $r['section'] . ':' . fbSlug($r['nom']);
            while (isset($res[$cle])) {
                $cle .= '-2';
            }
            $r['cle'] = $cle;
            $res[$cle] = $r;
        }
    } else {
        require_once __DIR__ . '/fiches-pathologies.php';
        foreach (getFichesPathologiesBase() as $r) {
            $cle = 'patho:' . fbSlug($r['nom']);
            while (isset($res[$cle])) {
                $cle .= '-2';
            }
            $r['cle'] = $cle;
            $res[$cle] = $r;
        }
    }
    foreach ($res as &$r) {
        $r['statut'] = 'commune';
    }
    return $cache[$type] = $res;
}

/** Contenu d'une ligne fiches_perso, au format d'une fiche. */
function fbDepuisLigne(string $type, array $l): array
{
    $contenu = json_decode((string)$l['contenu'], true) ?: [];
    $f = ['nom' => $l['nom'], fbChampGroupe($type) => $l['groupe']];
    if ($type === 'matiere') {
        $f['categorie'] = $l['categorie'];
    }
    foreach (array_keys(fbChamps($type)) as $k) {
        $f[$k] = (string)($contenu[$k] ?? '');
    }
    return $f;
}

/**
 * Fiches vues par un praticien (null : base commune seule).
 * Chaque fiche porte 'cle' et 'statut' (commune | personnalisee | mienne),
 * plus 'perso_id', 'maj_dispo' (la commune a changé depuis sa version) et 'a_relire'.
 */
function fbListe(string $type, ?int $userId, bool $avecMasquees = false): array
{
    static $cache = [];
    $k = $type . ':' . (int)$userId . ($avecMasquees ? ':tout' : '');
    if (isset($cache[$k])) {
        return $cache[$k];
    }
    $liste = fbBase($type);
    $communeMaj = [];
    try {
        $st = getDB()->prepare("SELECT * FROM fiches_perso WHERE type = ? AND (user_id IS NULL OR user_id = ?) ORDER BY (user_id IS NOT NULL), id");
        $st->execute([$type, (int)$userId]);
        $lignes = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $lignes = []; // table pas encore créée
    }
    foreach ($lignes as $l) {
        $commune = $l['user_id'] === null;
        $base = $l['base_cle'];
        if ($base !== null && (int)$l['masque'] === 1) {
            if ($commune || !$avecMasquees) { // masquée par le praticien : gardée pour les vérifications de sécurité
                unset($liste[$base]);
            }
            continue;
        }
        if ($base !== null && !isset($liste[$base]) && !$commune) {
            continue; // fiche commune retirée entre-temps
        }
        $f = fbDepuisLigne($type, $l);
        if ($base !== null) {
            $f['cle'] = $base;
            if ($commune) {
                $f['statut'] = 'commune';
                $communeMaj[$base] = $l['updated_at'];
            } else {
                $f['statut'] = 'personnalisee';
                $f['perso_id'] = (int)$l['id'];
                $f['maj_dispo'] = isset($communeMaj[$base]) && $communeMaj[$base] > $l['updated_at'];
            }
        } else {
            $f['cle'] = 'f:' . $l['id'];
            $f['statut'] = $commune ? 'commune' : 'mienne';
            if (!$commune) {
                $f['perso_id'] = (int)$l['id'];
            }
            if ($commune) {
                $communeMaj[$f['cle']] = $l['updated_at'];
            }
        }
        $f['a_relire'] = (int)$l['a_relire'] === 1;
        $liste[$f['cle']] = $f;
    }
    return $cache[$k] = $liste;
}

/** Fiches communes qu'un praticien a masquées : [cle => nom]. */
function fbMasquees(PDO $db, string $type, int $userId): array
{
    $res = [];
    try {
        $st = $db->prepare("SELECT base_cle FROM fiches_perso WHERE type = ? AND user_id = ? AND masque = 1");
        $st->execute([$type, $userId]);
        $communes = fbListe($type, null);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $cle) {
            if (isset($communes[$cle])) {
                $res[$cle] = $communes[$cle]['nom'];
            }
        }
    } catch (PDOException $e) {
    }
    asort($res);
    return $res;
}

/** Ligne propre au praticien (ou commune si $userId null) pour une clé. */
function fbLigne(PDO $db, string $type, ?int $userId, string $cle): ?array
{
    if (str_starts_with($cle, 'f:')) { // fiche à soi ; sinon (plus bas) sa version d'une fiche commune ajoutée par l'administration
        $st = $db->prepare("SELECT * FROM fiches_perso WHERE id = ? AND type = ? AND " . ($userId === null ? 'user_id IS NULL' : 'user_id = ?') . " AND base_cle IS NULL");
        $st->execute($userId === null ? [(int)substr($cle, 2), $type] : [(int)substr($cle, 2), $type, $userId]);
        if (($ligne = $st->fetch(PDO::FETCH_ASSOC)) || $userId === null) {
            return $ligne ?: null;
        }
    }
    $st = $db->prepare("SELECT * FROM fiches_perso WHERE type = ? AND base_cle = ? AND " . ($userId === null ? 'user_id IS NULL' : 'user_id = ?') . " ORDER BY id DESC LIMIT 1");
    $st->execute($userId === null ? [$type, $cle] : [$type, $cle, $userId]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

/**
 * Enregistre une fiche. $cle : null = nouvelle fiche ; clé d'une fiche
 * commune = version personnalisée (ou correction commune si $userId null) ;
 * 'f:id' d'une fiche à soi = modification.
 * $f : nom, groupe, categorie et champs du type.
 * @return string clé de la fiche enregistrée
 */
function fbEnregistrer(PDO $db, string $type, ?int $userId, ?string $cle, array $f, string $origine = 'manuel', bool $aRelire = false): string
{
    $contenu = [];
    foreach (array_keys(fbChamps($type)) as $k) {
        $contenu[$k] = mb_substr(trim((string)($f[$k] ?? '')), 0, 20000);
    }
    $nom = mb_substr(trim((string)($f['nom'] ?? '')), 0, 200);
    $groupe = mb_substr(trim((string)($f['groupe'] ?? '')), 0, 150);
    $categorie = mb_substr(trim((string)($f['categorie'] ?? '')), 0, 150);
    if ($nom === '') {
        throw new InvalidArgumentException('Le nom de la fiche est obligatoire.');
    }
    // fiche d'un praticien (hors administration) : signalée à l'administration
    $statut = ($userId !== null && !fbEstAdmin($db, $userId)) ? 'nouvelle' : null;
    $json = json_encode($contenu, JSON_UNESCAPED_UNICODE);
    $ligne = $cle !== null ? fbLigne($db, $type, $userId, $cle) : null;
    if ($ligne) {
        $db->prepare("UPDATE fiches_perso SET nom = ?, groupe = ?, categorie = ?, contenu = ?, masque = 0, a_relire = ?, admin_statut = COALESCE(?, admin_statut), updated_at = NOW() WHERE id = ?")
            ->execute([$nom, $groupe, $categorie, $json, $aRelire ? 1 : 0, $statut, $ligne['id']]);
        if ($statut) {
            $db->prepare("UPDATE fiches_perso SET admin_statut = 'nouvelle' WHERE id = ?")->execute([$ligne['id']]);
        }
        return $cle;
    }
    if ($cle !== null && str_starts_with($cle, 'f:') && $userId !== null) {
        // fiche commune ajoutée par l'administration : version personnalisée
        if (!isset(fbListe($type, null)[$cle])) {
            throw new InvalidArgumentException('Fiche introuvable.');
        }
    }
    $base = $cle;
    $db->prepare("INSERT INTO fiches_perso (type, user_id, base_cle, nom, groupe, categorie, contenu, origine, a_relire, admin_statut) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
        ->execute([$type, $userId, $base, $nom, $groupe, $categorie, $json, $origine, $aRelire ? 1 : 0, $statut]);
    return $base ?? 'f:' . $db->lastInsertId();
}

function fbEstAdmin(PDO $db, int $userId): bool
{
    $st = $db->prepare("SELECT role FROM users WHERE id = ?");
    $st->execute([$userId]);
    return $st->fetchColumn() === 'admin';
}

/** Masque (ou réaffiche) une fiche commune pour un praticien (ou pour tous si $userId null). */
function fbMasquer(PDO $db, string $type, ?int $userId, string $cle, bool $masquer): void
{
    $ligne = fbLigne($db, $type, $userId, $cle);
    if ($masquer) {
        if ($ligne) {
            $db->prepare("UPDATE fiches_perso SET masque = 1 WHERE id = ?")->execute([$ligne['id']]);
        } else {
            $db->prepare("INSERT INTO fiches_perso (type, user_id, base_cle, masque, nom) VALUES (?, ?, ?, 1, '')")->execute([$type, $userId, $cle]);
        }
    } elseif ($ligne) {
        // ligne de masquage seule : supprimée ; version personnalisée : réaffichée
        if (trim((string)$ligne['contenu']) === '') {
            $db->prepare("DELETE FROM fiches_perso WHERE id = ?")->execute([$ligne['id']]);
        } else {
            $db->prepare("UPDATE fiches_perso SET masque = 0 WHERE id = ?")->execute([$ligne['id']]);
        }
    }
}

/** Supprime la version personnelle (retour à la commune) ou une fiche à soi. */
function fbSupprimer(PDO $db, string $type, ?int $userId, string $cle): void
{
    if ($ligne = fbLigne($db, $type, $userId, $cle)) {
        $db->prepare("DELETE FROM fiches_perso WHERE id = ?")->execute([$ligne['id']]);
        if (str_starts_with($cle, 'f:')) {
            if ($userId === null) {
                // fiche commune supprimée : la version qu'un praticien en avait faite reste, comme fiche à lui
                $db->prepare("DELETE FROM fiches_perso WHERE type = ? AND base_cle = ? AND COALESCE(contenu, '') = ''")->execute([$type, $cle]);
                $db->prepare("UPDATE fiches_perso SET base_cle = NULL, masque = 0 WHERE type = ? AND base_cle = ?")->execute([$type, $cle]);
            } else {
                $db->prepare("DELETE FROM fiches_perso WHERE type = ? AND base_cle = ? AND user_id = ?")->execute([$type, $cle, $userId]);
            }
        }
    }
}

/** Fiches créées ou modifiées par les praticiens, à examiner par l'administration. */
function fbProposees(PDO $db): array
{
    try {
        return $db->query("SELECT p.*, u.prenom AS u_prenom, u.nom AS u_nom FROM fiches_perso p JOIN users u ON u.id = p.user_id
            WHERE p.admin_statut = 'nouvelle' AND p.masque = 0 ORDER BY p.updated_at DESC LIMIT 200")->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        return [];
    }
}

function fbNbProposees(PDO $db): int
{
    try {
        return (int)$db->query("SELECT COUNT(*) FROM fiches_perso WHERE admin_statut = 'nouvelle' AND masque = 0")->fetchColumn();
    } catch (PDOException $e) {
        return 0;
    }
}

/**
 * Verse la fiche d'un praticien dans la base commune : nouvelle fiche
 * commune, ou correction de la fiche commune qu'il avait personnalisée.
 * Le nom du praticien n'est pas repris.
 */
function fbIntegrer(PDO $db, int $id): void
{
    $st = $db->prepare("SELECT * FROM fiches_perso WHERE id = ? AND user_id IS NOT NULL");
    $st->execute([$id]);
    $l = $st->fetch(PDO::FETCH_ASSOC);
    if (!$l) {
        throw new InvalidArgumentException('Fiche introuvable.');
    }
    $type = $l['type'];
    $f = fbDepuisLigne($type, $l);
    $f['groupe'] = $l['groupe'];
    $f['categorie'] = $l['categorie'];
    $db->beginTransaction();
    try {
        if ($l['base_cle'] === null) {
            $cle = fbEnregistrer($db, $type, null, null, $f, 'praticien');
            // la fiche du praticien devient sa version de la nouvelle fiche commune
            $db->prepare("UPDATE fiches_perso SET base_cle = ?, admin_statut = 'integree' WHERE id = ?")->execute([$cle, $id]);
        } else {
            fbEnregistrer($db, $type, null, $l['base_cle'], $f, 'praticien');
            $db->prepare("UPDATE fiches_perso SET admin_statut = 'integree' WHERE id = ?")->execute([$id]);
        }
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}

function fbEcarter(PDO $db, int $id): void
{
    $db->prepare("UPDATE fiches_perso SET admin_statut = 'ecartee' WHERE id = ? AND user_id IS NOT NULL")->execute([$id]);
}
