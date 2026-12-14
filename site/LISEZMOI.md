# Site public NaturoVisio

Site vitrine public (naturovisio.fr) : questions fréquentes (une page par
question), annuaire des naturopathes, page de chaque praticien avec demande
de rendez-vous en visio. Il partage la base de données de l'appli PHV mais
n'affiche et ne collecte **aucune donnée de santé**.

## Installation (PlanetHoster)

1. Créer le domaine `naturovisio.fr` dans le World Panel, noter son dossier
   racine (ex. `/home/moncompte/naturovisio.fr`).
2. Activer le certificat HTTPS (Let's Encrypt) du domaine.
3. Dans `config/deploy-config.php` **de l'appli**, ajouter :
   `define('SITE_TARGET_DIR', '/home/moncompte/naturovisio.fr');`
4. Lancer un déploiement (bouton « Actualiser le site » ou deploy.php) :
   les fichiers du site sont copiés et les tables `praticien_pages` et
   `demandes_rdv` créées.
5. Sur le serveur, copier `config/site-config.sample.php` en
   `config/site-config.php` dans le dossier du site et le remplir
   (base de données, adresse du site, éditeur, contact).
6. Dans l'appli : menu « Ma page publique », remplir et cocher « Publier ».
7. Déclarer le site dans Google Search Console et y envoyer
   `https://naturovisio.fr/sitemap.xml`.

## Pages praticiens en sous-domaine (facultatif)

`stephanie-perrin.naturovisio.fr` au lieu de
`naturovisio.fr/naturopathe/stephanie-perrin` :

- DNS : enregistrement `*.naturovisio.fr` vers le serveur ;
- certificat HTTPS couvrant `*.naturovisio.fr` (à vérifier avec le support
  PlanetHoster) ;
- les sous-domaines doivent pointer vers le même dossier que le site ;
- `SITE_SUBDOMAINS` à `true` dans `site-config.php` **et**
  `SITE_PUBLIC_SUBDOMAINS` à `true` dans `app/config/app.php`.

## Contenu

Les questions sont dans `data/questions.php`. Règles : pas de promesse de
guérison, toujours rappeler que la naturopathie complète le suivi médical.
