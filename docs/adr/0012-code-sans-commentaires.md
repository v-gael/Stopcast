# Code sans commentaires

Statut : accepté.

Le code portait plus de 1 200 blocs de commentaires, soit environ 4 000 lignes : des docblocks qui décrivaient chaque classe et chaque méthode, et des commentaires en ligne qui justifiaient un choix. Ils répétaient le code et s'en écartaient au fil des modifications : une passe de relecture avait déjà trouvé de nombreux commentaires périmés, que ni les tests ni les outils ne signalent.

Le code ne porte donc plus de commentaires. Ce qu'ils disaient passe ailleurs :

- dans le **code lui-même** : noms des classes, méthodes, constantes et variables ;
- dans les **tests**, qui décrivent le comportement attendu et échouent quand il change ;
- dans un **ADR** (`docs/adr/`) pour une décision structurante, avec les options écartées ;
- dans la **documentation** (`docs/`) pour le fonctionnement, l'exploitation et les pièges ;
- dans le **message de commit** et la **pull request** pour la raison d'un changement, que `git log` et `git blame` retrouvent.

Un contournement qu'un commentaire excusait devient un ticket.

## Ce qui reste

- Les annotations de type lues par PHPStan (`@param`, `@return`, `@var`, `@extends`, `@template`, `@throws`, `@phpstan-*`), sans description.
- Les commentaires qui pilotent un outil : `/* stimulusFetch: 'lazy' */`, `# yaml-language-server: …`, les marqueurs `###> … ###` de Flex, `// @phpstan-ignore … (raison)`.
- Les avis de licence que la licence d'un fichier tiers impose de garder (icônes Lucide, licence ISC).
- Les scripts shell (`bin/`, `ops/`), la CI (`.github/`), les fichiers Compose, le `Dockerfile`, `frankenphp/` et le `Makefile` : ce sont des procédures d'exploitation, que leurs commentaires expliquent pas à pas.
- Les fichiers générés : `config/reference.php`, `importmap.php` et les migrations.

## Contrôle

`bin/check-comments`, lancé par `bin/check`, compte les lignes de commentaire de chaque fichier concerné et les compare à `comments-baseline.json` : un fichier ne peut pas en avoir plus que sa ligne de la base, absente pour zéro. La base ne fait que baisser : `bin/check-comments --update` l'abaisse quand des commentaires disparaissent, et refuse de la monter. Elle ne garde aujourd'hui que les avis de licence.

## Options écartées

- **Garder les commentaires qui expliquent un choix** et ne retirer que les redites : la frontière se discute à chaque relecture, et un commentaire juste aujourd'hui se périme comme les autres.
- **Faire de chaque commentaire de choix un ADR** : plusieurs centaines de décisions locales, chacune séparée du code qu'elle justifie. Seules les décisions qui valent pour tout le projet en deviennent un, comme la CSP ([ADR 0011](0011-csp-stricte-a-nonces.md)).
- **Une règle de PHP CS Fixer ou de PHPStan** : elle ne couvrirait que le PHP, pas Twig, JavaScript, CSS ni YAML.

## Conséquences

- Une mise à jour de recipe Flex peut ramener des commentaires dans `config/` : le contrôle les signale, et ils sont retirés avant le commit.
- Un fichier tiers sous licence se déclare par sa ligne dans la base, ajoutée dans la PR qui l'apporte.
