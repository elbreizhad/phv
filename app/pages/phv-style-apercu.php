<?php
/**
 * Aperçu de la mise en page du PHV sur un exemple fictif, avec les réglages
 * en cours de saisie (non enregistrés) passés dans l'adresse.
 */
require_once __DIR__ . '/../data/phv-beta.php';
require_once __DIR__ . '/../data/phv-style.php';

header('X-Robots-Tag: noindex, nofollow');
$enregistre = phvStyleCharger(getDB(), currentUserId());
$in = $_GET;
unset($in['logo'], $in['page']);
$apercuStyle = phvStyleNettoyer($in, $enregistre);
if (getGet('supprimer_logo') === '1') {
    $apercuStyle['logo'] = null;
}

$apercuDemo = [
    'consultation' => [
        'client_prenom' => 'Camille',
        'client_dob' => date('Y-m-d', strtotime('-38 years')),
        'client_profession' => 'Enseignante',
        'date_consultation' => date('Y-m-d'),
    ],
    'contenu' => [
        'ia' => [],
        'produits' => [],
        'sections' => array_merge(array_fill_keys(array_keys(phvBetaSections()), ''), [
            'objectifs' => "Retrouver un sommeil réparateur\nRéduire les ballonnements après les repas\nGagner en énergie le matin",
            'rappels' => "Mastiquer longuement chaque bouchée\nBoire 1,5 L d'eau par jour, en dehors des repas",
            'limiter' => "Sucres rapides et produits ultra-transformés\nCafé après 14 h",
            'privilegier' => "Légumes de saison, cuits à la vapeur douce\nOléagineux : amandes, noix (une poignée)",
            'menu_petitdej' => "Porridge d'avoine, fruits rouges, graines de courge",
            'menu_dejeuner' => "Assiette : ½ légumes, ¼ protéines, ¼ céréales complètes",
            'activite' => "Marche de 30 minutes par jour, de préférence le matin",
            'stress' => "Cohérence cardiaque : 3 fois 5 minutes par jour",
            'routine_soir' => "Écrans coupés 1 h avant le coucher\nTisane de camomille",
            'autres' => "Bain de pieds tiède le soir en cas de jambes lourdes",
        ]),
    ],
    'produits' => [
        'complement' => [[
            'posologie' => "1 gélule le soir au coucher",
            'remarques' => "1 mois, puis faire le point",
            'row' => ['nom' => 'Magnésium bisglycinate (exemple)', 'laboratoire' => 'Laboratoire', 'lien' => '', 'photo' => null],
        ]],
    ],
];

require __DIR__ . '/phv-beta-print.php';
