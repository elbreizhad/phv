<?php
$meta = [
    'title' => 'Mentions légales et confidentialité | NaturoVisio',
    'description' => 'Mentions légales du site NaturoVisio et politique de confidentialité des demandes de rendez-vous.',
    'canonical' => siteUrl('/mentions-legales'),
];
require __DIR__ . '/../includes/header.php';
?>
<section>
  <div class="wrap prose">
    <h1>Mentions légales</h1>
    <h2>Éditeur</h2>
    <p><?= h(SITE_EDITEUR) ?><br>Contact : <?= h(SITE_CONTACT) ?></p>
    <h2>Hébergement</h2>
    <p><?= h(SITE_HEBERGEUR) ?></p>
    <h2>Nature des informations</h2>
    <p>Les contenus de ce site sont fournis à titre informatif et éducatif. La naturopathie est une approche d'hygiène de vie complémentaire : elle ne pose pas de diagnostic, ne prescrit pas de traitement et ne se substitue pas à un avis médical. Chaque naturopathe présent sur la plateforme exerce en indépendant et reste responsable de ses consultations.</p>

    <h2 id="confidentialite">Confidentialité des demandes de rendez-vous</h2>
    <p><strong>Données collectées :</strong> prénom, nom, e-mail, téléphone (facultatif), type de séance, thème général, disponibilités et un court message facultatif. Le formulaire ne demande aucune donnée de santé détaillée : merci de ne pas en saisir.</p>
    <p><strong>Finalité :</strong> transmettre votre demande au naturopathe choisi pour qu'il vous recontacte et fixe le rendez-vous.</p>
    <p><strong>Destinataire :</strong> uniquement le naturopathe que vous avez choisi.</p>
    <p><strong>Base légale :</strong> votre consentement, donné en cochant la case du formulaire.</p>
    <p><strong>Durée de conservation :</strong> 12 mois maximum après la demande si elle n'aboutit pas à un suivi.</p>
    <p><strong>Sécurité :</strong> l'adresse IP n'est pas conservée en clair (empreinte chiffrée utilisée uniquement contre les envois abusifs).</p>
    <p><strong>Vos droits :</strong> accès, rectification, effacement, opposition. Écrivez à <?= h(SITE_CONTACT) ?>. Vous pouvez aussi saisir la CNIL (cnil.fr).</p>
    <p><strong>Cookies :</strong> un seul cookie technique de session, nécessaire à la sécurité du formulaire. Aucun cookie publicitaire ni de mesure d'audience.</p>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
