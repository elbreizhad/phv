<?php
/**
 * Formules d'abonnement : Essentiel, Pro, Premium (voir la page publique /praticiens).
 *
 * - Premium : la case « Accès à l'IA » (users.ia_premium), comme avant.
 * - Essentiel / Pro : colonne users.formule. Vide = Pro, pour ne rien retirer
 *   aux praticiens déjà inscrits avant l'arrivée des formules.
 * - Les administrateurs ont tout.
 *
 * Fonctions par formule (catalogue officiel des compléments) :
 *   Essentiel : recherche, liste pendant la frappe, ajout à mes produits, alertes de sécurité
 *   Pro       : + « Idées pour cette cliente » (sans IA)
 *   Premium   : + suggestions de produits par l'IA
 */

function formulesListe(): array
{
    return [
        'essentiel' => 'Essentiel',
        'pro'       => 'Pro',
        'premium'   => 'Premium',
    ];
}

function syncFormulesSchema(PDO $db): array
{
    $cols = $db->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('formule', $cols, true)) {
        $db->exec("ALTER TABLE users ADD COLUMN formule VARCHAR(10) NULL");
        return ['Colonne users.formule ajoutée (formules Essentiel / Pro / Premium).'];
    }
    return ['Formules vérifiées (users.formule).'];
}

/** Formule du praticien : 'essentiel', 'pro' ou 'premium'. */
function formuleDe(int $userId): string
{
    if (isAdmin()) {
        return 'premium';
    }
    static $cache = [];
    if (isset($cache[$userId])) {
        return $cache[$userId];
    }
    $f = 'pro';
    try {
        $st = getDB()->prepare("SELECT formule, ia_premium FROM users WHERE id = ?");
        $st->execute([$userId]);
        $u = $st->fetch();
        if ($u) {
            if ((int)$u['ia_premium'] === 1) {
                $f = 'premium';
            } elseif ($u['formule'] === 'essentiel') {
                $f = 'essentiel';
            }
        }
    } catch (PDOException $e) {
        // colonnes pas encore créées : Pro par défaut
    }
    return $cache[$userId] = $f;
}

/** Le praticien a-t-il au moins cette formule ? */
function formuleAuMoins(int $userId, string $minimum): bool
{
    $ordre = array_keys(formulesListe());
    return array_search(formuleDe($userId), $ordre, true) >= array_search($minimum, $ordre, true);
}

/** Enregistre la formule choisie par l'administration (Premium = case IA). */
function formuleEnregistrer(PDO $db, int $userId, string $formule): void
{
    if (!isset(formulesListe()[$formule])) {
        return;
    }
    try {
        $db->prepare("UPDATE users SET formule = ?, ia_premium = ? WHERE id = ?")
            ->execute([$formule === 'premium' ? 'pro' : $formule, $formule === 'premium' ? 1 : 0, $userId]);
    } catch (PDOException $e) {
        // colonne formule pas encore créée : seule la case IA est gérée
        $db->prepare("UPDATE users SET ia_premium = ? WHERE id = ?")->execute([$formule === 'premium' ? 1 : 0, $userId]);
    }
}
