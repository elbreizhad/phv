# Site public NaturoVisio

Site vitrine public (naturovisio.fr) : questions fréquentes (une page par
question), annuaire des naturopathes, page de chaque praticien avec demande
de rendez-vous en visio. Il partage la base de données de l'appli PHV mais
n'affiche et ne collecte **aucune donnée de santé**.

## Organisation sur le serveur (PlanetHoster)

```
public_html/                 ← naturovisio.fr : ce site public
├── index.php, .htaccess, assets/, pages/, includes/, data/
├── config/site-config.php   (créé au 1er déploiement, jamais écrasé)
└── app/                     ← app.naturovisio.fr : l'appli PHV
    └── config/database.php, deploy-config.php (jamais écrasés)
```

- Le site lit automatiquement les identifiants de base de l'appli
  (`app/config/database.php`) : rien à recopier.
- `naturovisio.fr/app/...` redirige vers `app.naturovisio.fr`.
- Un seul déploiement (depuis l'appli) met à jour l'appli et le site, grâce à
  cette ligne dans `app/config/deploy-config.php` :
  `define('SITE_TARGET_DIR', dirname(__DIR__, 2));`

Créer la page d'un praticien ne demande aucun fichier : il remplit
« Ma page publique » dans l'appli et coche « Publier ».

Tant que `SITE_NOINDEX` vaut `true` dans `config/site-config.php`, le site
est caché de Google. Le passer à `false` une fois validé, puis déclarer le
site dans Google Search Console avec `https://naturovisio.fr/sitemap.xml`.

## Variante : site dans le dossier de l'appli

Sans `SITE_TARGET_DIR`, le déploiement installe le site dans le dossier
`site/` de l'appli (ex. `naturo.pertec.fr/site`, avec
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

## Contenu

Les questions sont dans `data/questions.php`. Règles : pas de promesse de
guérison, toujours rappeler que la naturopathie complète le suivi médical.
