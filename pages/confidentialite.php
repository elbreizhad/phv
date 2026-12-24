<?php
/*
 * Confidentialité de l'appli : clients des naturopathes, puis praticiens.
 * (Le site public a sa propre page : /confidentialite-site.)
 * PREMIÈRE VERSION À FAIRE RELIRE PAR UN JURISTE avant l'ouverture des inscriptions.
 */
$ed = siteEditeur();
$meta = [
    'title' => "Confidentialité de l'appli : vos données | NaturoVisio",
    'description' => "Quelles données l'appli NaturoVisio enregistre, qui y a accès, combien de temps, et comment exercer vos droits : clients des naturopathes et praticiens.",
    'canonical' => siteUrl('/confidentialite'),
];
require __DIR__ . '/../includes/header.php';
?>
<section>
  <div class="wrap prose">
    <nav class="crumbs" aria-label="Fil d'Ariane"><a href="<?= h(siteUrl('/')) ?>">Accueil</a> › Confidentialité de l'appli</nav>
    <h1>Confidentialité de l'appli</h1>
    <p>Version du <?= h(date('d/m/Y', strtotime(SITE_JURIDIQUE_MAJ))) ?>. Cette page concerne l'appli NaturoVisio. Pour le site naturovisio.fr (demandes de rendez-vous, liste d'attente, bulle « Une question ? »), voyez la <a href="<?= h(siteUrl('/confidentialite-site')) ?>">confidentialité du site</a>.</p>
    <ul>
      <li><a href="#clients">Votre naturopathe utilise NaturoVisio</a></li>
      <li><a href="#praticiens">Vous êtes naturopathe</a></li>
    </ul>

    <h2 id="clients">Votre naturopathe utilise NaturoVisio</h2>
    <p><strong>Qui est responsable de vos données ?</strong> Votre naturopathe : c'est lui ou elle qui décide de ce qui est noté dans votre dossier et pourquoi. NaturoVisio fournit l'outil et n'agit que sur ses instructions.</p>
    <p><strong>Quelles données ?</strong> Votre identité et vos coordonnées, ce que vous confiez en séance ou dans les questionnaires (habitudes de vie, santé, traitements), votre programme, vos rendez-vous, vos factures et règlements.</p>
    <p><strong>Pour quoi faire ?</strong> Préparer et suivre votre accompagnement, vous envoyer vos rappels et votre programme, établir vos factures. Vos données ne sont ni vendues, ni utilisées pour de la publicité.</p>
    <p><strong>Sur quelle base ?</strong> Votre consentement pour vos données de santé, que vous pouvez retirer à tout moment auprès de votre naturopathe ; la loi pour les factures.</p>

    <h3>La visio</h3>
    <p>L'image et le son passent d'un appareil à l'autre. Si une liaison directe est impossible, ils peuvent transiter, chiffrés, par un serveur relais. Ils ne sont pas enregistrés. Pour relier les deux appareils, leurs adresses IP sont transmises à un serveur technique de Cloudflare ou de Google, et ce relais, s'il sert, est celui de Cloudflare (sociétés américaines).</p>

    <h3>La transcription et l'IA, seulement avec votre accord</h3>
    <ul>
      <li><strong>Transcription :</strong> si vous l'acceptez, les paroles sont converties en texte par Mistral AI (société française) ou par la reconnaissance vocale du navigateur (Apple ou Google, selon l'appareil). NaturoVisio ne garde pas l'audio : seul le texte rejoint votre dossier.</li>
      <li><strong>Aide à la rédaction :</strong> si vous l'acceptez, les notes peuvent être traitées par l'IA d'Anthropic (société américaine) pour proposer un brouillon à votre naturopathe. Votre nom et vos coordonnées sont retirés avant l'envoi. Le reste du texte peut contenir des informations de santé.</li>
      <li>Votre naturopathe relit et valide tout. L'IA ne prend aucune décision vous concernant.</li>
      <li>Vous pouvez refuser : la séance se déroule normalement, sans transcription ni IA.</li>
    </ul>

    <h3>Qui peut les voir ?</h3>
    <p>Votre naturopathe. Les autres praticiens n'y ont pas accès. L'éditeur n'y accède que si c'est nécessaire à l'assistance ou à la sécurité. Les prestataires qui font fonctionner l'appli sont listés dans le <a href="<?= h(siteUrl('/contrat-donnees')) ?>#prestataires">contrat sur les données</a>.</p>

    <h3>Combien de temps ?</h3>
    <p>Le temps décidé par votre naturopathe, qui peut effacer votre dossier à tout moment. Les factures sont conservées 10 ans, comme la loi l'impose. Les sauvegardes du serveur sont remplacées au fil des jours.</p>

    <h3>Vos droits</h3>
    <p>Vous pouvez demander à voir vos données, les corriger, en recevoir une copie, les faire effacer, limiter leur usage ou retirer votre accord. Adressez-vous à <strong>votre naturopathe</strong> : l'appli lui permet de le faire. Si vous n'obtenez pas de réponse, écrivez-nous à <a href="mailto:<?= h(SITE_CONTACT) ?>"><?= h(SITE_CONTACT) ?></a> : nous lui transmettrons. Vous pouvez aussi saisir la CNIL (<a href="https://www.cnil.fr" rel="noopener">cnil.fr</a>).</p>

    <h2 id="praticiens">Vous êtes naturopathe</h2>
    <p><strong>Responsable :</strong> <?= h($ed['nom']) ?>, <?= h($ed['adresse']) ?>, pour les données de votre compte. Pour les dossiers de vos clients, c'est vous le responsable et nous votre sous-traitant : voyez le <a href="<?= h(siteUrl('/contrat-donnees')) ?>">contrat sur les données</a>.</p>
    <p><strong>Données de votre compte :</strong> identité, coordonnées, identifiant, mot de passe (sous forme illisible), cabinet, formule, dates d'abonnement, usage des crédits IA, échanges avec l'assistance. Votre numéro de carte est saisi chez Stripe : nous ne le voyons pas.</p>
    <p><strong>Pour quoi faire, sur quelle base :</strong> fournir l'appli et facturer (contrat), vous envoyer les messages liés à votre compte (contrat), protéger les accès (intérêt légitime), tenir notre comptabilité (obligation légale).</p>
    <p><strong>Durée :</strong> tant que votre compte existe. Vous pouvez le supprimer depuis la page « Sécurité » : tout est effacé, sauf nos propres factures d'abonnement (10 ans). Les tentatives de connexion sont gardées un jour ou deux.</p>
    <p><strong>Bulle d'aide de l'appli :</strong> vos questions sont lues par l'équipe, prévenue par la messagerie Telegram, et l'assistant IA d'Anthropic peut y répondre. N'y écrivez jamais le nom ni la santé d'un client.</p>
    <p><strong>Cookies :</strong> uniquement ceux qui servent à vous connecter et à relier vos échanges d'aide. Pendant une séance, une copie de secours de vos notes peut rester sur votre appareil jusqu'à leur enregistrement : protégez-le par un code.</p>
    <p><strong>Vos droits :</strong> accès, rectification, effacement, limitation, opposition, portabilité. Écrivez à <a href="mailto:<?= h(SITE_CONTACT) ?>"><?= h(SITE_CONTACT) ?></a>, ou saisissez la CNIL.</p>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
