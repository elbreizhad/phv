# Site public NaturoVisio

Site vitrine public (naturovisio.fr) : questions fréquentes (une page par
question), annuaire des naturopathes, page de chaque praticien avec demande
de rendez-vous en visio. Il partage la base de données de l'appli PHV mais
n'affiche et ne collecte **aucune donnée de santé**.

## Organisation du dépôt = organisation du serveur (PlanetHoster)

Le dépôt a la même arborescence que le serveur :

```
public_html/  (= racine du dépôt)   ← naturovisio.fr : site public
├── deploy.php                      ← déploiement général (appli + site)
├── index.php, .htaccess, assets/, pages/, includes/, data/
├── config/site-config.php          (créé au 1er déploiement, jamais écrasé)
└── app/                            ← app.naturovisio.fr : l'appli PHV
    ├── deploy.php                  (met à jour l'appli ET le site)
    └── config/database.php, deploy-config.php, ia.php (jamais écrasés)
```

- Le site lit automatiquement les identifiants de base de l'appli
  (`app/config/database.php`) : rien à recopier.
- `naturovisio.fr/app/...` redirige vers `app.naturovisio.fr`.
- **Déploiement général** : `https://naturovisio.fr/deploy.php?key=…` met à
  jour l'appli (`public_html/app`) et le site (`public_html`) et enchaîne tout
  seul le deuxième passage. Il utilise les réglages de
  `app/config/deploy-config.php` (même clé).
- `app.naturovisio.fr/deploy.php?key=…` fonctionne toujours (un passage, à
  lancer deux fois) ; pour qu'il installe aussi le site, décommenter dans
  `app/config/deploy-config.php` : `define('SITE_TARGET_DIR', dirname(__DIR__, 2));`

### Première installation

1. Sous-domaine `app.naturovisio.fr` → dossier `public_html/app` ;
   `naturovisio.fr` → `public_html` ; HTTPS sur les deux ; PHP 8.1 ou plus.
2. Copier le contenu du dossier `app/` du dépôt dans `public_html/app/`
   (pas à la racine de `public_html`), et le fichier `deploy.php` de la racine
   du dépôt dans `public_html/`.
3. Sur le serveur : renseigner `app/config/database.php` (base MySQL) et
   `app/config/deploy-config.php` (clé de déploiement, jeton GitHub, branche).
4. Reprise des données : déposer l'export phpMyAdmin de l'ancienne base dans
   `public_html/app/config/import.sql` (il est importé au déploiement si la
   base est vide, puis supprimé). Copier aussi `app/uploads/` et
   `app/config/ia.php` de l'ancien serveur. Sans cette reprise, la base reste
   vide : le déploiement ne crée pas les tables de base (utilisateurs…).
5. Ouvrir `https://naturovisio.fr/deploy.php?key=…` : les deux passages
   s'enchaînent, la base est mise à jour et le site public est installé.

## Variante : site dans le dossier de l'appli

Sans `SITE_TARGET_DIR`, le déploiement installe le site (racine du dépôt)
dans le dossier `site/` de l'appli (ex. `naturo.pertec.fr/site`, avec
`SITE_URL` = `https://naturo.pertec.fr/site`).

## Pages praticiens en sous-domaine (facultatif)

`stephanie-perrin.naturovisio.fr` au lieu de
`naturovisio.fr/naturopathe/stephanie-perrin` :

- DNS : enregistrement `*.naturovisio.fr` vers le serveur ;
- certificat HTTPS couvrant `*.naturovisio.fr` (à vérifier avec le support
  PlanetHoster) ;
- les sous-domaines doivent pointer vers le même dossier que le site ;
- `SITE_SUBDOMAINS` à `true` dans `site-config.php` **et**
  `SITE_PUBLIC_SUBDOMAINS` à `true` dans `app/config/app.php`.

## Référencement (Google)

- **Site public** (naturovisio.fr) : toujours référencé. Le réglage est
  automatique : seule l'adresse `https://naturovisio.fr` est ouverte à Google ;
  toute autre installation (test, ex. naturo.pertec.fr/site) est en `noindex`.
  Pour fermer temporairement le site : `define('SITE_NOINDEX_FORCE', true);`
  dans `config/site-config.php` (l'ancien `SITE_NOINDEX` n'est plus lu).
- **Appli** (app.naturovisio.fr) : jamais référencée (`X-Robots-Tag: noindex,
  nofollow` envoyé par `app/.htaccess` et `app/index.php`, PDF compris).
- Une seule adresse par page : `www.` et le `/` final redirigent (301) vers
  l'adresse sans ; `/naturopathes?theme=x` vers `/naturopathes/x`.
- Contenus signés « L'équipe NaturoVisio » (`data/editeur.php`), date de mise
  à jour par question (champ `maj` dans `data/questions.php`, sinon
  `SITE_CONTENU_MAJ` dans `includes/bootstrap.php`).
- Éditeur (Pertec : statut, SIRET, directeur de la publication) et hébergeur
  (PlanetHoster) : `data/editeur.php`.
- Polices, icônes et image de partage servies par le site (`assets/`) : aucun
  appel à un service tiers.

## Contenu

Les questions sont dans `data/questions.php`. Règles : pas de promesse de
guérison, toujours rappeler que la naturopathie complète le suivi médical.

## Consultation bêta : visio, questionnaires, programme partagé

Tout se crée au déploiement (lancer `deploy.php` **deux fois**) : tables
`questionnaires_cliente`, `visio_salles`, `visio_signaux`, colonnes de
`consultation_beta` et `phv_beta`.

- **Visio** : liaison directe entre les deux navigateurs (WebRTC) ; le serveur
  ne fait que les mettre en relation, rien n'est enregistré. Fonctionne en
  HTTPS uniquement. Si certaines clientes n'arrivent pas à se connecter
  (réseau d'entreprise, 4G), ajouter un relais TURN : copier
  `app/config/visio.sample.php` en `app/config/visio.php` sur le serveur
  (jamais dans Git) et y mettre les identifiants du relais.
- **Liens envoyés à la cliente** (questionnaire avant séance, suivi J+7 / J+21,
  visio, programme) : sans compte, à jeton, non référencés par Google.
- **Interactions plantes / médicaments** : règles fixes et sourcées dans
  `app/data/interactions.php`, consultables dans l'appli (page
  « interactions ») ; à faire relire par une professionnelle de santé.

## Prise de rendez-vous : « bientôt »

La prise de rendez-vous du site public est fermée par un seul interrupteur,
`SITE_RDV_OUVERT` dans `includes/bootstrap.php` (`false` = fermée). Fermée :
boutons « Prendre RDV », annuaire, cartes praticiens et formulaires remplacés
par un message « La prise de rendez-vous en visio ouvre bientôt » ; les
demandes envoyées à `/demande` sont refusées ; l'annuaire sort du plan du site.
Passer la constante à `true` pour ouvrir.

**Aperçu administrateur** : dans l'appli, menu Administration → « Voir le site
(aperçu) ». Le site s'ouvre avec la prise de rendez-vous visible pour vous seul
(bandeau en haut, lien « Quitter l'aperçu »), pendant 30 jours sur ce
navigateur. L'aperçu s'arrête si le mot de passe de l'admin change ou s'il perd
le rôle admin.

## Articles (questions) pour le référencement

- `data/questions.php` : thèmes (`siteCategories()`, avec un texte d'intro pour la
  page thème) et réponses courtes d'origine.
- `data/articles/{theme}.php` : articles longs (environ 800 à 1 000 mots), un fichier
  par thème. Un article de même slug remplace la réponse courte. Format décrit au-dessus
  de `siteToutesQuestions()`.
- Pages : `/questions/{slug}` (réponse courte mise en avant, sommaire, sections,
  « Quand consulter un médecin ? », FAQ, « À lire aussi »), `/questions/theme/{theme}`
  (page thème), `/questions` (toutes). Tout est dans le plan du site.
- Ligne éditoriale : informer et orienter, sans protocole clé en main (ni dosage, ni
  plante ou complément « à prendre », ni menu) : la personnalisation reste le travail
  du naturopathe. Jamais de promesse de guérison ; le suivi médical d'abord.
- Rédigés à partir des fiches de la bibliothèque de l'appli
  (`app/data/fiches-pathologies.php`, `app/data/fiches-maj-2026-12.php`).

## Liste d'attente, relecteurs, naturopathes fondateurs

- **Liste d'attente** : tant que la prise de rendez-vous est fermée, les encadrés
  « bientôt » (accueil, annuaire, fiches, articles) proposent « Me prévenir » :
  e-mail + thème, consentement. Table `liste_attente`. Administration > Site public >
  Liste d'attente (export CSV pour l'e-mail d'ouverture).
- **Relu par** : Administration > Site public > Relecteurs. On associe à un article
  un naturopathe qui l'a réellement relu ; l'article affiche « Relu par … » (lien vers
  sa fiche, données structurées `reviewedBy`) et sa fiche liste ses articles relus.
  Affiché seulement si sa page publique est visible. Table `article_relecteurs`.
- **Fondateurs** : page d'invitation `/fondateurs` (non référencée) à envoyer aux
  naturopathes approchés ; les candidatures arrivent dans Administration > Site public
  (e-mail de notification à SITE_CONTACT). Table `candidatures_fondateurs`.
- Les tables sont créées au déploiement (`app/data/site-schema.php`). Si le site
  utilise un utilisateur MySQL à droits restreints, lui donner les droits indiqués
  dans `config/site-config.sample.php`.

### Offre fondateurs (10 places)

- **Gratuit jusqu'à l'ouverture des RDV + 3 mois** : Administration > Inviter à essayer
  (ou « Lien d'essai » sur la candidature) : un lien par fondateur, durée et formule au
  choix, à coller dans WhatsApp ou à envoyer par e-mail. La personne crée son compte sans
  carte, même si les inscriptions sont fermées. Pour prolonger : Praticiens > sa fiche.
- **Tarif fondateur à vie** : rien à coder, la page de paiement Stripe accepte les codes
  promo. Dans Stripe (mode réel, et aussi en mode test pour essayer) :
  1. Catalogue de produits > Coupons > Créer : réduction en montant (ex. 10 € / mois)
     ou en %, **Durée : Pour toujours**, limité au produit de la formule Pro.
  2. Dans ce coupon, ajouter un **code promotionnel** client, ex. `FONDATEUR`,
     **nombre maximal d'utilisations : 10**.
  3. Le fondateur ou la fondatrice saisit ce code sur la page de paiement en s'abonnant à la fin de
     sa période offerte. La réduction reste tant que l'abonnement n'est pas résilié.

## Tchat « Une question ? » (relayé sur Telegram)

Bulle en bas à droite de toutes les pages du site, reprise du site pertec.fr.
Le visiteur laisse son prénom, un e-mail ou un téléphone et sa question ;
l'équipe reçoit une alerte Telegram. Appui long sur l'alerte, « Répondre » :
la réponse s'affiche dans la bulle. Si le visiteur a quitté le site, elle lui
part aussi par e-mail (s'il en a laissé un).

- Mise en route : appli > Administration > Site public > onglet **Tchat**
  (créer le bot avec @BotFather, coller la clé, `/start` au bot, « Trouver mon
  identifiant », « Envoyer un test », cocher « Afficher la bulle »). En
  enregistrant, l'adresse `https://naturovisio.fr/telegram-webhook` est
  branchée chez Telegram avec un secret partagé.
- Tant que la bulle n'est pas activée, l'administrateur la voit en aperçu.
- Telegram ne reçoit que le prénom et les messages : l'e-mail et le
  téléphone restent dans l'appli (onglet Tchat), d'où l'on peut aussi répondre.
- Fichiers : `includes/tchat.php` (fonctions), `pages/tchat-api.php`
  (bulle, JSON), `pages/telegram-webhook.php`, `assets/tchat.js`, bulle dans
  `includes/footer.php`. Tables `site_reglages`, `tchat_fils`,
  `tchat_messages`, `tchat_tg` (créées au déploiement).
- Limites : 3 nouvelles discussions et 40 messages par heure et par visiteur ;
  discussions effacées 6 mois après le dernier message.
- Le serveur doit pouvoir joindre `api.telegram.org` (cURL).

### Bulle « Aide » dans l'appli (praticiens)

Même circuit, pour les praticiens connectés : bulle « Aide » en bas à droite
de l'appli, sans formulaire (nom et e-mail du compte). L'alerte Telegram
commence par « 🩺 Appli · Nom (formule) ». La réponse s'affiche dans la bulle,
ou part par e-mail avec un lien vers l'appli. À cocher : « Afficher la bulle
« Aide » dans l'appli » (onglet Tchat). Fichiers : `app/pages/aide-tchat-api.php`
(JSON), bulle dans `app/includes/footer.php` (reprend `assets/tchat.js` et
`assets/tchat.css` du site). Colonnes `tchat_fils.origine` ('site' / 'appli')
et `tchat_fils.user_id`.

### Assistant IA des bulles

Deux cases dans l'onglet Tchat : l'assistant répond tout de suite dans la bulle
du site et/ou dans la bulle « Aide ». Fichier : `includes/tchat-ia.php`.

- Utilise la clé Claude d'Administration > IA (`app/config/ia.php`) et le
  modèle « questions » (Claude Haiku par défaut), effort bas, via le SDK de
  l'appli (`app/lib/anthropic`). Le serveur doit pouvoir joindre `api.anthropic.com`.
- Consignes dans `tchatIaRegles()` : aucun conseil de santé personnalisé ni
  dosage, aucun tarif, urgences (15, 112, 3114), renvoi vers les articles, un
  naturopathe ou un médecin ; il n'invente pas et transmet à l'équipe.
- Ce qu'il sait : `tchatIaSavoirSite()` (pages du site + liste des articles,
  générée automatiquement) et, dans l'appli, la **FAQ technique**
  `app/data/aide-faq.php` (environ 95 questions écrites d'après le code :
  chemins, boutons, messages d'erreur). La même FAQ s'affiche dans l'appli
  (menu Mon compte › Aide, avec recherche). **À mettre à jour quand un écran,
  un bouton ou un message change** : l'assistant et la page suivent.
- Chaque réponse arrive aussi sur Telegram sous l'alerte. Dès que l'équipe
  répond (Telegram ou appli), l'IA se tait 30 minutes.
- Plafonds : 12 réponses IA par discussion, 400 par jour en tout. Messages de
  l'IA enregistrés avec `de = 'ia'`.
- Anthropic reçoit le prénom et le texte de la discussion, jamais l'e-mail ni
  le téléphone (mentions légales, section « Bulle « Une question ? » »).

## Page praticien : constructeur par modules

Menu de l'appli « Mon compte › Ma page publique » : le praticien compose sa
page comme un PHV, avec un aperçu en direct à droite.

- Modules : présentation, approche, ce que j'accompagne, séances et tarifs
  (formats libres : durée, tarif, visio / cabinet, mise en avant), déroulé,
  formation, cabinet (adresse, accès, horaires, photo, lien carte
  OpenStreetMap), infos pratiques, questions fréquentes (données FAQPage pour
  Google), citation, texte libre, articles relus, contact et réseaux, et la
  prise de rendez-vous (toujours présente, place au choix).
- Apparence : 6 couleurs (clair et sombre), 3 en-têtes, 2 styles de titres.
  Portrait et photos : `app/uploads/page/{id}/`, réduites à 1200 px et
  réenregistrées en JPEG (métadonnées GPS retirées) ; affichées par le site via
  `SITE_APP_URL/uploads/…`.
- Consultation : visio, cabinet ou les deux ; en mixte le visiteur choisit, et
  la demande enregistre le format et le lieu (`demandes_rdv.offre`, `.lieu`).
- Code partagé : `includes/page-praticien.php` (liste des modules, champs,
  nettoyage), utilisé par l'affichage (`pages/praticien.php`, styles
  `assets/praticien.css`), l'aperçu (`pages/apercu-praticien.php`, POST avec
  le jeton secret de la page, noindex, affichable seulement dans l'appli via
  `frame-ancestors`) et l'enregistrement (`app/pages/actions/page-publique-save.php`).
  Ajouter un module = l'ajouter dans `ppModules()` et `ppChamps()`, puis son
  affichage dans `pages/praticien.php`.
- Colonnes ajoutées au déploiement : `praticien_pages.blocs`, `apparence`,
  `photo`, `modalites`, `apercu_jeton`. Les pages existantes reçoivent une
  composition de départ tirée de leurs anciens champs ; les anciennes colonnes
  (présentation, tarifs) restent tenues à jour.


## PHV : un seul constructeur, mise en page comprise

La page « Modèles de PHV » (`phv-style`) n'existe plus : sa mise en page est
dans le constructeur de PHV, onglet **« Mise en page »** (à côté de « Blocs »
et « Bibliothèque » ; un clic sur l'en-tête ou la fin du document l'ouvre).

- Style, logo, couleurs, polices, coordonnées, citation, titres des parties,
  mot de fin, signature, pied de page, modèle de départ et gestion des modèles
  enregistrés. C'est la préconfiguration du praticien (table `phv_style`) :
  elle vaut pour tous ses PHV et s'enregistre à chaque changement
  (`app/pages/phv-style-api.php`).
- Le document du constructeur, le PDF (`phv-beta-print`) et le programme en
  ligne de la cliente utilisent les mêmes fonctions de rendu
  (`phvStyleRenduEntete`, `phvStyleRenduFin`, `phvStyleCss`, et
  `phvStyleCssPortee` qui applique la feuille du PDF au constructeur) :
  ce qu'on voit en composant est ce que la cliente reçoit.
- **Modèles hors consultation** : « Mon compte › Modèles de PHV »
  (`phv-modeles`) liste les modèles (modifier, dupliquer, renommer, supprimer,
  modèle de départ). Chaque modèle s'ouvre dans le même constructeur en mode
  atelier (`?page=phv-beta&modele=ID|nouveau`), sans client ni consultation ;
  l'enregistrement passe par `actions/phv-modele-save.php`.
- Les anciens liens `?page=phv-style` mènent à l'onglet « Mise en page ».

## Tableau de bord : la journée, « À faire », recherche rapide

`app/data/tableau.php` (données) et `app/pages/tableau-api.php` (actions et
recherche, JSON) :

- **Aujourd'hui** : rendez-vous du jour, frise, prochain rendez-vous avec compte
  à rebours, action directe (démarrer / reprendre la séance, visio, PHV) et fiche
  de la cliente au survol.
- **À faire** : demandes de rendez-vous, PHV non envoyés, questionnaires reçus,
  factures impayées, clients à revoir. Les tâches écartées sont notées dans la
  table `tableau_vus` (créée d'elle-même) ; chaque action peut être annulée.
- **Recherche rapide** (touche « / ») : clients, bibliothèque, produits, modèles.
