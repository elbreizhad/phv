<?php
/*
 * Confidentialité du site public : visiteurs, demandes de rendez-vous, candidatures.
 * (L'appli a sa propre page : /confidentialite.)
 * PREMIÈRE VERSION À FAIRE RELIRE PAR UN JURISTE.
 */
$ed = siteEditeur();
$hb = $ed['hebergeur'];
$meta = [
    'title' => 'Confidentialité du site naturovisio.fr | NaturoVisio',
    'description' => "Quelles données le site naturovisio.fr recueille (demandes de rendez-vous, liste d'attente, candidatures, questions), pourquoi, combien de temps, et vos droits.",
    'canonical' => siteUrl('/confidentialite-site'),
];
require __DIR__ . '/../includes/header.php';
?>
<section>
  <div class="wrap prose">
    <nav class="crumbs" aria-label="Fil d'Ariane"><a href="<?= h(siteUrl('/')) ?>">Accueil</a> › Confidentialité du site</nav>
    <h1>Confidentialité du site</h1>
    <p>Version du 24/12/2026. Cette page concerne le site naturovisio.fr. Vous utilisez l'appli, ou votre naturopathe l'utilise pour vous suivre ? Voyez la <a href="<?= h(siteUrl('/confidentialite')) ?>">confidentialité de l'appli</a>.</p>
    <p><strong>Responsable :</strong> <?= h($ed['nom']) ?>, <?= h($ed['adresse']) ?>, éditeur du site. Le naturopathe à qui vous adressez une demande de rendez-vous est à son tour responsable de l'usage qu'il en fait.</p>
    <p><strong>Hébergeur :</strong> les données du site sont enregistrées chez <?= h($hb['nom']) ?>, société établie au Canada, pays qui bénéficie d'une décision d'adéquation de la Commission européenne pour ses organisations commerciales.</p>
    <ul>
      <li><a href="#rendez-vous">Demandes de rendez-vous</a></li>
      <li><a href="#liste-attente">Liste d'attente</a></li>
      <li><a href="#candidatures">Candidatures de naturopathes</a></li>
      <li><a href="#tchat">Bulle « Une question ? »</a></li>
      <li><a href="#cookies">Cookies et services tiers</a></li>
      <li><a href="#droits">Vos droits</a></li>
    </ul>

    <h2 id="rendez-vous">Demandes de rendez-vous</h2>
    <p><strong>Données collectées :</strong> prénom, nom, e-mail, téléphone (facultatif), type de séance, thème général, disponibilités et un court message facultatif. Pour un rendez-vous réservé en ligne : prénom, nom, e-mail, téléphone, séance, lieu et créneau choisis. Le formulaire ne demande aucune donnée de santé détaillée : merci de ne pas en saisir.</p>
    <p><strong>Finalité :</strong> transmettre votre demande au naturopathe choisi pour qu'il vous recontacte et fixe le rendez-vous, ou enregistrer le créneau que vous avez réservé.</p>
    <p><strong>Destinataire :</strong> uniquement le naturopathe que vous avez choisi. Un accusé de réception vous est envoyé par e-mail ; il passe par Brevo (société établie en France) quand ce service d'envoi est activé.</p>
    <p><strong>Base légale :</strong> votre consentement, donné en cochant la case du formulaire.</p>
    <p><strong>Durée de conservation :</strong> 12 mois maximum après la demande si elle n'aboutit pas à un suivi. Un rendez-vous réservé en ligne est ensuite conservé par votre naturopathe avec votre dossier client.</p>
    <p><strong>Sécurité :</strong> l'adresse IP n'est pas conservée en clair (empreinte chiffrée utilisée uniquement contre les envois abusifs).</p>

    <h2 id="liste-attente">Liste d'attente « Me prévenir de l'ouverture »</h2>
    <p><strong>Données collectées :</strong> votre adresse e-mail et le thème qui vous intéresse. Aucune donnée de santé.</p>
    <p><strong>Finalité :</strong> vous envoyer un e-mail à l'ouverture de la prise de rendez-vous en visio. Aucun autre usage, aucune transmission à des tiers ni aux naturopathes.</p>
    <p><strong>Base légale :</strong> votre consentement, donné en cochant la case du formulaire.</p>
    <p><strong>Durée de conservation :</strong> jusqu'à l'envoi de l'e-mail d'ouverture, puis 3 mois au plus ; à tout moment, effacement sur simple demande à <?= h(SITE_CONTACT) ?>.</p>

    <h2 id="candidatures">Candidatures de naturopathes</h2>
    <p><strong>Données collectées :</strong> identité, coordonnées, ville, spécialités, formation, lien vers votre site ou vos réseaux, message.</p>
    <p><strong>Finalité :</strong> étudier votre candidature et vous recontacter. <strong>Destinataire :</strong> l'équipe NaturoVisio uniquement.</p>
    <p><strong>Base légale :</strong> votre consentement. <strong>Durée de conservation :</strong> 12 mois après le dernier échange si la candidature n'aboutit pas. Si nous vous envoyons un lien d'essai de l'appli, votre prénom et votre e-mail sont gardés 12 mois avec ce lien.</p>

    <h2 id="tchat">Bulle « Une question ? »</h2>
    <p><strong>Données collectées :</strong> votre prénom, votre e-mail ou votre téléphone, vos messages, la page d'où vous écrivez. Merci de ne pas y détailler votre santé : pour un conseil personnalisé, consultez un naturopathe ou votre médecin.</p>
    <p><strong>Finalité :</strong> répondre à votre question, dans la bulle ou par e-mail. <strong>Destinataire :</strong> l'équipe NaturoVisio uniquement.</p>
    <p><strong>Prestataire :</strong> pour vous répondre vite, l'équipe est prévenue par la messagerie Telegram, qui reçoit votre prénom et le texte de vos messages, jamais votre e-mail ni votre téléphone.</p>
    <p><strong>Assistant IA :</strong> quand il est activé, un assistant IA répond tout de suite dans la bulle (il est signalé « Assistant IA »). Pour cela, votre prénom et le texte de la discussion sont transmis à Anthropic (modèle Claude, société établie aux États-Unis), jamais votre e-mail ni votre téléphone. Selon ses conditions commerciales, Anthropic n'utilise pas les données reçues par son API pour entraîner ses modèles. L'assistant ne donne pas de conseil de santé personnalisé et peut se tromper : l'équipe lit chaque discussion et peut reprendre la main.</p>
    <p><strong>Base légale :</strong> votre consentement, donné en cochant la case. <strong>Durée de conservation :</strong> 6 mois après le dernier message, puis effacement automatique.</p>

    <h2 id="cookies">Cookies et services tiers</h2>
    <p><strong>Cookies :</strong> des cookies techniques seulement : la session, nécessaire à la sécurité des formulaires, et, si vous écrivez dans la bulle, un cookie qui relie votre navigateur à votre discussion (30 jours). Aucun cookie publicitaire ni de mesure d'audience.</p>
    <p><strong>Services tiers :</strong> Brevo pour l'envoi des e-mails (nom, adresse et contenu du message), s'il est activé ; Telegram et, si l'assistant est activé, Anthropic, pour la bulle « Une question ? » (voir ci-dessus). Les polices de caractères et les images sont servies par le site lui-même.</p>

    <h2 id="droits">Vos droits</h2>
    <p>Vous pouvez demander à voir vos données, les corriger, en recevoir une copie, les faire effacer, limiter leur usage, vous y opposer ou retirer votre accord à tout moment. Écrivez à <a href="mailto:<?= h(SITE_CONTACT) ?>"><?= h(SITE_CONTACT) ?></a>. Vous pouvez aussi saisir la CNIL (cnil.fr).</p>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
