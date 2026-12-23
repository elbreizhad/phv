<?php
/**
 * Éditeur du site et auteur des contenus (mentions légales, données structurées).
 * Source : https://pertec.fr/mentions-legales (Pertec, créateur et gérant de NaturoVisio).
 */

/** Signature des contenus du site (questions, pages éditoriales). */
const SITE_AUTEUR = "L'équipe NaturoVisio";

/**
 * Date de la version en vigueur des conditions, de la confidentialité et du
 * contrat sur les données (à changer en même temps que CONDITIONS_VERSION
 * dans app/config/app.php).
 */
const SITE_JURIDIQUE_MAJ = '2026-12-23';

function siteEditeur(): array
{
    return [
        'nom' => 'Pertec',
        'site' => 'https://pertec.fr',
        'role' => 'créateur et gérant de NaturoVisio',
        'statut' => 'Micro-entreprise',
        'adresse' => 'Évreux (27000), France',
        'siret' => '831 395 736 00018',
        'tva' => 'Non assujetti (article 293 B du CGI)',
        'directeur' => 'Fabien Perrin',
        'email' => 'contact@pertec.fr',
        'hebergeur' => [
            'nom' => 'PlanetHoster',
            'adresse' => '4416 Louis B. Mayer, Laval, Québec H7P 0G1, Canada',
            'site' => 'https://www.planethoster.com',
        ],
    ];
}
