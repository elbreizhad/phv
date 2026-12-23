<?php
$meta = [
    'title' => 'Mentions légales et confidentialité du site | NaturoVisio',
    'description' => 'Mentions légales du site NaturoVisio et politique de confidentialité (demandes de rendez-vous, liste d\'attente, candidatures).',
    'canonical' => siteUrl('/mentions-legales'),
];
require __DIR__ . '/../includes/header.php';
?>
<section>
  <div class="wrap prose">
    <h1>Mentions légales</h1>
    <h2>Éditeur</h2>
    <?php $ed = siteEditeur(); $hb = $ed['hebergeur']; ?>
    <p>Le site NaturoVisio est édité par <strong><?= h($ed['nom']) ?></strong> (<a href="<?= h($ed['site']) ?>" rel="noopener"><?= h(preg_replace('#^https?://#', '', $ed['site'])) ?></a>), <?= h($ed['role']) ?>.</p>
    <ul>
      <li>Statut juridique : <?= h($ed['statut']) ?></li>
      <li>Adresse : <?= h($ed['adresse']) ?></li>
      <li>SIRET : <?= h($ed['siret']) ?></li>
      <li>TVA : <?= h($ed['tva']) ?></li>
      <li>Directeur de la publication : <?= h($ed['directeur']) ?></li>
      <li>Contact : <a href="mailto:<?= h(SITE_CONTACT) ?>"><?= h(SITE_CONTACT) ?></a></li>
    </ul>
    <h2>Contenus</h2>
    <p>Les réponses publiées sur ce site sont rédigées par <?= h(SITE_AUTEUR) ?>. Notre façon de travailler est décrite sur la page <a href="<?= h(siteUrl('/a-propos')) ?>">Qui sommes-nous</a>.</p>
    <h2>Hébergement</h2>
    <p><?= h($hb['nom']) ?>, <?= h($hb['adresse']) ?> (<a href="<?= h($hb['site']) ?>" rel="noopener"><?= h(preg_replace('#^https?://#', '', $hb['site'])) ?></a>)</p>
    <h2>Nature des informations</h2>
    <p>Les contenus de ce site sont fournis à titre informatif et éducatif. La naturopathie est une approche d'hygiène de vie complémentaire : elle ne pose pas de diagnostic, ne prescrit pas de traitement et ne se substitue pas à un avis médical. Chaque naturopathe présent sur la plateforme exerce en indépendant et reste responsable de ses consultations.</p>

    <p>Cette partie concerne le site naturovisio.fr. Pour l'appli utilisée par les naturopathes et leurs clients, voyez la page <a href="<?= h(siteUrl('/confidentialite')) ?>">Confidentialité</a>.</p>
    <h2 id="confidentialite">Confidentialité des demandes de rendez-vous</h2>
    <p><strong>Données collectées :</strong> prénom, nom, e-mail, téléphone (facultatif), type de séance, thème général, disponibilités et un court message facultatif. Pour un rendez-vous réservé en ligne : prénom, nom, e-mail, téléphone, séance, lieu et créneau choisis. Le formulaire ne demande aucune donnée de santé détaillée : merci de ne pas en saisir.</p>
    <p><strong>Finalité :</strong> transmettre votre demande au naturopathe choisi pour qu'il vous recontacte et fixe le rendez-vous, ou enregistrer le créneau que vous avez réservé.</p>
    <p><strong>Destinataire :</strong> uniquement le naturopathe que vous avez choisi. Un accusé de réception vous est envoyé par e-mail.</p>
    <p><strong>Base légale :</strong> votre consentement, donné en cochant la case du formulaire.</p>
    <p><strong>Durée de conservation :</strong> 12 mois maximum après la demande si elle n'aboutit pas à un suivi. Un rendez-vous réservé en ligne est ensuite conservé par votre naturopathe avec votre dossier client.</p>
    <p><strong>Sécurité :</strong> l'adresse IP n'est pas conservée en clair (empreinte chiffrée utilisée uniquement contre les envois abusifs).</p>
    <p><strong>Vos droits :</strong> accès, rectification, effacement, opposition. Écrivez à <?= h(SITE_CONTACT) ?>. Vous pouvez aussi saisir la CNIL (cnil.fr).</p>

    <h2 id="liste-attente">Liste d'attente « Me prévenir de l'ouverture »</h2>
    <p><strong>Données collectées :</strong> votre adresse e-mail et le thème qui vous intéresse. Aucune donnée de santé.</p>
    <p><strong>Finalité :</strong> vous envoyer un e-mail à l'ouverture de la prise de rendez-vous en visio. Aucun autre usage, aucune transmission à des tiers ni aux naturopathes.</p>
    <p><strong>Base légale :</strong> votre consentement, donné en cochant la case du formulaire.</p>
    <p><strong>Durée de conservation :</strong> jusqu'à l'envoi de l'e-mail d'ouverture, puis 3 mois au plus ; à tout moment, effacement sur simple demande à <?= h(SITE_CONTACT) ?>.</p>

    <h2 id="candidatures">Candidatures de naturopathes</h2>
    <p><strong>Données collectées :</strong> identité, coordonnées, ville, spécialités, formation, lien vers votre site ou vos réseaux, message.</p>
    <p><strong>Finalité :</strong> étudier votre candidature et vous recontacter. <strong>Destinataire :</strong> l'équipe NaturoVisio uniquement.</p>
    <p><strong>Base légale :</strong> votre consentement. <strong>Durée de conservation :</strong> 12 mois après le dernier échange si la candidature n'aboutit pas.</p>

    <h2 id="tchat">Bulle « Une question ? »</h2>
    <p><strong>Données collectées :</strong> votre prénom, votre e-mail ou votre téléphone, vos messages, la page d'où vous écrivez. Merci de ne pas y détailler votre santé : pour un conseil personnalisé, consultez un naturopathe ou votre médecin.</p>
    <p><strong>Finalité :</strong> répondre à votre question, dans la bulle ou par e-mail. <strong>Destinataire :</strong> l'équipe NaturoVisio uniquement.</p>
    <p><strong>Prestataire :</strong> pour vous répondre vite, l'équipe est prévenue par la messagerie Telegram, qui reçoit votre prénom et le texte de vos messages, jamais votre e-mail ni votre téléphone.</p>
    <p><strong>Assistant IA :</strong> quand il est activé, un assistant IA répond tout de suite dans la bulle (il est signalé « Assistant IA »). Pour cela, votre prénom et le texte de la discussion sont transmis à Anthropic (modèle Claude, société établie aux États-Unis), jamais votre e-mail ni votre téléphone. Selon ses conditions commerciales, Anthropic n'utilise pas les données reçues par son API pour entraîner ses modèles. L'assistant ne donne pas de conseil de santé personnalisé et peut se tromper : l'équipe lit chaque discussion et peut reprendre la main.</p>
    <p><strong>Base légale :</strong> votre consentement, donné en cochant la case. <strong>Durée de conservation :</strong> 6 mois après le dernier message, puis effacement automatique.</p>

    <p><strong>Cookies :</strong> des cookies techniques seulement : la session, nécessaire à la sécurité des formulaires, et, si vous écrivez dans la bulle, un cookie qui relie votre navigateur à votre discussion (30 jours). Aucun cookie publicitaire ni de mesure d'audience.</p>
    <p><strong>Services tiers :</strong> Telegram et, si l'assistant est activé, Anthropic, pour la bulle « Une question ? » (voir ci-dessus). Les polices de caractères et les images sont servies par le site lui-même.</p>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
