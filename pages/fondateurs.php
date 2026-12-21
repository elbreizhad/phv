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

    if (($_POST['site_web'] ?? '') !== '' || !formJetonValide((string) ($_POST['jeton'] ?? ''))) {
        $etat = 'ok'; // robot : réponse normale, rien d'enregistré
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
    'title' => 'Devenir naturopathe fondateur | NaturoVisio',
    'description' => 'Rejoignez les 20 naturopathes fondateurs de NaturoVisio : appli offerte jusqu\'après l\'ouverture, tarif fondateur garanti, articles signés et fiche mise en avant.',
    'canonical' => siteUrl('/fondateurs'),
    'noindex' => true,
];
require __DIR__ . '/../includes/header.php';
?>
<section class="fd-hero">
  <div class="wrap fd-hero-in">
    <div>
      <span class="fd-tag">Invitation · 20 places</span>
      <h1>Devenez naturopathe fondateur de NaturoVisio</h1>
      <p class="fd-lead">Des personnes cherchent un naturopathe, vous consultez en visio : NaturoVisio fait le lien. Nous ouvrons avec un petit groupe de fondateurs, qui construisent le site avec nous et en profitent en premier.</p>
      <p class="fd-cta"><a class="btn fd-btn" href="#candidature">Je candidate</a><a class="fd-link" href="#demo">▶ Voir la démo</a><a class="fd-link" href="#fonctions">Les fonctions</a><a class="fd-link" href="#echange">Voir l'offre</a></p>
    </div>
    <ul class="fd-keys">
      <li><b>0 €</b><span>jusqu'à l'ouverture des rendez-vous, puis encore 3 mois</span></li>
      <li><b>À vie</b><span>un tarif fondateur réduit, tant que vous restez abonné(e)</span></li>
      <li><b>Votre nom</b><span>sur les articles que vous relisez, avec un lien vers votre fiche</span></li>
    </ul>
  </div>
</section>

<section class="fd-plain fd-video-band" id="demo">
  <div class="wrap">
    <h2 class="fd-h2">L'appli en 2 minutes</h2>
    <p class="fd-sub">Dossier client, visio, programme d'hygiène de vie, bibliothèque IA : un tour rapide de ce que vous aurez entre les mains.</p>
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

<section class="fd-band" id="gains">
  <div class="wrap">
    <h2 class="fd-h2">Ce que l'appli vous fait gagner</h2>
    <p class="fd-sub">Un seul outil, du premier contact à la facture. Moins d'administratif, plus de temps pour vos clientes.</p>
    <div class="fd-gains">
      <div class="fd-gain"><b>Du temps</b><p>Les notes de séance se prennent seules, le PHV part d'un brouillon, les rappels et les suivis s'envoient sans vous, la facture se fait en quelques clics.</p></div>
      <div class="fd-gain"><b>Des clientes</b><p>Votre fiche sur un site qui répond aux questions que les gens tapent dans Google, des demandes de rendez-vous qui arrivent chez vous, et la visio pour consulter partout en France.</p></div>
      <div class="fd-gain"><b>De la sérénité</b><p>Les alertes plantes / médicaments sous les yeux, une IA qui propose sans jamais décider, l'audio jamais conservé, l'export RGPD prêt si une cliente le demande.</p></div>
      <div class="fd-gain"><b>Une image pro</b><p>Un PHV en PDF à vos couleurs et avec votre logo, un espace en ligne pour la cliente, des factures numérotées, des paiements par carte.</p></div>
    </div>
  </div>
</section>

<section class="fd-plain" id="fonctions">
  <div class="wrap">
    <h2 class="fd-h2">Toutes les fonctions, étape par étape</h2>
    <p class="fd-sub">Ce que vous avez entre les mains, au fil d'un accompagnement.</p>

    <div class="fd-moment">
      <h3><span>1</span>Avant la séance</h3>
      <ul class="fd-feats">
        <li><b>Votre fiche praticien sur naturovisio.fr</b><span>Présentation, approche, formation, séances et tarifs. Elle apparaît sur les thèmes que vous accompagnez.</span><em>Gain : être trouvé(e) sans payer de publicité.</em></li>
        <li><b>Les demandes de rendez-vous</b><span>La personne vous écrit depuis votre fiche, avec son motif et ses disponibilités. Tout arrive dans l'appli, avec la possibilité de joindre un lien de règlement.</span><em>Gain : toutes vos demandes au même endroit, rien ne se perd.</em></li>
        <li><b>L'agenda</b><span>Séances en cabinet et en visio, notes de rendez-vous, vues jour, semaine et mois.</span><em>Gain : un seul agenda pour tout.</em></li>
        <li><b>Le questionnaire avant séance</b><span>Vous lui envoyez un lien ; elle le remplit en ligne, sans compte. Ses réponses s'affichent dans votre écran de consultation.</span><em>Gain : vous arrivez en séance en connaissant déjà son contexte.</em></li>
        <li><b>Le rappel la veille</b><span>Un e-mail à votre nom, avec le lien de la visio si la séance est à distance.</span><em>Gain : moins d'oublis et de retards.</em></li>
      </ul>
    </div>

    <div class="fd-moment">
      <h3><span>2</span>Pendant la séance</h3>
      <ul class="fd-feats">
        <li><b>La visio intégrée</b><span>Un lien, sans compte ni logiciel pour la cliente. Liaison directe entre vous deux, salle d'attente, partage d'une fiche à l'écran. Rien n'est enregistré.</span><em>Gain : plus besoin de Zoom ou de WhatsApp, et une image sérieuse.</em></li>
        <li><b>La consultation guidée</b><span>Un écran en trois colonnes : vos notes, les repères de l'anamnèse et des questionnaires, les fiches. Les cinq temps de la séance et un chrono pour tenir le cadre.</span><em>Gain : rien n'est oublié, même en fin de journée.</em></li>
        <li><b>La transcription de la séance</b><span>Avec l'accord de la cliente, donné à chaque séance, ce qui est dit devient du texte dans vos notes. L'audio n'est pas conservé.</span><em>Gain : vous écoutez au lieu d'écrire.</em></li>
        <li><b>Les alertes de sécurité</b><span>Si la cliente prend un traitement qui demande de la prudence avec une plante ou un complément envisagé, une alerte s'affiche.</span><em>Gain : vous conseillez en sécurité.</em></li>
        <li><b>Les fiches et questions suggérées</b><span>Selon ce qui se dit, l'appli remonte les fiches utiles ; en formule Premium, elle propose aussi des questions à poser.</span><em>Gain : la bonne information au bon moment.</em></li>
      </ul>
    </div>

    <div class="fd-moment">
      <h3><span>3</span>Après la séance</h3>
      <ul class="fd-feats">
        <li><b>Le constructeur de PHV</b><span>Vos parties habituelles, vos modèles, vos blocs de conseils à glisser. L'IA peut rédiger un premier brouillon à partir de vos notes : rien ne part sans votre relecture.</span><em>Gain : le programme d'hygiène de vie en quelques minutes au lieu d'une soirée.</em></li>
        <li><b>Un PHV à votre image</b><span>Logo, couleurs, polices, coordonnées, mot de fin : un PDF soigné, et un lien pour que la cliente le retrouve en ligne.</span><em>Gain : un document que la cliente garde et montre.</em></li>
        <li><b>Votre catalogue de produits</b><span>Vos laboratoires et références, avec photos et liens, à ajouter au programme en un clic ; en formule Premium, l'IA en suggère selon les notes.</span><em>Gain : plus de recopie de noms et de liens.</em></li>
        <li><b>Les suivis à J+7 et J+21</b><span>Les questionnaires de suivi partent tout seuls après le partage du PHV ; les réponses s'affichent en courbes.</span><em>Gain : vous voyez ce qui marche et ce qui coince avant la séance suivante.</em></li>
      </ul>
    </div>

    <div class="fd-moment">
      <h3><span>4</span>Dans la durée</h3>
      <ul class="fd-feats">
        <li><b>Le dossier de chaque cliente</b><span>Anamnèse, historique des séances, chronologie, objectifs, mesures (poids, sommeil, énergie…) en courbes.</span><em>Gain : tout le suivi au même endroit, retrouvé en quelques secondes.</em></li>
        <li><b>La bibliothèque</b><span>Plus de 100 fiches pathologies, protocoles, recettes, ressources, ensembles de conseils et vos produits, dans une seule recherche. Vous pouvez y ajouter vos propres fiches.</span><em>Gain : vos connaissances rangées et réutilisables.</em></li>
        <li><b>L'assistant de la bibliothèque</b><span>Posez une question, il répond à partir de vos fiches en citant ses sources. Il peut aussi préparer le PHV depuis vos notes, en écartant ce qui est contre-indiqué, le vérifier et le réécrire en langage simple. Vous validez chaque ligne.</span><em>Gain : une recherche qui prend des secondes, pas des heures.</em></li>
        <li><b>Les interactions plantes / médicaments</b><span>Une base à consulter à tout moment, en plus des alertes en séance.</span><em>Gain : une vérification rapide avant de conseiller.</em></li>
      </ul>
    </div>

    <div class="fd-moment">
      <h3><span>5</span>La gestion du cabinet</h3>
      <ul class="fd-feats">
        <li><b>Les factures</b><span>Numérotées, avec vos mentions légales, prêtes à imprimer ou à envoyer.</span><em>Gain : une comptabilité propre sans autre logiciel.</em></li>
        <li><b>Les paiements</b><span>Carte bancaire en ligne (Apple Pay, Google Pay), votre propre lien de paiement, virement ou règlement au cabinet : vous choisissez.</span><em>Gain : moins d'impayés et de relances.</em></li>
        <li><b>Les statistiques</b><span>Chiffre d'affaires du mois, consultations, motifs les plus fréquents, fidélisation.</span><em>Gain : vous savez où en est votre activité.</em></li>
        <li><b>Prestations, tarifs et envois automatiques</b><span>Vos séances et leurs prix, et le choix des e-mails qui partent à votre nom.</span><em>Gain : l'appli s'adapte à votre façon de travailler.</em></li>
        <li><b>Les données de vos clientes protégées</b><span>Textes pseudonymisés avant l'IA (ni nom, ni coordonnées), audio non conservé, export du dossier si une cliente le demande.</span><em>Gain : les bons réflexes RGPD, sans y passer de temps.</em></li>
      </ul>
    </div>
  </div>
</section>

<section class="fd-plain">
  <div class="wrap fd-two">
    <div>
      <h2 class="fd-h3">Généralistes bienvenus</h2>
      <p>Pas besoin d'être spécialisé : la plupart des naturopathes accompagnent un peu de tout, et c'est très bien. Indiquez simplement les thèmes qui vous parlent le plus, pour répartir les relectures et vous présenter aux bonnes personnes. Les 20 places sont limitées pour que chacun ait une vraie visibilité.</p>
    </div>
    <div>
      <h2 class="fd-h3">Notre ligne</h2>
      <p>Une naturopathie d'hygiène de vie, <strong>complémentaire du suivi médical</strong> : aucune promesse de guérison, aucun arrêt de traitement, des compléments proposés avec mesure. Les articles informent sans donner de protocole clé en main : l'accompagnement personnalisé reste le vôtre. Sans engagement ; le statut fondateur suppose de jouer le jeu.</p>
    </div>
  </div>
</section>

<section class="fd-form-band">
  <div class="wrap">
    <div class="fd-form" id="candidature">
      <h2 class="fd-h2">Proposer ma candidature</h2>
      <p class="fd-sub">Nous vous répondons par e-mail, rapidement.</p>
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
          <label class="attente-ok-rgpd"><input type="checkbox" name="ok_rgpd" value="1" required><span>J'accepte que NaturoVisio conserve ces informations pour étudier ma candidature et me recontacter (<a href="<?= h(siteUrl('/mentions-legales#candidatures')) ?>">confidentialité</a>).</span></label>
          <button class="btn btn-primary" type="submit">Envoyer ma candidature</button>
        </form>
      <?php endif; ?>
    </div>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
