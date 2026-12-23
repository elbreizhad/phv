<?php
/*
 * Conditions d'utilisation et de vente de l'appli (contrat entre professionnels).
 * PREMIÈRE VERSION À FAIRE RELIRE PAR UN JURISTE avant l'ouverture des inscriptions.
 * À chaque changement : SITE_JURIDIQUE_MAJ (data/editeur.php) et CONDITIONS_VERSION (app/config/app.php).
 */
$ed = siteEditeur();
$meta = [
    'title' => "Conditions d'utilisation et de vente de l'appli | NaturoVisio",
    'description' => "Conditions d'utilisation et de vente de l'appli NaturoVisio pour les naturopathes : essai, abonnement, crédits IA, résiliation, données, responsabilités.",
    'canonical' => siteUrl('/conditions'),
];
require __DIR__ . '/../includes/header.php';
?>
<section>
  <div class="wrap prose">
    <nav class="crumbs" aria-label="Fil d'Ariane"><a href="<?= h(siteUrl('/')) ?>">Accueil</a> › Conditions</nav>
    <h1>Conditions d'utilisation et de vente de l'appli</h1>
    <p>Version du <?= h(date('d/m/Y', strtotime(SITE_JURIDIQUE_MAJ))) ?>.</p>

    <h2>1. Qui sommes-nous, à qui s'adresse l'appli</h2>
    <p>NaturoVisio est édité par <?= h($ed['nom']) ?>, <?= h(mb_strtolower($ed['statut'], 'UTF-8')) ?>, SIRET <?= h($ed['siret']) ?>, <?= h($ed['adresse']) ?>. Contact : <a href="mailto:<?= h(SITE_CONTACT) ?>"><?= h(SITE_CONTACT) ?></a>.</p>
    <p>L'appli est un logiciel en ligne réservé aux professionnels de la naturopathie, pour les besoins de leur activité. En créant un compte, vous déclarez agir en tant que professionnel et acceptez ces conditions, ainsi que le <a href="<?= h(siteUrl('/contrat-donnees')) ?>">contrat sur les données</a>, qui en fait partie.</p>

    <h2>2. Ce que fait l'appli, ce qu'elle ne fait pas</h2>
    <p>Elle vous aide à tenir vos dossiers, mener vos séances au cabinet ou en visio, préparer vos programmes d'hygiène vitale, gérer votre agenda et vos factures. Le contenu de chaque formule est décrit sur la page <a href="<?= h(siteUrl('/praticiens')) ?>#formules">Formules</a>.</p>
    <p>Ce n'est pas un dispositif médical. L'appli, ses alertes et son IA ne posent aucun diagnostic et ne remplacent ni votre jugement, ni un avis médical. Les fiches, les alertes d'interactions et le catalogue de compléments sont des aides qui peuvent être incomplètes : vérifiez avant de conseiller.</p>

    <h2>3. Votre compte</h2>
    <p>Vos informations doivent être exactes. Gardez votre mot de passe pour vous ; la double authentification est proposée et conseillée. Un compte correspond à un praticien. Prévenez-nous vite si vous pensez que quelqu'un d'autre a accédé au vôtre.</p>

    <h2>4. Essai gratuit</h2>
    <p>L'essai donne accès aux fonctions de la formule choisie, pendant la durée affichée à l'inscription, une seule fois par praticien. Si une carte vous est demandée au départ, rien n'est prélevé pendant l'essai et l'abonnement commence à son terme, sauf si vous résiliez avant. Sans carte, l'essai s'arrête de lui-même.</p>

    <h2>5. Prix et paiement</h2>
    <p>Les prix sont ceux affichés au moment de la souscription, en euros. TVA non applicable, article 293 B du CGI. Si l'éditeur devient redevable de la TVA, elle s'ajoute au prix après information.</p>
    <p>L'abonnement, mensuel ou annuel, est payé d'avance par carte, par l'intermédiaire de Stripe. Il se renouvelle à chaque échéance pour la même durée, jusqu'à résiliation. Vos factures d'abonnement sont disponibles dans votre espace.</p>
    <p>En cas de retard de paiement, l'accès peut être limité à la lecture après relance. Des pénalités égales à trois fois le taux d'intérêt légal et une indemnité forfaitaire de recouvrement de 40 € sont dues, comme la loi le prévoit entre professionnels.</p>
    <p>Un changement de prix vous est annoncé par e-mail au moins 30 jours avant. Il s'applique au renouvellement suivant, et vous pouvez résilier avant.</p>

    <h2>6. Crédits IA</h2>
    <p>Les actions d'IA se paient en crédits, au coût affiché avant chaque action. Les crédits de votre formule sont renouvelés chaque mois et ne se reportent pas. Les crédits achetés en plus n'expirent pas tant que votre compte existe ; ils s'utilisent avec un abonnement en cours et ne sont pas remboursés, sauf s'ils deviennent inutilisables de notre fait.</p>

    <h2>7. Résilier</h2>
    <p>Vous résiliez quand vous voulez, depuis la page « Abonnement ». La résiliation prend effet à la fin de la période déjà payée, sans remboursement de celle-ci.</p>
    <p>Ensuite, vos dossiers et vos factures restent consultables et exportables, sans pouvoir être modifiés. Vous pouvez supprimer votre compte à tout moment depuis la page « Sécurité » : cela met fin à l'abonnement tout de suite et efface vos données. Un compte sans abonnement depuis 24 mois peut être supprimé par l'éditeur, après un e-mail de préavis d'au moins 30 jours.</p>

    <h2>8. Vos engagements</h2>
    <ul>
      <li>Exercer dans le respect de la loi : pas de diagnostic médical, pas d'arrêt ni de modification d'un traitement, orientation vers un médecin quand il le faut.</li>
      <li>Informer vos clients et recueillir leur accord avant d'enregistrer leurs données de santé, de transcrire une séance ou d'utiliser l'IA.</li>
      <li>Relire et valider tout ce que l'IA propose avant de l'envoyer. Vous êtes responsable de ce que vous remettez à vos clients.</li>
      <li>Vérifier vos factures et les conserver pendant la durée légale.</li>
      <li>Ne pas détourner l'appli, tenter d'accéder aux données d'autrui, ni la revendre.</li>
    </ul>
    <p>En cas de manquement grave, l'accès peut être suspendu après un avertissement resté sans effet, ou sans délai si la sécurité est en jeu. Vous gardez alors la possibilité de récupérer vos données.</p>

    <h2>9. Votre page publique et les demandes de rendez-vous</h2>
    <p>Vous écrivez votre page et répondez de son contenu (diplômes, tarifs, promesses). Une page trompeuse ou contraire à la loi peut être retirée. L'éditeur met en relation : il n'est pas partie à vos consultations et ne garantit aucun nombre de demandes. Si vous activez la réservation en ligne, vos horaires, vos tarifs et vos règles d'annulation sont ceux que vous indiquez : tenez-les à jour et honorez les rendez-vous pris. La date d'ouverture des demandes de rendez-vous est annoncée sur le site.</p>

    <h2>10. Règlements de vos clients</h2>
    <p>Si vous acceptez la carte, le paiement passe par votre propre compte Stripe, selon les conditions de Stripe. La commission éventuelle de NaturoVisio est affichée sur la page « Paiements » avant que vous l'activiez.</p>

    <h2>11. Disponibilité</h2>
    <p>Nous faisons au mieux pour que l'appli fonctionne en permanence, sans pouvoir le garantir : maintenance, panne d'un prestataire ou de réseau. La visio dépend aussi des connexions de chacun. Une sauvegarde de la base est faite chaque jour d'utilisation ; exportez aussi vos données régulièrement.</p>

    <h2>12. Responsabilité</h2>
    <p>L'éditeur répond des dommages directs causés par sa faute. Sa responsabilité totale, sur douze mois, est limitée aux sommes que vous lui avez versées pendant les douze mois précédents. Cette limite ne s'applique ni en cas de faute lourde ou intentionnelle, ni quand la loi l'interdit, ni aux droits des personnes sur leurs données.</p>

    <h2>13. Propriété</h2>
    <p>L'appli et ses contenus communs (fiches, modèles) appartiennent à l'éditeur ou à leurs auteurs : vous les utilisez dans votre activité, y compris dans les programmes remis à vos clients. Vos dossiers, vos textes, vos produits et vos fiches restent à vous.</p>

    <h2>14. Modification de ces conditions</h2>
    <p>Un changement important vous est annoncé par e-mail au moins 30 jours avant. Si vous ne l'acceptez pas, vous pouvez résilier avant sa date d'effet.</p>

    <h2>15. Droit applicable</h2>
    <p>Ces conditions sont soumises au droit français. En cas de désaccord, écrivez-nous d'abord : nous cherchons une solution amiable. À défaut, le litige est porté devant le tribunal compétent.</p>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
