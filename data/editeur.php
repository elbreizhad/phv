<?php
/**
 * Éditeur du site et auteur des contenus.
 *
 * NaturoVisio est créé et géré par Pertec. Les champs légaux détaillés
 * (forme, adresse, SIRET, directeur de la publication) viennent de
 * config/site-config.php (SITE_EDITEUR) tant qu'ils ne sont pas écrits ici.
 */

/** Signature des contenus du site (questions, pages éditoriales). */
const SITE_AUTEUR = "L'équipe NaturoVisio";

function siteEditeur(): array
{
    $detail = defined('SITE_EDITEUR') ? trim((string) SITE_EDITEUR) : '';
    $hebergeur = defined('SITE_HEBERGEUR') ? trim((string) SITE_HEBERGEUR) : '';
    return [
        'nom' => 'Pertec',
        'site' => 'https://pertec.fr',
        'role' => 'créateur et gérant de NaturoVisio',
        // Les textes d'exemple du fichier de configuration (« [Nom / raison sociale…] ») ne sont jamais affichés.
        'detail' => ($detail === '' || $detail[0] === '[') ? '' : $detail,
        'hebergeur' => ($hebergeur === '' || $hebergeur[0] === '[') ? 'PlanetHoster' : $hebergeur,
    ];
}
