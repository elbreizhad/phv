<?php
/**
 * Le plus simple est Administration > Visio (relais Cloudflare). Ce fichier sert
 * pour un autre relais, et passe avant ce réglage.
 *
 * Réglages de la visio (facultatif). À copier en config/visio.php sur le
 * serveur, jamais dans Git si vous y mettez des identifiants.
 *
 * Sans ce fichier, un serveur STUN public est utilisé : il suffit quand les
 * deux appareils peuvent se joindre directement (la plupart des box).
 * Derrière certains réseaux d'entreprise ou en 4G, il faut un relais TURN
 * (service payant de quelques euros par mois) : indiquez-le ici.
 */
define('VISIO_ICE_SERVERS', [
    ['urls' => 'stun:stun.l.google.com:19302'],
    // ['urls' => 'turn:turn.exemple.fr:3478', 'username' => 'UTILISATEUR', 'credential' => 'MOT_DE_PASSE'],
]);
