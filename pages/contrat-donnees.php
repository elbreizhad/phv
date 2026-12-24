<?php
/*
 * Contrat de sous-traitance (article 28 du RGPD) entre le praticien et l'éditeur.
 * PREMIÈRE VERSION À FAIRE RELIRE PAR UN JURISTE avant l'ouverture des inscriptions.
 * La liste des prestataires doit rester exacte : la mettre à jour à chaque changement.
 */
$ed = siteEditeur();
$hb = $ed['hebergeur'];
$meta = [
    'title' => 'Contrat sur les données des clients (RGPD, article 28) | NaturoVisio',
    'description' => "Contrat de sous-traitance RGPD entre le naturopathe et NaturoVisio : instructions, sécurité, prestataires, violations de données, restitution et effacement.",
    'canonical' => siteUrl('/contrat-donnees'),
];
require __DIR__ . '/../includes/header.php';
?>
<section>
  <div class="wrap prose">
    <nav class="crumbs" aria-label="Fil d'Ariane"><a href="<?= h(siteUrl('/')) ?>">Accueil</a> › Contrat sur les données</nav>
    <h1>Contrat sur les données de vos clients</h1>
    <p>Version du <?= h(date('d/m/Y', strtotime(SITE_JURIDIQUE_MAJ))) ?>. Ce contrat de sous-traitance est demandé par l'article 28 du RGPD. Il lie le praticien qui crée un compte (« vous », responsable de traitement) et <?= h($ed['nom']) ?>, SIRET <?= h($ed['siret']) ?>, éditeur de NaturoVisio (« nous », sous-traitant). Il s'applique tant que nous détenons les données de vos clients.</p>

    <h2>1. Ce que nous traitons pour vous</h2>
    <ul>
      <li><strong>Objet et but :</strong> héberger et faire fonctionner votre outil de travail (dossiers, séances, programmes, questionnaires, rendez-vous, factures, messages à vos clients), avec l'aide de l'IA si vous l'utilisez.</li>
      <li><strong>Opérations :</strong> enregistrement, conservation, consultation, mise en forme, envoi à vos clients, transcription, analyse par IA, export, effacement.</li>
      <li><strong>Personnes :</strong> vos clients et les personnes qui demandent un rendez-vous.</li>
      <li><strong>Données :</strong> identité, coordonnées, mode de vie, <strong>données de santé</strong>, rendez-vous, factures et règlements.</li>
      <li><strong>Durée :</strong> celle de votre compte.</li>
    </ul>

    <h2>2. Nos engagements</h2>
    <ul>
      <li><strong>Vos instructions :</strong> nous ne traitons ces données que pour vous fournir l'appli, selon vos réglages et vos demandes écrites, y compris pour les transferts hors de l'Union européenne, sauf obligation légale dont nous vous informons. Nous vous prévenons si une instruction nous paraît contraire à la loi. Nous ne les utilisons ni pour notre compte, ni pour entraîner une IA.</li>
      <li><strong>Confidentialité :</strong> les personnes autorisées à y accéder y sont tenues, et n'y accèdent que pour l'assistance ou la sécurité.</li>
      <li><strong>Sécurité :</strong> les mesures de l'article 4.</li>
      <li><strong>Droits des personnes :</strong> l'appli vous permet de consulter, corriger, exporter et effacer un dossier. Si une personne nous écrit directement, nous vous transmettons sa demande.</li>
      <li><strong>Aide :</strong> nous vous aidons, avec les informations dont nous disposons, pour la sécurité, une analyse d'impact ou un échange avec la CNIL.</li>
      <li><strong>Violation de données :</strong> nous vous prévenons par e-mail dès que possible, au plus tard 48 heures après en avoir eu connaissance, avec ce que nous savons (nature, personnes touchées, conséquences, mesures prises), pour que vous puissiez respecter votre délai de 72 heures.</li>
      <li><strong>Fin du contrat :</strong> à votre choix, vous exportez vos données puis les supprimez avec votre compte. Les sauvegardes du serveur sont remplacées au fil des jours.</li>
      <li><strong>Preuves :</strong> nous mettons à votre disposition les informations qui montrent le respect de ces obligations, et permettons un audit raisonnable, demandé 30 jours à l'avance.</li>
    </ul>

    <h2>3. Vos engagements</h2>
    <ul>
      <li>Informer vos clients et recueillir leur accord explicite pour leurs données de santé, puis pour la transcription et l'IA. L'appli propose le texte à lire et garde la date de l'accord.</li>
      <li>N'enregistrer que ce qui est utile à l'accompagnement, et effacer les dossiers qui ne servent plus.</li>
      <li>Ne pas écrire dans le corps des notes d'information qui identifie la personne si vous utilisez l'IA (adresse, employeur, nom d'un proche) : seuls le nom et les coordonnées de la fiche sont retirés automatiquement.</li>
      <li>Protéger vos appareils et vos accès. Tenir votre propre registre des traitements.</li>
    </ul>

    <h2 id="securite">4. Mesures de sécurité</h2>
    <ul>
      <li>Échanges chiffrés (HTTPS) ; visio chiffrée d'un appareil à l'autre.</li>
      <li>Mots de passe illisibles, connexion bloquée après plusieurs échecs, double authentification proposée.</li>
      <li>Séparation des dossiers : chaque praticien ne voit que les siens, ce qui est vérifié par des tests automatiques.</li>
      <li>Sauvegarde de la base chaque jour d'utilisation, hors d'accès public.</li>
      <li>Nom et coordonnées retirés des textes avant l'envoi à l'IA ; audio non conservé par l'appli.</li>
      <li>Liens envoyés aux clients : longs et imprévisibles ; le partage d'un programme se retire à tout moment.</li>
    </ul>
    <p><strong>Hébergement de données de santé :</strong> à la date de cette version, NaturoVisio ne revendique pas de certification « Hébergeur de données de santé » (HDS).</p>

    <h2 id="prestataires">5. Prestataires</h2>
    <p>Vous nous autorisez à faire appel aux prestataires suivants, tenus à des obligations de protection équivalentes. Nous vous annonçons tout ajout ou remplacement par e-mail au moins 30 jours avant : si vous vous y opposez, vous pouvez résilier. Nous restons responsables envers vous de leur travail.</p>
    <div class="table-scroll" tabindex="0" role="region" aria-label="Prestataires de l'appli" style="margin-bottom:1.4rem">
      <table class="compare">
        <caption>Prestataires de l'appli</caption>
        <thead><tr><th scope="col">Prestataire</th><th scope="col">Rôle</th><th scope="col">Ce qu'il reçoit</th><th scope="col">Établi en</th></tr></thead>
        <tbody>
          <tr><th scope="row"><?= h($hb['nom']) ?></th><td>Hébergement de l'appli et de la base</td><td>Toutes les données de l'appli</td><td>Canada</td></tr>
          <tr><th scope="row">Mistral AI</th><td>Transcription, si elle est activée</td><td>L'audio des passages parlés</td><td>France</td></tr>
          <tr><th scope="row">Anthropic</th><td>Aide à la rédaction par IA, si vous l'utilisez</td><td>Notes et profil, sans nom ni coordonnées ; documents que vous importez</td><td>États-Unis</td></tr>
          <tr><th scope="row">Brevo</th><td>Envoi des e-mails, si ce service est activé</td><td>Nom, e-mail et contenu du message</td><td>France</td></tr>
          <tr><th scope="row">Stripe</th><td>Règlement par carte, si vous le proposez</td><td>Montant, e-mail, moyen de paiement</td><td>Irlande et États-Unis</td></tr>
          <tr><th scope="row">Cloudflare (relais de la visio)</th><td>Mise en relation des deux appareils et, si la liaison directe échoue, passage de l'image et du son, quand ce relais est activé</td><td>Adresses IP et durée ; image et son chiffrés, qu'il ne peut pas lire</td><td>États-Unis</td></tr>
          <tr><th scope="row">Google (serveur STUN)</th><td>Mise en relation des deux appareils au début d'une visio, sans le relais Cloudflare</td><td>Adresses IP, ni image ni son</td><td>États-Unis</td></tr>
        </tbody>
      </table>
    </div>
    <p><strong>Hors de l'Union européenne :</strong> le Canada bénéficie d'une décision d'adéquation de la Commission européenne pour ses organisations commerciales. Les transferts vers les États-Unis s'appuient sur les clauses contractuelles types de la Commission ou sur le cadre de protection des données UE–États-Unis, selon le prestataire.</p>
    <p>Selon ses conditions commerciales, Anthropic n'utilise pas les textes reçus par son API pour entraîner ses modèles et ne les garde que pour une durée limitée.</p>
    <p>La reconnaissance vocale du navigateur, si vous l'utilisez à la place de Mistral, dépend d'Apple ou de Google : c'est un service de votre appareil, soumis à leurs conditions.</p>

    <h2>6. Contact</h2>
    <p>Pour toute question sur les données : <a href="mailto:<?= h(SITE_CONTACT) ?>"><?= h(SITE_CONTACT) ?></a>. Pour le reste, les <a href="<?= h(siteUrl('/conditions')) ?>">conditions d'utilisation et de vente</a> s'appliquent ; ce contrat l'emporte sur elles pour ce qui touche aux données.</p>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
