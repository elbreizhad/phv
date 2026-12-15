# Site public NaturoVisio

Site vitrine public (naturovisio.fr) : questions fréquentes (une page par
question), annuaire des naturopathes, page de chaque praticien avec demande
de rendez-vous en visio. Il partage la base de données de l'appli PHV mais
n'affiche et ne collecte **aucune donnée de santé**.

## Phase de test : naturo.pertec.fr/site (installation automatique)

Le déploiement de l'appli installe le site dans son sous-dossier `site/` et
crée `site/config/site-config.php` à partir du modèle : il réutilise les
identifiants de base de l'appli, rien à recopier.

1. Lancer un déploiement (bouton « Actualiser le site » ou deploy.php).
2. Ouvrir https://naturo.pertec.fr/site
3. Dans l'appli : menu « Ma page publique », remplir et cocher « Publier ».
4. Compléter les mentions légales dans `site/config/site-config.php`.

Pendant cette phase, `SITE_NOINDEX` vaut `true` : le site est caché de
Google (pour ne pas créer de doublon avant le vrai domaine).

## Passage sur naturovisio.fr

1. Créer le domaine dans le World Panel PlanetHoster, activer le HTTPS.
2. Dans `config/deploy-config.php` de l'appli :
   `define('SITE_TARGET_DIR', '/home/moncompte/naturovisio.fr');`
3. Déployer, puis dans le `config/site-config.php` du nouveau dossier :
   identifiants de base, `SITE_URL` = `https://naturovisio.fr`,
   `SITE_NOINDEX` = `false`.
4. Dans `app/config/app.php` : `SITE_PUBLIC_URL` = `https://naturovisio.fr`.
5. Rediriger `naturo.pertec.fr/site` vers le nouveau domaine (301).
6. Déclarer le site dans Google Search Console et y envoyer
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
