<?php
/**
 * Invitation « naturopathe fondateur » : page à envoyer directement aux
 * naturopathes approchés (non référencée, absente du plan du site).
 * Les candidatures arrivent dans l'appli : Administration > Site public.
 */
$etat = '';
$erreur = '';
$v = ['prenom' => '', 'nom' => '', 'email' => '', 'telephone' => '', 'ville' => '', 'formation' => '', 'lien' => '', 'message' => ''];
$specChoisies = [];
$specialites = ['generaliste' => ['label' => 'Généraliste, un peu de tout']] + array_diff_key(siteCategories(), ['naturo' => 1]);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $clean = fn(string $k, int $max) => mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($_POST[$k] ?? ''))), 0, $max, 'UTF-8');
    foreach (['prenom' => 100, 'nom' => 100, 'email' => 255, 'telephone' => 30, 'ville' => 100, 'formation' => 255, 'lien' => 255] as $k => $max) {
        $v[$k] = $clean($k, $max);
    }
    $v['message'] = mb_substr(trim((string) ($_POST['message'] ?? '')), 0, 1000, 'UTF-8');
    $specChoisies = array_values(array_intersect(array_keys($specialites), (array) ($_POST['specialites'] ?? [])));

    if (($_POST['site_web'] ?? '') !== '') {
        $etat = 'ok'; // robot : réponse normale, rien d'enregistré
    } elseif (!formJetonValide((string) ($_POST['jeton'] ?? ''))) {
        $erreur = 'La page était ouverte depuis trop longtemps : votre candidature n\'est pas encore partie. Votre saisie est gardée, cochez la case de consentement et envoyez de nouveau.';
    } elseif ($v['prenom'] === '' || $v['nom'] === '' || !filter_var($v['email'], FILTER_VALIDATE_EMAIL) || empty($_POST['ok_rgpd'])) {
        $erreur = 'Merci d\'indiquer vos prénom, nom, une adresse e-mail valide, et de cocher la case de consentement.';
    } else {
        try {
            $ip = ipHash();
            $n = db()->prepare('SELECT COUNT(*) FROM candidatures_fondateurs WHERE ip_hash = ? AND created_at > (NOW() - INTERVAL 1 HOUR)');
            $n->execute([$ip]);
            if ((int) $n->fetchColumn() < 5) {
                db()->prepare('INSERT INTO candidatures_fondateurs (prenom, nom, email, telephone, ville, specialites, formation, lien, message, ip_hash)
                               VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$v['prenom'], $v['nom'], $v['email'], $v['telephone'] ?: null, $v['ville'] ?: null,
                               implode(',', $specChoisies) ?: null, $v['formation'] ?: null, $v['lien'] ?: null, $v['message'] ?: null, $ip]);
                // Prévenir l'équipe : sans les coordonnées, à consulter dans l'appli.
                if (defined('SITE_CONTACT') && filter_var(SITE_CONTACT, FILTER_VALIDATE_EMAIL)) {
                    @mail(SITE_CONTACT, '=?UTF-8?B?' . base64_encode('Nouvelle candidature naturopathe fondateur') . '?=',
                        "Une nouvelle candidature est arrivée.\n\nÀ consulter dans l'appli : Administration > Site public\n"
                        . SITE_APP_URL . "/index.php?page=admin-site\n\n-- \nNaturoVisio",
                        "From: " . SITE_MAIL_FROM . "\r\nContent-Type: text/plain; charset=UTF-8");
                }
            }
            $etat = 'ok';
        } catch (Throwable $e) {
            error_log('Candidature fondateur : ' . $e->getMessage());
            $erreur = 'L\'envoi n\'a pas abouti. Merci de réessayer, ou d\'écrire à ' . (defined('SITE_CONTACT') ? SITE_CONTACT : 'contact@naturovisio.fr') . '.';
        }
    }
}

$meta = [
    'title' => 'Devenir naturopathe fondateur ou fondatrice | NaturoVisio',
    'description' => 'Rejoignez les 10 naturopathes fondateurs et fondatrices de NaturoVisio : appli offerte jusqu\'après l\'ouverture, tarif fondateur garanti, articles signés et fiche mise en avant.',
    'canonical' => siteUrl('/fondateurs'),
    'noindex' => true,
];
require __DIR__ . '/../includes/header.php';
?>
<section class="fd-hero">
  <div class="wrap fd-hero-in">
    <div>
      <span class="fd-tag">Invitation · 10 places</span>
      <h1>Devenez naturopathe fondateur ou fondatrice de NaturoVisio</h1>
      <p class="fd-lead">Des personnes cherchent un naturopathe, NaturoVisio fait le lien. Au cabinet comme en visio, l'appli prend les notes de séance pour vous et prépare le programme. Nous ouvrons avec un petit groupe de 10 naturopathes, femmes et hommes, qui construisent le site avec nous et en profitent en premier.</p>
      <p class="fd-cta"><a class="btn fd-btn" href="#candidature">Je candidate</a><a class="fd-link" href="#demo">▶ Voir la démo</a><a class="fd-link" href="#fonctions">Les fonctions</a><a class="fd-link" href="#echange">Voir l'offre</a><a class="fd-link" href="#faq">Questions</a></p>
    </div>
    <ul class="fd-keys">
      <li><b>0 €</b><span>jusqu'à l'ouverture des rendez-vous, puis encore 3 mois</span></li>
      <li><b>À vie</b><span>un tarif fondateur réduit, tant que vous restez abonné(e)</span></li>
      <li><b>Avec vous</b><span>l'appli évolue avec vos retours, en lien direct avec l'équipe</span></li>
      <li><b>Votre nom</b><span>sur les articles que vous relisez, avec un lien vers votre fiche</span></li>
    </ul>
  </div>
</section>

<section class="fd-plain fd-video-band" id="demo">
  <div class="wrap">
    <h2 class="fd-h2">L'appli en 2 minutes</h2>
    <p class="fd-sub">De la demande de rendez-vous au programme d'hygiène vitale : une séance au cabinet transcrite par Mistral, le constructeur de PHV et la bibliothèque avec son assistant IA. En visio, c'est le même écran.</p>
    <figure class="fd-video">
      <video controls playsinline preload="none" width="1280" height="720" poster="/assets/video/naturovisio-demo.jpg">
        <source src="/assets/video/naturovisio-demo.mp4" type="video/mp4">
        <a href="/assets/video/naturovisio-demo.mp4">Voir la vidéo de démonstration</a>
      </video>
      <figcaption>Démonstration : personnes et données fictives.</figcaption>
    </figure>
  </div>
</section>

<section class="fd-band" id="echange">
  <div class="wrap">
    <h2 class="fd-h2">Un échange simple</h2>
    <p class="fd-sub">Vous nous aidez à rendre le site crédible ; le site vous amène des clients.</p>
    <div class="fd-deal">
      <div class="fd-card">
        <h3>Vous apportez</h3>
        <ol>
          <li><strong>Quelques relectures</strong> (environ 5 à 10 articles), sur les thèmes que vous connaissez le mieux.</li>
          <li><strong>Une fiche soignée</strong> : présentation, approche, formation.</li>
          <li><strong>Un lien vers votre fiche</strong> depuis votre site ou vos réseaux, et le partage des articles relus.</li>
        </ol>
      </div>
      <div class="fd-card fd-card-get">
        <h3>Vous recevez</h3>
        <ol>
          <li><strong>L'appli offerte</strong> jusqu'à l'ouverture des rendez-vous, puis encore 3 mois : rien à payer tant que le site ne vous envoie pas de clients.</li>
          <li><strong>Un tarif fondateur réduit</strong> sur la formule Pro (fiche publique et demandes de rendez-vous), garanti à vie.</li>
          <li><strong>« Relu par » votre nom</strong> sur les articles, avec un lien vers votre fiche.</li>
          <li><strong>Une fiche mise en avant</strong> dès l'ouverture, sur les thèmes que vous accompagnez.</li>
        </ol>
      </div>
    </div>
  </div>
</section>

<section class="fd-plain">
  <div class="wrap">
    <h2 class="fd-h2">Comment ça se passe</h2>
    <ol class="fd-steps">
      <li><b>Vous candidatez</b><span>Le formulaire en bas de page, en deux minutes.</span></li>
      <li><b>On fait connaissance</b><span>Un échange rapide pour vous présenter l'appli et l'offre.</span></li>
      <li><b>Vous démarrez</b><span>Accès offert, fiche à compléter, premières relectures.</span></li>
      <li><b>Ouverture</b><span>Les rendez-vous s'ouvrent, votre fiche est mise en avant.</span></li>
    </ol>
  </div>
</section>

<?php
// Icônes (traits 24×24, couleur héritée)
$ico = [
    'temps'    => '<circle cx="12" cy="13" r="8"/><path d="M12 9v4l2.5 2.5M9 2h6"/>',
    'clientes' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.6-3.6 3.3-6 6.5-6s5.9 2.4 6.5 6"/><circle cx="17" cy="9" r="2.5"/><path d="M16.5 14c2.6.2 4.4 2.2 5 5"/>',
    'serenite' => '<path d="M12 3l8 3v6c0 4.6-3.4 8-8 9-4.6-1-8-4.4-8-9V6z"/><path d="M8.5 12l2.5 2.5 4.5-5"/>',
    'pro'      => '<path d="M12 3l2.6 5.4 5.9.8-4.3 4.1 1 5.8L12 16.4 6.8 19.1l1-5.8L3.5 9.2l5.9-.8z"/>',
    'fiche'    => '<circle cx="12" cy="8" r="4"/><path d="M4 21c.8-4 4-6.5 8-6.5s7.2 2.5 8 6.5"/>',
    'demande'  => '<path d="M4 4h16v12H8l-4 4z"/><path d="M8 9h8M8 12h5"/>',
    'agenda'   => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
    'quest'    => '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 8h6M9 12h6M9 16h3"/>',
    'rappel'   => '<path d="M6 16V11a6 6 0 0 1 12 0v5l2 2H4z"/><path d="M10 21h4"/>',
    'visio'    => '<rect x="3" y="6" width="13" height="12" rx="2"/><path d="M16 10l5-3v10l-5-3z"/>',
    'guide'    => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M9 4v16M15 4v16"/>',
    'cabinet'  => '<path d="M3 21h18M5 21V8l7-5 7 5v13"/><path d="M10 21v-6h4v6"/>',
    'micro'    => '<rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3"/>',
    'alerte'   => '<path d="M12 3l10 18H2z"/><path d="M12 10v5M12 18h.01"/>',
    'idee'     => '<path d="M9 18h6M10 21h4"/><path d="M12 3a6 6 0 0 0-3.5 10.9c.6.5 1 1.2 1 2.1h5c0-.9.4-1.6 1-2.1A6 6 0 0 0 12 3z"/>',
    'phv'      => '<path d="M5 3h14v18H5z"/><path d="M9 8h6M9 12h6M9 16h3"/>',
    'style'    => '<circle cx="12" cy="12" r="9"/><circle cx="8" cy="10" r="1.3"/><circle cx="12" cy="7.5" r="1.3"/><circle cx="16" cy="10" r="1.3"/><path d="M12 21c-1.5-2 0-4 2-4h3"/>',
    'produit'  => '<path d="M9 3h6v4l3 3v11H6V10l3-3z"/><path d="M6 14h12"/>',
    'suivi'    => '<path d="M3 20h18"/><path d="M5 16l4-5 4 3 6-8"/>',
    'dossier'  => '<path d="M3 6h7l2 2h9v11H3z"/>',
    'biblio'   => '<path d="M4 5h6v15H4zM10 5h4v15h-4z"/><path d="M15 6l4-1 2 14-4 1z"/>',
    'ia'       => '<path d="M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8z"/><path d="M19 16l.8 2.2L22 19l-2.2.8L19 22l-.8-2.2L16 19l2.2-.8z"/>',
    'plante'   => '<path d="M5 20c0-9 6-15 15-16-1 9-7 15-15 16z"/><path d="M5 20l8-8"/>',
    'facture'  => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>',
    'carte'    => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/>',
    'stats'    => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
    'reglages' => '<path d="M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12M20 18h0"/><circle cx="16" cy="6" r="2"/><circle cx="10" cy="12" r="2"/><circle cx="18" cy="18" r="2"/>',
    'cadenas'  => '<rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/>',
];
$svg = fn(string $k) => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $ico[$k] . '</svg>';

$gains = [
    ['temps', 'Du temps', ['Les notes de séance se prennent seules, au cabinet comme en visio', 'Le PHV part d\'un brouillon', 'Rappels et suivis envoyés sans vous', 'La facture en quelques clics']],
    ['clientes', 'Des clients', ['Votre fiche sur un site qui répond aux questions tapées dans Google', 'Les demandes de rendez-vous arrivent chez vous', 'Au cabinet, et en visio partout en France']],
    ['serenite', 'De la sérénité', ['Les alertes plantes / médicaments sous les yeux', 'Une IA qui propose, jamais ne décide', 'L\'audio n\'est jamais conservé', 'L\'export RGPD prêt si on vous le demande']],
    ['pro', 'Une image pro', ['Un PHV en PDF à vos couleurs, avec votre logo', 'Un espace en ligne pour le client', 'Des factures numérotées', 'Le paiement par carte']],
];

$moments = [
    'Avant la séance' => [
        ['fiche', 'Votre fiche praticien', ['Présentation, approche, formation', 'Séances et tarifs', 'Visible sur les thèmes que vous accompagnez'], 'être trouvé(e) sans payer de publicité'],
        ['demande', 'Les demandes de rendez-vous', ['Envoyées depuis votre fiche', 'Avec le motif et les disponibilités', 'Lien de règlement à joindre si vous le souhaitez'], 'toutes vos demandes au même endroit'],
        ['agenda', 'L\'agenda', ['Séances en cabinet et en visio', 'Notes de rendez-vous', 'Vues jour, semaine et mois'], 'un seul agenda pour tout'],
        ['quest', 'Le questionnaire avant séance', ['Un lien à envoyer au client', 'Rempli en ligne, sans compte', 'Réponses affichées dans votre écran de consultation'], 'vous arrivez en connaissant son contexte'],
        ['rappel', 'Le rappel la veille', ['Un e-mail envoyé à votre nom', 'Avec le lien de la visio si la séance est à distance'], 'moins d\'oublis et de retards'],
    ],
    'Pendant la séance, au cabinet ou en visio' => [
        ['cabinet', 'La séance au cabinet', ['Le même écran de consultation, sur ordinateur ou tablette', 'Le micro de l\'appareil capte la séance dans la pièce', 'Vous restez face à votre client, sans clavier entre vous'], 'une vraie écoute, et des notes complètes'],
        ['visio', 'La visio intégrée', ['Un lien, sans compte ni logiciel pour le client', 'Salle d\'attente et partage d\'une fiche à l\'écran', 'Liaison directe : rien n\'est enregistré'], 'plus besoin de Zoom ni de WhatsApp'],
        ['guide', 'La consultation guidée', ['Trois colonnes : notes, repères, fiches', 'Les cinq temps de la séance', 'Un chrono pour tenir le cadre'], 'rien n\'est oublié, même en fin de journée'],
        ['micro', 'La transcription par Mistral', ['Transcrite par Mistral (modèle Voxtral), l\'IA française', 'Au cabinet : chaque phrase est attribuée à vous ou au client, un toucher corrige', 'En visio : vos deux voix arrivent séparément', 'Avec l\'accord du client ; l\'audio n\'est pas conservé'], 'vous écoutez au lieu d\'écrire'],
        ['alerte', 'Les alertes de sécurité', ['Traitement en cours du client pris en compte', 'Alerte si une plante ou un complément demande de la prudence'], 'vous conseillez en sécurité'],
        ['idee', 'Fiches et questions suggérées', ['Les fiches utiles remontent selon ce qui se dit', 'Questions à poser proposées (formule Premium)'], 'la bonne information au bon moment'],
    ],
    'Après la séance' => [
        ['phv', 'Le constructeur de PHV', ['Vos parties habituelles et vos modèles', 'Des blocs de conseils à glisser', 'Brouillon rédigé par l\'IA depuis vos notes', 'Rien ne part sans votre relecture'], 'le PHV en quelques minutes, pas en une soirée'],
        ['style', 'Un PHV à votre image', ['Logo, couleurs, polices', 'Vos coordonnées et votre mot de fin', 'Un PDF et un lien en ligne pour le client'], 'un document que le client garde et montre'],
        ['produit', 'Votre catalogue de produits', ['Vos laboratoires et références', 'Photos et liens', 'Ajout au PHV en un clic', 'Suggestions par l\'IA (formule Premium)'], 'plus de recopie de noms et de liens'],
        ['suivi', 'Les suivis à J+7 et J+21', ['Questionnaires envoyés automatiquement', 'Après le partage du PHV', 'Réponses affichées en courbes'], 'vous voyez ce qui marche et ce qui coince'],
    ],
    'Dans la durée' => [
        ['dossier', 'Le dossier de chaque client', ['Anamnèse et historique des séances', 'Chronologie et objectifs', 'Mesures et bien-être en courbes'], 'tout le suivi retrouvé en quelques secondes'],
        ['biblio', 'La bibliothèque', ['Plus de 100 fiches pathologies', 'Protocoles, recettes, ressources', 'Ensembles de conseils et vos produits', 'Une seule recherche, et vos propres fiches'], 'vos connaissances rangées et réutilisables'],
        ['ia', 'L\'assistant IA', ['Répond à partir de vos fiches, sources citées', 'Prépare le PHV depuis vos notes', 'Écarte ce qui est contre-indiqué', 'Vérifie et réécrit en langage simple'], 'une recherche en secondes, pas en heures'],
        ['plante', 'Les interactions', ['Base plantes / médicaments', 'Consultable à tout moment', 'En plus des alertes en séance'], 'une vérification rapide avant de conseiller'],
    ],
    'La gestion du cabinet' => [
        ['facture', 'Les factures', ['Numérotées automatiquement', 'Avec vos mentions légales', 'Prêtes à imprimer ou à envoyer'], 'une comptabilité propre sans autre logiciel'],
        ['carte', 'Les paiements', ['Carte en ligne, Apple Pay, Google Pay', 'Ou votre propre lien de paiement', 'Virement ou règlement au cabinet'], 'moins d\'impayés et de relances'],
        ['stats', 'Les statistiques', ['Chiffre d\'affaires du mois', 'Consultations et motifs fréquents', 'Fidélisation'], 'vous savez où en est votre activité'],
        ['reglages', 'Prestations et envois', ['Vos séances et leurs prix', 'Le choix des e-mails envoyés à votre nom'], 'l\'appli s\'adapte à votre façon de travailler'],
        ['cadenas', 'Les données protégées', ['Textes pseudonymisés avant l\'IA', 'Audio jamais conservé', 'Export du dossier sur demande'], 'les bons réflexes RGPD sans y passer de temps'],
    ],
];

// Captures de l'appli (données fictives) : [fichier, titre, texte]. La première est affichée, les autres sont en lien.
$captures = [
    'Avant la séance' => [
        ['agenda', 'Votre semaine d\'un coup d\'œil', 'Cabinet et visio dans le même agenda.'],
        ['tableau', 'La journée est prête', 'Le prochain rendez-vous est là : un clic et la séance démarre.'],
    ],
    'Pendant la séance, au cabinet ou en visio' => [
        ['seance', 'Vous écoutez, les notes s\'écrivent', 'Chaque phrase est attribuée à vous ou au client. À droite, l\'alerte : un traitement a été cité, l\'appli rappelle les plantes et compléments qui demandent de la prudence.'],
    ],
    'Après la séance' => [
        ['phv', 'Le constructeur de PHV', 'Vos blocs à gauche, le document au centre, le plan à droite.'],
        ['client', 'Ce que reçoit votre client', 'Le programme sur son téléphone, sans compte.'],
    ],
    'Dans la durée' => [
        ['dossier', 'Les progrès en courbes', 'Stress, sommeil, énergie : séance après séance.'],
        ['biblio', 'Une seule recherche', 'Fiches, plantes, produits et protocoles répondent ensemble.'],
    ],
    'La gestion du cabinet' => [
        ['factures', 'Vos factures suivies', 'Numérotées, envoyées, encaissées.'],
        ['stats', 'Votre activité en clair', 'Chiffre d\'affaires et motifs de consultation.'],
    ],
];
// Attributs d'un lien ouvert par la visionneuse (assets/visionneuse.js) ; null si le fichier manque
$capture = function (string $nom, string $titre, string $texte): ?array {
    $chemin = '/assets/captures/' . $nom . '.webp';
    [$l, $ht] = @getimagesize(__DIR__ . '/..' . $chemin) ?: [0, 0];
    if (!$l) {
        return null;
    }
    $src = h($chemin . '?v=' . filemtime(__DIR__ . '/..' . $chemin));
    return ['src' => $src, 'l' => $l, 'h' => $ht, 'titre' => $titre, 'texte' => $texte,
        'lien' => 'href="' . $src . '" target="_blank" rel="noopener" data-capture data-l="' . $l . '" data-h="' . $ht
            . '" data-titre="' . h($titre) . '" data-texte="' . h($texte) . '"'];
};
?>
<section class="fd-plain fd-cocon" id="avec-vous">
  <div class="wrap">
    <h2 class="fd-h2">Une appli construite avec vous</h2>
    <p class="fd-sub">Vous ne recevez pas un logiciel figé : vous parlez directement à ceux qui le développent.</p>
    <div class="fd-gains">
      <div class="fd-gain"><span class="fd-ico"><?= $svg('demande') ?></span><b>Un contact direct</b>
        <ul class="fd-pts"><li>Une question, un bug, une idée : un message dans la bulle « Aide » de l'appli</li><li>Il arrive directement sur notre téléphone</li><li>C'est l'équipe qui vous répond, pas un service client anonyme</li></ul></div>
      <div class="fd-gain"><span class="fd-ico"><?= $svg('idee') ?></span><b>Vos idées deviennent des fonctions</b>
        <ul class="fd-pts"><li>Vous dites ce qui vous manque en séance</li><li>Nous le développons avec vous</li><li>Vous le testez en premier</li></ul></div>
      <div class="fd-gain"><span class="fd-ico"><?= $svg('reglages') ?></span><b>Un outil à votre façon de travailler</b>
        <ul class="fd-pts"><li>Pensé avec des naturopathes en activité</li><li>Ajusté au fil de vos retours</li><li>Les nouveautés pour vous avant tout le monde</li></ul></div>
    </div>
  </div>
</section>

<section class="fd-band" id="gains">
  <div class="wrap">
    <h2 class="fd-h2">Ce que l'appli vous fait gagner</h2>
    <p class="fd-sub">Un seul outil, du premier contact à la facture.</p>
    <div class="fd-gains">
      <?php foreach ($gains as [$i, $t, $pts]): ?>
      <div class="fd-gain"><span class="fd-ico"><?= $svg($i) ?></span><b><?= h($t) ?></b>
        <ul class="fd-pts"><?php foreach ($pts as $pt): ?><li><?= h($pt) ?></li><?php endforeach; ?></ul></div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="fd-plain" id="fonctions">
  <div class="wrap">
    <h2 class="fd-h2">L'appli, étape par étape</h2>
    <p class="fd-sub">Ce que vous avez entre les mains, au fil d'un accompagnement. Captures de l'appli : personnes et données fictives, touchez une image pour l'ouvrir et zoomer.</p>
    <?php $n = 0; foreach ($moments as $moment => $feats): $n++; ?>
    <div class="fd-moment">
      <h3><span><?= $n ?></span><?= h($moment) ?></h3>
      <?php $caps = array_values(array_filter(array_map(fn($c) => $capture(...$c), $captures[$moment] ?? []))); ?>
      <?php if ($caps): $une = array_shift($caps); ?>
      <div class="fd-etape">
        <a class="fd-cap" <?= $une['lien'] ?>><img src="<?= $une['src'] ?>" width="<?= $une['l'] ?>" height="<?= $une['h'] ?>" loading="lazy" decoding="async" alt="Agrandir la capture : <?= h($une['titre']) ?>"></a>
        <div>
          <p><b><?= h($une['titre']) ?></b><?= h($une['texte']) ?></p>
          <?php foreach ($caps as $c): ?><a class="fd-aussi" <?= $c['lien'] ?>>Voir aussi : <?= h(mb_strtolower(mb_substr($c['titre'], 0, 1)) . mb_substr($c['titre'], 1)) ?></a><?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>
      <details class="fd-plus">
        <summary aria-label="Voir les <?= count($feats) ?> fonctions : <?= h($moment) ?>">Voir les <?= count($feats) ?> fonctions</summary>
        <ul class="fd-feats">
          <?php foreach ($feats as [$i, $t, $pts, $gain]): ?>
          <li>
            <div class="fd-feat-h"><span class="fd-ico"><?= $svg($i) ?></span><b><?= h($t) ?></b></div>
            <ul class="fd-pts"><?php foreach ($pts as $pt): ?><li><?= h($pt) ?></li><?php endforeach; ?></ul>
            <em>Gain : <?= h($gain) ?></em>
          </li>
          <?php endforeach; ?>
        </ul>
      </details>
    </div>
    <?php endforeach; ?>
    <p class="fd-cta fd-cta-fin"><a class="btn btn-primary" href="#candidature">Proposer ma candidature</a></p>
  </div>
</section>

<section class="fd-plain">
  <div class="wrap fd-two">
    <div>
      <h2 class="fd-h3">Généralistes bienvenus</h2>
      <p>Pas besoin d'avoir une spécialité : la plupart des naturopathes accompagnent un peu de tout, et c'est très bien. Indiquez simplement les thèmes qui vous parlent le plus, pour répartir les relectures et vous présenter aux bonnes personnes. Les 10 places sont limitées pour que chaque naturopathe ait une vraie visibilité.</p>
    </div>
    <div>
      <h2 class="fd-h3">Notre ligne</h2>
      <p>Une naturopathie d'hygiène de vie, <strong>complémentaire du suivi médical</strong> : aucune promesse de guérison, aucun arrêt de traitement, des compléments proposés avec mesure. Les articles informent sans donner de protocole clé en main : l'accompagnement personnalisé reste le vôtre. Sans engagement ; le statut fondateur suppose de jouer le jeu.</p>
    </div>
  </div>
</section>

<?php
$faqFondateurs = [
    ['Faut-il être spécialisé(e) dans un domaine ?', ['Non. Les naturopathes généralistes sont les bienvenus : les thèmes du formulaire sont facultatifs, ils nous aident seulement à vous proposer des articles à relire qui vous parlent.']],
    ['Combien ça coûte ?', ['Rien jusqu\'à l\'ouverture des rendez-vous, puis encore 3 mois.', 'Ensuite, si vous continuez, vous passez sur la formule Pro à un tarif fondateur réduit, garanti à vie tant que vous restez abonné(e). Nous vous le présentons lors de notre échange.']],
    ['Est-ce que je m\'engage à quelque chose ?', ['Non. Vous pouvez arrêter quand vous voulez.', 'Rien n\'est prélevé pendant la période offerte ; à la fin, vous choisissez de vous abonner ou non.']],
    ['Quand ouvrent les rendez-vous ?', ['Bientôt. Nous construisons d\'abord la visibilité du site, avec des articles qui répondent aux questions que les gens se posent.', 'Les fondateurs sont prévenus en premier, et leur fiche est mise en avant dès l\'ouverture.']],
    ['Que demandent les relectures ?', ['Environ 5 à 10 articles grand public, dans les thèmes que vous connaissez le mieux, à votre rythme.', 'Vous vérifiez l\'exactitude, la prudence et le ton. En échange, « Relu par » votre nom s\'affiche sur l\'article, avec un lien vers votre fiche.']],
    ['Faut-il installer un logiciel ?', ['Non. Tout se passe dans le navigateur, sur ordinateur, tablette ou téléphone.', 'Vos clients n\'installent rien non plus : ils cliquent sur un lien pour la visio, les questionnaires ou leur programme.']],
    ['Je consulte surtout en cabinet : est-ce pour moi ?', ['Oui. L\'appli est pensée autant pour le cabinet que pour la visio.', 'Posez l\'ordinateur ou la tablette sur le bureau : le micro capte la séance, Mistral la transcrit et l\'appli distingue ce que vous dites de ce que dit le client. Vous corrigez d\'un toucher si besoin.', 'L\'agenda, les dossiers, le constructeur de PHV, les factures et la bibliothèque servent de la même façon.']],
    ['L\'IA fait-elle le travail à ma place ?', ['Non. Elle propose (un brouillon de PHV, des fiches, une reformulation), vous décidez : rien ne part sans votre validation.', 'Elle ne pose aucun diagnostic et ne remplace pas un avis médical.']],
    ['Et les données de mes clients ?', ['La transcription ne se fait qu\'avec l\'accord du client, à chaque séance, et l\'audio n\'est pas conservé.', 'Les textes sont pseudonymisés avant l\'IA (nom, prénom, e-mail et téléphone du client retirés), et vous pouvez exporter le dossier d\'un client s\'il le demande.']],
    ['Pourquoi seulement 10 places ?', ['Pour prendre le temps avec chacun : faire connaissance, vous accompagner dans l\'appli et construire les prochaines fonctions avec vos retours.']],
];
?>
<section class="fd-band" id="faq">
  <div class="wrap fd-faq-wrap">
    <h2 class="fd-h2">Questions fréquentes</h2>
    <div class="fd-faq">
      <?php foreach ($faqFondateurs as [$question, $reponses]): ?>
      <details>
        <summary><?= h($question) ?></summary>
        <div class="ans"><?php foreach ($reponses as $rep): ?><p><?= h($rep) ?></p><?php endforeach; ?></div>
      </details>
      <?php endforeach; ?>
    </div>
    <p class="fd-faq-plus">Une autre question ? <a href="mailto:<?= h(defined('SITE_CONTACT') ? SITE_CONTACT : 'contact@naturovisio.fr') ?>" data-tchat-ouvrir>Écrivez-nous dans la bulle « Une question ? »</a> : c'est l'équipe qui vous répond.</p>
  </div>
</section>

<section class="fd-form-band">
  <div class="wrap">
    <div class="fd-form" id="candidature">
      <h2 class="fd-h2">Proposer ma candidature</h2>
      <p class="fd-sub">C'est aussi ici que vous demandez à tester l'appli. Nous vous répondons par e-mail, rapidement.</p>
      <?php if ($etat === 'ok'): ?>
        <p class="attente-ok" role="status">Merci ! Votre candidature est bien arrivée. Nous revenons vers vous rapidement par e-mail.</p>
      <?php else: ?>
        <?php if ($erreur): ?><p class="attente-err" role="alert"><?= h($erreur) ?></p><?php endif; ?>
        <form method="post" action="<?= h(siteUrl('/fondateurs')) ?>#candidature" class="fform">
          <input type="hidden" name="jeton" value="<?= h(formJeton()) ?>">
          <div class="hp" aria-hidden="true"><label>Site web <input type="text" name="site_web" tabindex="-1" autocomplete="off"></label></div>
          <div class="fgrid">
            <label>Prénom *<input id="f-prenom" name="prenom" required autocomplete="given-name" value="<?= h($v['prenom']) ?>"></label>
            <label>Nom *<input id="f-nom" name="nom" required autocomplete="family-name" value="<?= h($v['nom']) ?>"></label>
            <label>E-mail *<input id="f-email" type="email" name="email" required autocomplete="email" value="<?= h($v['email']) ?>"></label>
            <label>Téléphone<input id="f-tel" type="tel" name="telephone" autocomplete="tel" value="<?= h($v['telephone']) ?>"></label>
            <label>Ville<input id="f-ville" name="ville" value="<?= h($v['ville']) ?>"></label>
            <label>École ou formation<input id="f-formation" name="formation" value="<?= h($v['formation']) ?>"></label>
          </div>
          <fieldset>
            <legend>Les thèmes qui vous parlent le plus <span class="opt">(facultatif, plusieurs choix possibles)</span></legend>
            <div class="chips-chk">
            <?php foreach ($specialites as $k => $c): ?>
              <label class="chk"><input type="checkbox" name="specialites[]" value="<?= h($k) ?>"<?= in_array($k, $specChoisies, true) ? ' checked' : '' ?>> <?= h($c['label']) ?></label>
            <?php endforeach; ?>
            </div>
          </fieldset>
          <label class="lien">Site, Instagram ou autre lien<input id="f-lien" name="lien" value="<?= h($v['lien']) ?>"></label>
          <label class="msg">Un mot sur vous et votre pratique<textarea id="f-message" name="message" rows="4"><?= h($v['message']) ?></textarea></label>
          <label class="attente-ok-rgpd"><input type="checkbox" name="ok_rgpd" value="1" required><span>J'accepte que NaturoVisio conserve ces informations pour étudier ma candidature et me recontacter (<a href="<?= h(siteUrl('/confidentialite-site#candidatures')) ?>">confidentialité</a>).</span></label>
          <button class="btn btn-primary" type="submit">Envoyer ma candidature</button>
        </form>
      <?php endif; ?>
    </div>
  </div>
</section>
<?php if ($etat !== 'ok'): ?>
<aside class="fd-fixe" id="fd-fixe" aria-label="Demander à tester l'appli">
  <div class="wrap">
    <p><b>10 places<i> de fondateurs</i></b><span>Appli offerte<i> au départ</i></span></p>
    <a class="btn fd-btn" href="#candidature">Demander à tester</a>
  </div>
</aside>
<script>
// La barre s'efface quand le formulaire est à l'écran, pour ne pas couvrir les champs.
(function () {
  var barre = document.getElementById('fd-fixe'), form = document.getElementById('candidature');
  if (!('IntersectionObserver' in window)) return;
  new IntersectionObserver(function (e) {
    barre.classList.toggle('est-cachee', e[e.length - 1].isIntersecting);
  }, { rootMargin: '0px 0px -25% 0px' }).observe(form);
})();
</script>
<?php endif; ?>
<script src="<?= h(siteUrl('/assets/visionneuse.js')) ?>?v=<?= @filemtime(__DIR__ . '/../assets/visionneuse.js') ?: 1 ?>" defer></script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
