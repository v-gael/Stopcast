# Développement

## Prérequis

- Docker et Docker Compose
- `make`

L'application tourne dans un conteneur FrankenPHP (PHP 8.5), avec une base PostgreSQL 16. La version minimale de PHP, correctifs de sécurité compris, est fixée dans `composer.json` : Composer refuse de s'installer et l'application de démarrer sur une version plus ancienne. `make build` retélécharge l'image de base pour récupérer le dernier correctif.

## Démarrage

```bash
cp .env .env.local           # puis renseigner les URLs GTFS (voir docs/configuration.md)
make up                      # démarre les conteneurs de dev et active le hook pre-push
make migrate                 # applique les migrations
make import                  # importe le référentiel GTFS statique
make fixtures                # (optionnel) crée un compte admin et des dispositifs de démo (voir plus bas)
```

`make import` importe toujours le référentiel ; `app:gtfs:import --if-changed` ne l'importe que si le serveur annonce un nouveau fichier, comme l'import nocturne de la prod ([exploitation.md](exploitation.md#import-gtfs-planifié)).

La vitrine est ensuite disponible sur `http://localhost/` : « Se connecter », en haut à droite, ouvre le panneau de connexion (un popover natif, `templates/layout/_login_panel.html.twig`, présent sur les pages publiques sauf le parcours de mot de passe et l'invitation). Il se rouvre seul après un échec ou pour un visiteur renvoyé vers la connexion, et ne charge le widget Turnstile qu'à la première ouverture. Une fois connecté, le bouton devient « Ouvrir mon espace ». En dev, le serveur écoute sur toutes les interfaces (`SERVER_NAME=:80`) pour qu'un appareil du réseau local (Raspberry Pi, tablette…) puisse l'ouvrir par l'IP de la machine. Pour revenir au HTTPS local auto-signé, définir `SERVER_NAME=localhost` dans `.env.local`.

`make help` liste toutes les commandes disponibles.

Les scripts de `bin/` se lancent depuis le dépôt (ou depuis l'image, comme `bin/deploy`). Ceux de `ops/` ne sont jamais lancés par le dépôt : le mainteneur les installe à la main sur le serveur, comme `ops/ci-deploy` ([exploitation.md](exploitation.md#installer-ou-mettre-à-jour-le-script-de-déploiement)).

### Redis

Le service `redis` porte l'état partagé par `app` et les workers, comme en prod : la liste est dans [exploitation.md](exploitation.md#redis), la configuration dans `config/packages/cache.yaml`, `lock.yaml` et `framework.yaml` (sessions). `app`, `worker` et `realtime-worker` le joignent par `REDIS_URL` (`redis://<mot de passe>@redis:6379`, mot de passe `!ChangeMe!`, comme la base : Compose ne lit pas `.env.local`), et attendent qu'il soit `healthy` pour démarrer. Son port est publié sur `127.0.0.1:6379` seulement, comme la base : `docker compose exec redis redis-cli` (le mot de passe vient de `REDISCLI_AUTH`), ou un client de l'IDE. Sans persistance : `make down` le vide.

L'extension `redis` (phpredis) est dans l'image : après un `git pull` qui l'ajoute, `make build`.

La suite de tests ne joint pas Redis : en test, `cache.app` est sur disque, les autres pools et les limiters en mémoire, le verrou en `flock`, les sessions simulées. Seul `RedisRateLimiterBurstTest` le joint, par `REDIS_URL` : vingt processus consomment en même temps un limiter limité à cinq, et le test vérifie que cinq passent exactement. Ce test assemble son limiter lui-même : `RateLimiterLockTest` vérifie, lui, que chaque limiter de `rate_limiter.yaml` et `login_throttling` déclare `lock_factory: lock.factory`. Il demande le service `redis` démarré en dev ; en CI, un service Redis sans mot de passe tourne sur `127.0.0.1:6379`, l'URL par défaut de `.env`.

## Comptes utilisateurs

L'espace web demande un compte. Deux rôles : `ROLE_USER` gère ses dispositifs, `ROLE_ADMIN` gère en plus les comptes. Un administrateur crée les comptes par invitation (voir plus bas), de lui-même ou à la demande d'un visiteur. Pour créer un compte sans passer par l'interface (premier administrateur, accès de secours) :

```bash
make console c="app:user:create lea@example.com --role=ROLE_ADMIN"
```

Le mot de passe (12 caractères minimum, dont au moins une lettre, un chiffre et un caractère spécial) est demandé deux fois, sans s'afficher. L'option `--password` le passe directement, au prix de le laisser dans l'historique du shell. Sans `--role`, le compte est `ROLE_USER`. Le compte est actif tout de suite.

La connexion se fait depuis la vitrine et mène à la liste de ses dispositifs. « Se souvenir de moi » garde la session 30 jours, et les tentatives échouées sont limitées (5 par 15 minutes pour un même email et une même IP).

La connexion et « mot de passe oublié » portent un captcha Cloudflare Turnstile (composant `<twig:Turnstile />`, [ADR 0004](adr/0004-captcha-turnstile.md)). `.env` déclare `TURNSTILE_SITE_KEY` et `TURNSTILE_SECRET_KEY` avec les clés de test de Cloudflare, `1x00000000000000000000AA` et `1x0000000000000000000000000000000AA` : en dev, le widget s'affiche et passe toujours, sans compte Cloudflare. Cette clé secrète renvoie le hostname `example.com` et aucune action : le contrôle de l'hôte et de l'action du formulaire est alors sauté ([ADR 0004](adr/0004-captcha-turnstile.md)). Pour voir un refus, mettre dans `.env.local` la clé secrète `2x0000000000000000000000000000000AA` (toujours invalide). Sans réseau, la vérification échoue côté transport : l'envoi passe, avec un `warning` du canal `app`.

« Mot de passe oublié ? », dans le panneau de connexion, envoie par email un lien valable 1 h et utilisable une fois. La page de confirmation est la même que l'email corresponde à un compte ou non, et une seule demande par heure est acceptée pour un même compte. Changer son mot de passe ferme les autres sessions et invalide les cookies « Se souvenir de moi ».

Depuis « Mon compte », « Supprimer mon compte » supprime le compte, immédiatement et définitivement, après confirmation par le mot de passe actuel. Ses dispositifs et leurs configurations disparaissent avec lui : leurs écrans appairés reviennent à l'écran d'appairage. Tout compte peut se supprimer, y compris le dernier administrateur ; l'accès de secours reste `app:user:create`. Un email, sans lien ni détail, prévient l'adresse du compte supprimé, que la suppression vienne de la personne ou d'un administrateur : « Votre compte Stopcast a été supprimé, avec ses écrans d'affichage. Si vous pensez qu'il s'agit d'une erreur, contactez l'administrateur. » Un compte en attente ne reçoit rien : le supprimer annule simplement son invitation.

Depuis « Mon compte », « Télécharger mes données » renvoie un fichier JSON, `stopcast-donnees-AAAA-MM-JJ.json`, pour les droits d'accès et de portabilité : le compte (email, rôle, date de création, date de dernière connexion, date de l'avertissement d'inactivité, nulle dès qu'une connexion l'a annulé), ses dispositifs (libellé, état, durée d'affichage, intervalle de rafraîchissement, thème, date du dernier contact de l'écran) et leurs configurations d'affichage (quai, libellé, position, état), avec les dates en ISO 8601. Il ne contient ni le hash du mot de passe, ni le haché du cookie des écrans, ni les identifiants internes ; les logs se demandent par email. La réponse n'est pas mise en cache (`Cache-Control: no-store`).

Un administrateur voit tous les comptes depuis « Utilisateurs » (`/admin/users`), du plus récent au plus ancien : email, rôle, statut (« Actif » ou « Invitation en attente »), nombre de dispositifs et date de création. Les demandes d'accès en attente sont listées au-dessus (voir plus bas). Ce lien de navigation n'apparaît que pour `ROLE_ADMIN`. « Modifier » change le rôle d'un compte, jamais son email ; ses sessions ouvertes sont alors déconnectées. « Supprimer » supprime un autre compte, avec ses dispositifs et leurs configurations, après une confirmation qui annonce combien de dispositifs partent avec lui ; un administrateur supprime son propre compte depuis « Mon compte », avec son mot de passe.

« Inviter un compte » crée un compte en attente à partir d'un email et d'un rôle, sans mot de passe : il ne peut pas se connecter, et l'échec de connexion ne le révèle pas. L'invité reçoit « Activez votre compte Stopcast », avec un lien valable 24 h et utilisable une fois (en dev, dans Mailpit). Le lien mène à « Choisissez votre mot de passe » (`/invitation`), qui active le compte puis renvoie vers la connexion. Un lien expiré ou invalide renvoie vers « Mot de passe oublié ? », d'où l'invité demande lui-même un nouveau lien : choisir un mot de passe par ce chemin active aussi le compte. Une seule demande par heure étant acceptée pour un même compte, ce chemin ne fonctionne qu'une heure après l'invitation. « Renvoyer l'invitation », dans la ligne d'un compte en attente, envoie un nouveau lien de 24 h, même juste après l'invitation : l'ancien lien cesse aussitôt de fonctionner.

Un visiteur demande un accès depuis la vitrine (`/demande-acces`) : son email et un message facultatif (300 caractères au plus), sous captcha Turnstile, 5 demandes par heure et par adresse IP. La page de confirmation est la même qu'un compte existe ou non ; une adresse qui a déjà un compte est ignorée, une nouvelle demande de la même adresse remplace la précédente. Rien ne part vers l'adresse saisie : chaque administrateur actif reçoit un mail « Demande d'accès de … ». Les demandes apparaissent en tête de « Utilisateurs », où « Inviter » crée le compte en attente (rôle `ROLE_USER`) et supprime la demande, et « Supprimer » l'écarte. Sans suite, une demande est supprimée 30 jours après la dernière (`app:purge`).

Chaque nuit à 3 h 15 (heure de Paris), le `worker` de prod (transport `scheduler_default`) lance `app:purge` : les comptes en attente dont la dernière invitation a expiré depuis plus de 30 jours sont supprimés, puis les comptes inactifs avertis ou supprimés, puis les demandes de réinitialisation expirées des comptes actifs, les lignes du journal des suppressions plus vieilles que les sauvegardes, les messages de la file Messenger `failed` dont le dernier échec date de plus de 7 jours (`DataPurger::FAILED_MESSAGE_RETENTION`), et enfin les demandes d'accès restées sans suite 30 jours (`AccessRequest::RETENTION_IN_DAYS`). Les demandes d'un compte en attente restent jusqu'à sa suppression, puisque la plus récente date sa dernière invitation.

Un compte activé est inactif quand personne ne s'y est connecté depuis 2 ans : la date retenue est sa dernière connexion (formulaire ou « se souvenir de moi », jamais l'activité de ses dispositifs), son activation, ou à défaut sa création. À 2 ans moins 30 jours, il reçoit « Votre compte Stopcast va être supprimé », une seule fois ; il est supprimé, avec l'email habituel, quand il a 2 ans d'inactivité et que cet avertissement date de plus de 30 jours. Une connexion entre-temps annule l'avertissement. Le dernier administrateur n'est jamais supprimé : chaque nuit, un `warning` du canal `app` le signale, tant qu'il ne se reconnecte pas. La purge se lance aussi à la main avec `make console c="app:purge"`, qui affiche le nombre d'éléments supprimés ; `make console c="debug:scheduler"` affiche la prochaine exécution.

## Index temps réel

Comme en prod, la page d'affichage lit l'index des passages par quai, sur Redis, que le service `realtime-worker` (`messenger:consume scheduler_realtime`, même commande qu'en prod) rafraîchit toutes les `GTFS_REALTIME_REFRESH_INTERVAL` secondes depuis le flux de `GTFS_REALTIME_TRIP_UPDATES_URL` ([exploitation.md](exploitation.md#index-temps-réel)). Juste après `make up`, avant le premier rafraîchissement, ou `realtime-worker` arrêté, l'écran affiche « Horaires temps réel indisponibles ». `make worker-restart` le redémarre avec `worker` après un changement de code, `make worker-logs` suit ses échecs ; `make console c="debug:scheduler realtime"` affiche la prochaine exécution.

## Emails

Les emails partent en asynchrone : l'application les met dans la file `async` (table `messenger_messages`), et le service `worker` (`messenger:consume async`) les envoie. En dev, ils arrivent dans Mailpit, sur `http://localhost:8025`, sans jamais quitter la machine.

Le worker garde le code chargé à son démarrage : après une modification de code, le redémarrer.

```bash
make worker-restart
make worker-logs            # suit les envois
```

Après trois échecs, un email passe dans le transport `failed`. Pour le consulter, puis le relancer :

```bash
make console c="messenger:failed:show"
make console c="messenger:failed:retry"
```

Les emails s'appuient sur le layout `templates/email/base.html.twig` (styles en ligne) et sa version texte `base.txt.twig`. En test, la file `async` est en mémoire : les tests lisent les emails en attente avec `assertQueuedEmailCount()` et `getMailerMessage()`.

## Dispositifs

Chaque dispositif appartient à un compte, son propriétaire : lui seul le voit et le gère depuis `/devices`, administrateurs compris. La liste montre 5 dispositifs par page, plus le bloc d'ajout. Au-delà de 5 dispositifs, une recherche sur le libellé apparaît : elle filtre en direct, dans un cadre Turbo, et la pagination garde le terme cherché. Supprimer un compte supprime ses dispositifs et leurs configurations.

Une base qui contient des dispositifs d'avant l'introduction des propriétaires ne peut pas être migrée (la migration `Version20260929175027` échoue). En dev, supprimer les dispositifs de démo, migrer, puis recharger les fixtures :

```bash
make console c="dbal:run-sql 'DELETE FROM display_configuration; DELETE FROM device'"
make migrate
make fixtures
```

Pour la prod locale, repartir d'une base vierge avec `make prod-reset`.

Le formulaire d'un dispositif règle aussi les cadences de sa page d'affichage : la durée d'un écran (5 s par défaut, de 3 à 60 s) et l'intervalle entre deux rafraîchissements des données (60 s par défaut, de 30 à 300 s). Sa page de détail montre l'aperçu de l'écran, qui fait tourner les configurations affichées sur des passages d'exemple, à côté de ses réglages ; un interrupteur y masque ou affiche chaque configuration, et une configuration masquée a son nom grisé (voir [architecture.md](architecture.md#page-daffichage)).

Pour voir la page d'affichage telle qu'un écran la montre, ouvrir `http://localhost/display` dans un autre navigateur (ou une fenêtre privée) : il montre un code d'appairage, à saisir depuis « Appairer un écran » sur la fiche d'un dispositif ; la page passe alors sur l'affichage (voir [architecture.md](architecture.md#appairage-dun-écran)).

Un écran qui n'arrive pas à garder son cookie de demande change de code à chaque interrogation et atteint vite la limite de 150 codes par heure ; en dev, `make console c="cache:pool:clear cache.rate_limiter"` la remet à zéro.

## Configurations d'affichage

Une configuration d'affichage dit quel quai un dispositif affiche. Elles se gèrent depuis le détail de leur dispositif, avec les mêmes règles d'accès que le dispositif : propriétaire uniquement.

- Le quai se choisit par son nom dans un champ à autocomplétion qui ne propose que les quais actifs, suivis de leurs destinations desservies (« MAIRIE → Centre-ville, Hôtel de ville ») pour distinguer les deux sens de circulation.
- Une nouvelle configuration se place en fin de rotation. Sur la fiche du dispositif, une ligne de la colonne « Quais » se glisse pour changer l'ordre dans lequel l'écran fait tourner les quais : à la souris dès qu'elle bouge, au doigt après un appui long (contrôleur Stimulus `rotation-sort`). Au dépôt, le formulaire d'ordre envoie toute la rotation (`POST /devices/{id}/rotation`) ; un ordre qui ne correspond plus aux quais du dispositif, changés dans un autre onglet, est refusé avec un message. Les boutons « Monter » et « Descendre » restent pour le clavier et sans JavaScript : masqués quand le glisser-déposer est actif, ils reviennent quand la ligne a le focus clavier. Une configuration masquée garde sa place, mais n'est plus affichée.
- Une configuration dont le quai a disparu du dernier import a sa ligne hachurée dans la rotation, avec « Quai disparu » et un ⓘ qui ouvre un popover natif pour la conserver ou la supprimer. Sa page de modification porte le badge « Quai disparu ». Elle reste modifiable sans changer de quai.

## Front : Twig et Tailwind

Les pages sont rendues en Twig (voir [ADR 0003](adr/0003-front-twig.md)), stylées avec Tailwind CSS v4 via `symfonycasts/tailwind-bundle`, sans Node : le bundle télécharge le binaire autonome de Tailwind dans `var/tailwind/`.

- `templates/base.html.twig` : squelette commun. `templates/layout/public.html.twig` pour la vitrine, `templates/layout/space.html.twig` pour les pages connectées (navigation de l'espace, messages flash en haut du contenu).
- `templates/components/` : Twig Components anonymes `Button` (`primary`, `secondary`, `danger`, lien si `href`), `Card` (`title` optionnel), `Badge` (`neutral`, `success`, `warning`) et `Flash` (messages flash `success`, `error`, `warning`).
- `templates/form/tailwind_layout.html.twig` : thème de formulaire global, déclaré dans `config/packages/twig.yaml`. Il ajoute trois commandes : l'interrupteur (option `'block_prefix' => 'switch'` d'une case à cocher), le curseur de durée (`SecondsSliderType`, bornes en attributs `min` et `max`) et les durées préréglées avec « Autre » (`SecondsPresetsType`, option `presets`), chacune avec son contrôleur Stimulus (`seconds-slider`, `seconds-presets`). Sans JavaScript, les durées préréglées se réduisent au champ nombre.
- `templates/bundles/TwigBundle/Exception/` : pages d'erreur de la prod, sur le layout de la vitrine : `error404.html.twig`, `error403.html.twig` et `error.html.twig` pour tout autre code. Elles n'affichent que le statut HTTP, jamais le message de l'exception. Hors debug seulement : en dev, Symfony affiche sa page de debug ; l'aperçu est sur `http://localhost/_error/404` (ou `403`, `500`).
- `templates/display/` : page d'affichage des écrans, autonome, stylée sans Tailwind par `assets/styles/display.css` et chargée par son propre point d'entrée `display` (`assets/display.js`) ; voir [architecture.md](architecture.md#page-daffichage).
- `templates/device/_bench.html.twig` : écran de test du formulaire d'un dispositif, avec sa CSS (`assets/styles/device_bench.css`) et son contrôleur Stimulus (`device-bench`). Il fait tourner trois écrans fictifs à la durée saisie et recopie le libellé tapé, sans rien enregistrer. Volontairement séparé de la page d'affichage, dont il ne reprend que l'allure : les réglages à essayer en direct (plus tard, les thèmes) n'y ajoutent aucune contrainte.
- `assets/styles/app.css` : point d'entrée Tailwind. Les dossiers scannés pour trouver les classes y sont listés (`@source`) : un template placé ailleurs doit y être ajouté.
- Feuilles de style liées par un `<link href="{{ asset(…) }}">` dans les templates (`app.css` et le CSS de tom-select dans `base.html.twig`), jamais importées en JavaScript, contrairement à ce que font les recettes Symfony (`import './styles/app.css'`, `autoimport` de `assets/controllers.json`). AssetMapper remplace un import de CSS par un module `data:` que la CSP (`script-src 'self'`) bloque : tout l'import échoue, et le JavaScript de la page avec lui. `NoCssImportedFromJavaScriptTest` échoue si un module JavaScript importe une CSS.
- Scripts en ligne et visites Turbo : un script en ligne apporté par une page que Turbo affiche ne tourne pas. Le morphing (`<meta name="turbo-refresh-method" content="morph">`, sur la page d'un dispositif) ne l'exécute pas ; un remplacement de page (lien, retour) l'exécute sous la CSP de la première page chargée, qui refuse le nonce de la nouvelle : la console signale la violation. En dev, la barre de debug, chargée par un tel script, restait donc sur « Loading… » ; `assets/app.js` la charge à l'événement `turbo:render`. Tout script en ligne de l'espace web a le même problème : passer par un contrôleur Stimulus.
- Pages affichées dans une iframe (routes `_frameable`, soit les aperçus de la page d'affichage) : en dev, elles n'ont pas de barre de debug, que `FramedPageToolbarListener` retire. Ses liens ouvriraient le profiler dans l'iframe, et le profiler refuse d'être affiché dans un cadre. La barre de la page principale ne voit pas non plus ces requêtes, l'iframe étant une autre fenêtre : leurs profils se trouvent dans `/_profiler`, en filtrant sur l'URL (`/devices/{id}/preview`).

En dev, le service `tailwind` (même image que `app`) démarre avec `make up` et lance `bin/tailwind-watch` : une compilation complète au démarrage, puis une nouvelle dès que le contenu d'un fichier listé en `@source` dans `app.css` change. Il suffit de recharger la page, une à deux secondes après l'enregistrement. Pour suivre ses recompilations ou une erreur de syntaxe CSS :

```bash
docker compose logs -f tailwind
```

Le script compare chaque seconde une empreinte de ces fichiers : le watcher de Tailwind (`tailwind:build --watch`) manque des modifications faites depuis le Mac sur le bind mount de Docker Desktop (raisons en tête du script). Une compilation en échec est retentée toutes les 5 secondes.

En cas de doute, vérifier ces logs (une ligne `Done in …` par recompilation) ou recompiler à la main : `make console c="tailwind:build"`.

L'image de prod compile la CSS minifiée (`tailwind:build --minify`) puis les assets (`asset-map:compile`) au build : aucun watcher en prod.

La CI GitHub et `make ci-run` compilent la CSS avant les tests. Seuls les tests navigateur en ont besoin : sans elle, l'`@import "tailwindcss"` brut laisse une erreur dans la console de Chrome, et ils échouent tous. En local, `make test-browser` lit donc la CSS que tient à jour le service `tailwind`. `make test` passe sans CSS compilée : en environnement `test`, le bundle sert alors `app.css` brut, et AssetMapper passe en `missing_import_mode: warn` pour que l'import non résolu ne fasse pas échouer le rendu des pages (en `strict`, chaque page renverrait une erreur 500).

## Fixtures et écran de développement

`make fixtures` remplace tous les dispositifs et leurs configurations. Le référentiel importé (quais, lignes, trajets) et les comptes créés par `app:user:create` ne sont pas modifiés. Il crée :

- un compte administrateur de développement, recréé à chaque chargement : `admin@stopcast.local`, mot de passe `stopcast-admin`. Il possède tous les dispositifs de démo ;
- 5 dispositifs aléatoires, chacun avec 2 à 4 quais tirés au hasard ;
- un dispositif « Écran de développement », sur des quais qui ont des passages, pour essayer la page d'affichage, créé en dernier pour être en tête de la liste des dispositifs.

Les 3 quais de l'écran de développement sont ceux qui ont le plus de passages dans le flux temps réel au moment du chargement, comptés comme les affiche la page d'affichage, sans limite par quai. Le flux est téléchargé et croisé avec la base par le constructeur de l'index, appelé directement : ni l'index ni `realtime-worker` ne sont lus, et `make fixtures` marche avant le premier rafraîchissement. Si le flux en donne moins de 3 (la nuit) ou s'il est indisponible, les quais desservis par le plus de lignes complètent la liste, et un avertissement le signale. Les quais ne changent pas ensuite : relancer `make fixtures` pour les recalculer.

Pour le voir sur un écran, appairer `http://localhost/display` (ou un appareil du réseau local, par l'IP de la machine) à ce dispositif. `make fixtures` supprime les dispositifs : un écran appairé revient alors à l'écran d'appairage.

## Logs

En dev, trois sources, chacune avec sa commande :

| Source | Contenu | Commande |
|---|---|---|
| Fichier de log Symfony | Logs de l'application, du conteneur `app` comme des workers | `make dev-log` |
| Sortie des conteneurs | `app` : journal d'accès de Caddy ; `worker` et `realtime-worker` : sortie de `messenger:consume` (envoi des emails, rafraîchissement de l'index temps réel) | `make logs`, `make worker-logs` |
| Profiler | Détail d'une requête (logs, requêtes SQL, sécurité…) | `http://localhost/_profiler` |

Le fichier Symfony est dans `var/log/`, qui est le volume Docker `app_var` : il n'est pas visible depuis la machine hôte, seulement dans les conteneurs. Monolog écrit un fichier par jour, `dev-AAAA-MM-JJ.log`, et garde les 7 derniers. Il retient le niveau `info` sur tous les canaux (sauf `event`), et tout le canal `app` dès `debug`. `make dev-log` suit le fichier du jour ; après minuit, relancer la commande pour passer au nouveau fichier. Pour lire un autre jour : `make sh`, puis `ls var/log/`.

## Qualité de code

`make check` lance tous les contrôles de la CI et s'arrête au premier échec. Les contrôles sont dans trois scripts, que la CI GitHub appelle aussi : sur l'hôte (le conteneur `app` n'a pas `docker`), `bin/check-compose` valide les fichiers Compose et `bin/check-scripts` analyse les scripts shell et les workflows ; puis `bin/check` lance les contrôles du code dans le conteneur `app`. Si `make check` passe, la CI passe. `bin/check` a trois parties, que `make check` enchaîne et que la CI lance chacune dans son job : `bin/check lint` (Composer, versions de Symfony, doc, commentaires, importmap, lints, PHP CS Fixer, Rector, PHPStan), `bin/check tests` (PHPUnit sous DAMA, sans les tests navigateur) et `bin/check browser` (tests navigateur, sans DAMA). C'est le contrôle à faire avant une pull request.

`bin/check-compose` valide `compose.yaml` avec chacune de ses surcharges (`compose.override.yaml`, `compose.ci.yaml`, `compose.prod.yaml`, puis `compose.prod.yaml` avec `compose.prod-local.yaml`) par `docker compose config -q`, sans démarrer de conteneur. La combinaison prod est lue avec `--env-file .env.prod.local.example` : une variable ajoutée à `compose.prod.yaml` sans entrée dans ce modèle fait échouer le contrôle, comme toute erreur ou tout avertissement de Compose. `IMAGE_TAG`, que `bin/deploy` fournit en prod, y reçoit une valeur factice. Le script vérifie aussi qu'en prod aucun service n'a de `build` : le serveur n'a pas les sources. Il valide toutes les combinaisons avant de conclure, pour montrer toutes les erreurs d'un coup. Il vérifie enfin que chaque `HEALTHCHECKS_*` lue dans `src` est transmise sous la forme `NOM: ${NOM:-}`, dans `compose.prod.yaml`, au worker qui exécute la tâche : `realtime-worker` pour un fichier du planning `realtime` (`schedule: 'realtime'`), `worker` pour les autres. Sinon, la tâche planifiée lirait la valeur vide de `.env` et son ping ne partirait jamais.

`bin/check` tourne en environnement de test, sauf un second `lint:container`, en prod sans debug : la config `when@prod` et les bundles chargés en prod seulement (Sentry) n'entrent pas dans le conteneur de test, et une erreur n'y apparaîtrait qu'au déploiement. Il supprime d'abord `var/cache/prod`, pour lire la config du moment. Il vide aussi `var/cache/test` avant tout contrôle, comme la CI qui part de zéro : un noyau de test sans debug (`ErrorPagesTest`) ne recompile pas un conteneur périmé, qui nommerait par exemple un bundle retiré.

`bin/check` lance aussi `bin/check-docs`. Il vérifie les références de `README.md`, `SECURITY.md`, `CODING_STANDARDS.md` et des `.md` de `docs/`. Il lit les fichiers que liste git (suivis, ou nouveaux et non ignorés) : un fichier local ignoré n'est ni lu ni compté, comme en CI. Il signale, avec le fichier et la ligne :

- une commande `make <cible>`, dans un span ou un bloc de code, dont la cible n'est pas dans le `Makefile` ; la prose n'est pas lue ;
- un chemin entre backticks qui part d'un dossier du dépôt (`src/…`, `config/…`, `.github/…`) et n'existe pas, ou un nom de fichier seul (`ci.yml`) qu'aucun fichier du dépôt ne porte. La ligne (`:12`) et l'ancre (`#section`) sont retirées ; les gabarits (`<nom>`, `{A,B}`, `*`, `…`, `X.Y.Z`, `AAAA-MM-JJ`), `var/`, les chemins absolus (conteneur, serveur) et les URL sont ignorés ;
- une classe entre backticks qui n'existe pas dans `src/` ni `tests/` : un nom complet `App\…` (ou un namespace) par son fichier, un nom court par son suffixe (`…Test`, `…Trait`, `…Mock`, `…Listener`, `…Controller`…, liste en tête du script) ;
- un lien Markdown relatif dont la cible n'existe pas, depuis le dossier du document.

Il ne compare pas les valeurs (durées, limites) au code : une table de correspondance serait plus fragile que la doc elle-même, et la relecture s'en charge ([CODING_STANDARDS.md](../CODING_STANDARDS.md)). Une référence voulue qui ne nomme rien du dépôt (une classe de Symfony, un fichier du serveur) s'ajoute à `EXCEPTIONS`, en tête du script, avec sa raison.

`bin/check` lance ensuite `bin/check-comments` : le code ne porte pas de commentaires ([ADR 0012](adr/0012-code-sans-commentaires.md)). Le script compte les lignes de commentaire de chaque fichier PHP, Twig, JavaScript, CSS, YAML, NEON et XML que liste git, hors scripts shell, CI, fichiers Compose, `Dockerfile`, `frankenphp/`, migrations et fichiers générés (liste en tête du script). Il ne compte ni les annotations de type sans description (`@param`, `@return`, `@var`…), ni les commentaires qui pilotent un outil (`stimulusFetch`, `yaml-language-server`, marqueurs `###>` de Flex, `@phpstan-ignore`). Il échoue sur un fichier qui en a plus que sa ligne de `comments-baseline.json` (zéro s'il n'y figure pas), et aussi sur un fichier qui en a moins : `bin/check-comments --update` abaisse alors la base, qu'il refuse de monter. La base ne garde que les avis de licence des icônes Lucide.

Juste après `composer validate`, `bin/check` lance `bin/check-symfony-version` : il échoue si `composer.lock` contient un composant Symfony, direct ou indirect, d'une autre version mineure que celle d'`extra.symfony.require` (`composer.json`), et nomme les paquets en cause. Les paquets au cycle de versions propre (Symfony UX par exemple) sont ignorés, d'après la liste en tête du script : un nouveau paquet `symfony/*` de ce genre s'y ajoute.

Ensuite, `bin/check` lance `composer-dependency-analyser` (contrôle « Dépendances ») : il échoue sur un paquet de `composer.json` que rien n'utilise, sur un paquet de dev appelé par le code de prod, ou sur un paquet de prod qui ne sert qu'aux tests. Il lit `src/`, `tests/`, les fichiers PHP de `config/` (dont `bundles.php`, sans `reference.php`, généré par Symfony), `public/` et `bin/console`. Les composants Symfony utilisés directement mais apportés par un bundle (`symfony/http-foundation`, `symfony/routing`…) ne sont pas à déclarer : `composer.json` ne liste que ce que le projet choisit, le reste vient par son parent. Un paquet qui sert sans qu'aucune classe ne le nomme (`dragonmantank/cron-expression` pour `#[AsCronTask]`, `symfony/web-link` pour les en-têtes de préchargement…) s'ajoute à `composer-dependency-analyser.php`, sa raison dans le message de commit ; une exception devenue inutile fait échouer le contrôle.

`bin/check-scripts` passe `shellcheck` sur les scripts de `bin/`, `ops/` et `.githooks/` dont la première ligne lance `sh` ou `bash`, puis `actionlint` sur `.github/workflows/`, chacun par son image Docker à version épinglée (en tête du script) : le premier lancement télécharge les deux images, qui restent ensuite en cache. Une remarque voulue s'ignore sur sa ligne, avec sa raison : `# shellcheck disable=SC2016 # raison`.

Un hook `pre-push` lance `make check` avant chaque push et bloque le push en cas d'échec. `make up` l'active (`make hooks` le fait seul, sans démarrer les conteneurs). Si les conteneurs sont arrêtés, le hook bloque aussi le push et demande un `make up`. Un push qui ne fait que supprimer des branches ou des tags distants ne lance pas les contrôles. Pour pousser sans contrôle, par exemple une branche de travail : `git push --no-verify`.

Un hook `pre-commit`, activé de la même façon, applique Rector puis PHP CS Fixer aux fichiers PHP du commit et les ré-indexe : le style est corrigé avant le commit plutôt que refusé au push. Il ne fait rien si les conteneurs sont arrêtés ou si un fichier n'est indexé qu'en partie (le ré-indexer embarquerait le reste) : `make check` le contrôlera au push. `make fix` applique les mêmes corrections à tout le projet.

Les tests du groupe `browser` (`tests/Browser/`) ouvrent les pages dans un vrai Chrome, piloté par Panther : les pages publiques, l'écran d'appairage et un parcours de l'espace connecté (navigation Turbo, aperçu d'un dispositif, morphing après un glisser-déposer et après « Descendre » au clavier, autocomplétion du quai, compte, administration). Ils échouent sur tout message de niveau erreur de la console : `console.error`, exception non rattrapée, violation CSP, requête en échec ; les avertissements sont ignorés. BrowserKit, qui n'exécute ni JavaScript ni CSP, ne voit pas ces erreurs : une CSS importée depuis JavaScript, bloquée par la CSP, avait cassé tout le JavaScript du site sans faire échouer un test. Ils ont leur configuration de PHPUnit, `phpunit.browser.dist.xml`, sans DAMA (voir « Pièges en test ») : `make test` ne les lance pas, `make test-browser` les lance, et `make check` comme la CI lancent les deux. Ils durent environ une minute. Un test qui compare les deux configurations (`PhpunitConfigurationTest`) échoue si elles diffèrent ailleurs que par DAMA, l'exclusion du groupe `browser` et la suite de tests : un réglage ajouté à l'une s'ajoute à l'autre. Chromium et chromedriver sont dans l'image de dev et de CI, pas dans celle de prod ; la CI utilise ceux du runner. La console est lue après chaque page et interaction, puis une dernière fois à la fin de chaque test. En cas d'échec, Panther enregistre une capture de la page dans `var/panther/`, publiée en artefact du run par la CI. En local, `var/` est le volume Docker du conteneur `app` : `docker compose cp app:/app/var/panther .` copie les captures sur la machine. Le widget Turnstile charge le vrai script de Cloudflare (clé de test) : `make check`, et donc le hook `pre-push`, ont besoin d'Internet.

PHPStan refuse les appels de débogage (`dump()`, `dd()`, `var_dump()`… : liste dans `phpstan.dist.neon`). Pour un usage légitime, l'ignorer ponctuellement avec `// @phpstan-ignore disallowed.function (raison)`.

| Commande | Outil |
|---|---|
| `make check` | Tous les contrôles de la CI |
| `make fix` | Rector puis PHP CS Fixer, en correction |
| `make test` | PHPUnit sous DAMA, sans les tests navigateur ; `make test f="tests/Functional/Web/LoginTest.php"` pour un fichier ou un dossier |
| `make test-browser` | Tests navigateur, sans DAMA ; `make test-browser f="tests/Browser/SpaceTest.php"` pour un fichier |
| `make phpstan` | PHPStan (niveau 10) |
| `make cs-fixer` / `make cs-fixer-fix` | PHP CS Fixer (règles `@Symfony`) |
| `make rector` / `make rector-fix` | Rector |
| `make audit` | Failles connues des dépendances (`composer audit`, `importmap:audit`) |

La CI (GitHub Actions) lance ces contrôles sur chaque pull request et à chaque push sur `main`, en jobs parallèles : « Lints et analyse », « Tests » et « Tests navigateur » (une partie de `bin/check` chacun, mise en place commune dans `.github/actions/setup-app/action.yml`), plus « Fichiers Compose, scripts et workflows ». Le job « Qualité et tests » attend les trois premiers et n'est vert que s'ils le sont tous : c'est lui que requièrent les rulesets et qu'attend le déploiement. En cas d'échec, « Tests » publie `var/log/test.log` et « Tests navigateur » ses captures avec ce log. Sur une PR vers `main` (release, hotfix), elle construit aussi l'image de prod en parallèle, contrôle sa taille (`bin/check-image-size`) et la scanne avec Trivy, sans la publier (job « Image de production »). Elle fait de même sur une PR vers `develop` qui modifie le `Dockerfile`, celles de Dependabot comprises : le job « Fichiers modifiés » le détecte, et « Image de production » est sauté sur les autres. Ce check est requis par le ruleset de `main`, pas par celui de `develop` : le regarder avant de merger une PR qui touche au `Dockerfile`. Sur `main`, elle la construit, la contrôle, la scanne, puis publie cette même image, sans la reconstruire, et ne la déploie que si tout passe : voir [exploitation.md](exploitation.md#déploiement). Elle ne tourne pas au push sur `develop` : le ruleset de `develop` n'accepte qu'une PR à jour avec la branche et dont les checks requis sont passés, si bien que le commit de merge a déjà été testé par la PR. La seule PR mergée par contournement, celle qui ramène `main` dans `develop`, n'est mergée que si `develop` n'a pas bougé depuis sa CI (voir « Publier une release »).

`make audit` lance `bin/audit`, qui cherche les failles connues dans les dépendances PHP et JS. Il interroge les bases de failles en ligne : il n'est pas dans `make check`, pour qu'une faille publiée du jour au lendemain ne bloque pas une pull request sans rapport. Le workflow GitHub `audit.yml` lance le même script sur chaque pull request qui touche les dépendances, `.trivyignore-third-party.yaml`, `bin/audit` ou le workflow lui-même (liste des chemins : filtre `paths` d'`audit.yml` ; les PR de Dependabot en font partie), et tous les jours à 6 h UTC ou à la demande, sur `main` et sur `develop` : `develop` porte les dépendances de la prochaine release. Filtré par chemins, ce check ne tourne pas sur les autres pull requests : il ne doit jamais être requis par le ruleset, sinon il bloquerait leur merge. Un échec du passage quotidien arrive par email : c'est le signal pour mettre à jour la dépendance concernée. Le passage quotidien scanne aussi avec Trivy la dernière release déployée (`latest`), qui a déjà été vérifiée avant sa publication, et les images tierces épinglées dans `compose.yaml` et `compose.prod.yaml` (PostgreSQL, Redis, exporters de métriques) ; une pull request qui change l'un de ces fichiers, ou les exceptions de `.trivyignore-third-party.yaml`, fait scanner ces dernières : voir [exploitation.md](exploitation.md#scan-des-failles-trivy).

`importmap:audit` interroge l'API GitHub des advisories. Anonyme, la requête est limitée à 60 par heure pour l'adresse IP, que se partagent les runners GitHub : le workflow `audit.yml` passe donc le jeton d'Actions dans `GITHUB_ADVISORIES_TOKEN`. En local, la variable reste vide et la requête anonyme. Le client `github.client` (`config/packages/framework.yaml`), qui sert de client HTTP à AssetMapper, ne l'envoie qu'à `api.github.com` : les téléchargements depuis jsDelivr partent sans lui.

## Pièges en test

Comportements qu'on ne découvre qu'en lançant les tests. Les gestes communs aux tests de l'espace web (connexion, déconnexion, ligne de la liste des comptes, jeton d'un lien reçu par email, jeton CSRF qu'aucune page n'affiche) sont dans `tests/Support/WebTestTrait.php`, ceux des tests navigateur dans `tests/Support/BrowserTestTrait.php`.

- Le champ `cf-turnstile-response` de la connexion et de « mot de passe oublié » est ajouté par le JavaScript du widget : BrowserKit ne l'envoie pas. Passer par `logIn()`, `requestPasswordReset()` ou `submitWithTurnstile()` de `WebTestTrait`. En test, `turnstile.client` répond avec `TurnstileSiteverifyMock` : seul `VALID_TOKEN` passe, tout autre jeton est refusé, sans appel réseau. Comme la clé secrète de test de `.env`, il ne renvoie ni l'hôte ni l'action du formulaire : `TurnstileVerifier` saute alors ces contrôles. Pour les exercer, remplacer `TurnstileVerifier` dans le conteneur par un vérificateur sur une autre clé (voir `TurnstileActionTest`).
- Le serveur web des tests navigateur (Panther) est un autre processus que le test : `loginUser()` et le remplacement d'un service du conteneur n'y ont aucun effet. Se connecter par le formulaire (`logInFromShowcase()`), et compter sur les simulations globales de l'environnement de test : `TurnstileSiteverifyMock` pour Turnstile, `RealtimeFeedMock`, simulation du client HTTP par défaut, qui sert pour le flux GTFS-RT deux passages à venir à chaque quai de chaque ligne en base, et laisse partir sur le réseau toute autre URL, comme sans simulation : un test qui veut une autre réponse remplace `http_client` dans le conteneur. AssetMapper a son propre client, `github.client`, simulé par `GithubApiMock` : l'API GitHub y répond une liste d'advisories vide, toute autre URL part sur le réseau (`importmap:install` tourne en environnement de test dans la CI). La page d'affichage ne télécharge pas le flux : elle lit l'index des passages, sur disque en test (`realtime.cache`), partagé avec le serveur de Panther et gardé d'un test à l'autre. Un test qui lit l'écran ou l'aperçu commence donc par `refreshPassageIndex()` de `DisplayTestTrait`, qui rafraîchit l'index par le flux du client HTTP du conteneur, ou par `removePassageIndex()`. `RealtimeFeedMock` relit les quais de chaque ligne en base : vider l'unité de travail du test (`clear()`) avant de rafraîchir. Les données créées par le test (factories, entity manager) sont visibles du serveur, parce que les tests navigateur tournent sans DAMA (voir le point suivant). À la fin de chaque test, `BrowserTestTrait` lit une dernière fois la console, puis ouvre `about:blank` : rien de la page (préchargement des liens par Turbo, requête en cours, minuteur, iframe) ne tombe sur la base que le test suivant réinitialise. Une erreur arrivée après cette dernière lecture est donc perdue : attendre la réponse d'une requête à contrôler (une recherche de l'autocomplétion, par exemple) avant de conclure. En CI, un échec publie les captures de Panther et `var/log/test.log`, où figure la trace de toute erreur du serveur de test.
- Hors tests navigateur, chaque test tourne dans une transaction que DAMA DoctrineTestBundle (extension de `phpunit.dist.xml`) annule à la fin : la base est construite une fois, avant le premier test, au lieu d'être recréée (drop, create et migrations) avant chaque test d'une classe `#[ResetDatabase]`. Un autre processus ne voit donc pas les données du test, pas plus qu'un sous-processus lancé par le test. Les séquences de PostgreSQL ne sont pas annulées : sous DAMA, les identifiants croissent d'un test à l'autre, et un test ne suppose pas qu'un objet créé a l'id 1. Une transaction ouverte par le code devient un savepoint, dont le commit et le rollback se comportent comme hors test. Le serveur de Panther est un autre processus : les tests navigateur ont donc leur configuration, sans DAMA (`phpunit.browser.dist.xml`), où Foundry remet la base à zéro avant chaque test. Ils ne peuvent pas partager le processus de la suite sous DAMA : ce reset coupe toutes les connexions à la base, dont celle que DAMA garde ouverte. `BrowserTestTrait` fait échouer un test navigateur lancé sous DAMA, avec la commande à lancer.
- La navigation de l'espace contient un formulaire (« Se déconnecter », en POST) : viser le formulaire de la page avec `main form`, pas `form`, qui attrape d'abord celui du header.
- Un jeton CSRF invalide sur une action `#[IsCsrfTokenValid]` lève `InvalidCsrfTokenException`, une exception d'authentification : la réponse est une redirection 302 vers la connexion (`http://localhost/`), pas un 403.
- `loginUser()` réutilise la session du cookie en cours. Pour deux sessions distinctes (un compte et un administrateur, par exemple), vider le cookie jar (`getCookieJar()->clear()`) entre les deux connexions.
- Les rôles en session sont comparés à ceux relus en base : après avoir changé le rôle d'un compte, le relire (`refresh()`) avant `loginUser()`, sinon sa session est déconnectée à la requête suivante.
- La durée d'un lien du reset-password-bundle (`expirationMessageKey|trans`) s'affiche dans la plus grande unité entière : 86 400 s donne « 1 jour », pas « 24 heures ».
- Les limites d'essais (connexion, mot de passe actuel, demandes de réinitialisation, de changement d'email et d'accès, codes d'appairage générés et saisis) partagent en test un stockage en mémoire, `app.rate_limiter.test_storage`, qui ne survit d'une requête à l'autre qu'avec `disableReboot()` (voir `CurrentPasswordThrottlingTest`, `ResetPasswordThrottlingTest` et `TrustedProxiesTest`) ; sans lui, chaque requête repart d'un compteur vide.
- `TRUSTED_PROXIES` est lu au démarrage du noyau et appliqué en statique sur `Request` : pour le fixer dans un test, le définir dans `$_ENV` et `$_SERVER` avant `createClient()`, puis remettre la valeur d'origine et `Request::setTrustedProxies([], 0)` dans `tearDown()` (voir `TrustedProxiesTest`). Le client de test envoie ses requêtes depuis `127.0.0.1`, avec l'hôte `localhost`.
- Les tests des pages d'erreur (`ErrorPagesTest`) tournent avec un noyau sans debug, dont le conteneur (`var/cache/test/App_KernelTestContainer.php`) n'est jamais reconstruit : après un changement de configuration ou de service, vider le cache (`make cc`). Les templates, eux, sont relus (`twig.auto_reload` en test).
- Les cookies de l'écran d'affichage sont `Secure` en HTTPS, comme en prod, et BrowserKit ne renvoie un cookie `Secure` qu'en HTTPS : créer le client avec `self::createClient(server: ['HTTPS' => 'on'])` (voir `DisplayPairingTest`).
- Le conteneur de dev ne reconstruit que son cache de dev. Les caches de test et de prod (`var/cache/test`, `var/cache/prod`) peuvent dater d'avant l'ajout d'un bundle ou d'une config : un test qui devrait échouer reste vert, et une commande `--env=prod` répond « Container extension "…" is not registered ». Après un changement de bundle ou de config propre à un environnement, lancer `make cc` avant toute commande `--env=…` ou tout test qui en dépend : il supprime ces caches avec celui de dev.
- Symfony juge son cache de dev à jour en comparant les dates des fichiers à la seconde près. Un `git switch` suivi d'un `git pull`, avec une page ouverte qui relance des requêtes (un aperçu, par exemple), peut recompiler le conteneur sur l'ancien code dans la même seconde que l'écriture du nouveau : le cache reste alors périmé, avec par exemple « Too few arguments to function …::__construct() ». Remède : `make cc`.
- Un pool de cache `cache.adapter.array` est vidé à chaque requête (`kernel.reset`), même avec `disableReboot()`. Les demandes d'appairage (`display_pairing.cache`) restent donc sur disque en test : un appairage enchaîne plusieurs requêtes.
- En test, le cookie de session s'appelle `MOCKSESSID` et son domaine vaut `''`, alors que `assertResponseNotHasCookie()` cherche par défaut un domaine `null` : l'assertion passe même quand une session s'ouvre. Pour vérifier qu'une page n'ouvre pas de session, vérifier qu'elle ne pose aucun cookie (`self::assertSame([], $client->getResponse()->headers->getCookies())`).
- `UserFactory::new()->pending()` crée un compte en attente : la factory écrit le mot de passe directement, `setPassword()` refusant `null`.
- `MockClock` lit une date donnée en texte en UTC, et `mockTime()` sans argument fige l'heure en UTC, alors que PHP tourne en `Europe/Paris` (voir [Fuseau horaire](architecture.md#fuseau-horaire)) : passer le fuseau de PHP (`new MockClock(self::NOW, date_default_timezone_get())`, `mockTime(new \DateTimeImmutable())`), sinon l'horloge simulée est décalée d'une ou deux heures par rapport aux dates des tests et des entités. Les tests du fuseau (`TimezoneTest`, et celui de l'horloge de l'écran dans `DisplayPairingTest`) échouent hors de l'image si `date.timezone` n'est pas réglé.
- La suite échoue sur toute dépréciation levée pendant un test, y compris celles qu'une dépendance émet depuis son propre code (`ignoreIndirectDeprecations="false"` dans `phpunit.dist.xml`) : Doctrine signale depuis ses méthodes internes même un appel écrit dans `src/`, comme un sens de tri en chaîne passé à `orderBy()`. doctrine/deprecations n'affiche qu'une occurrence par lien de dépréciation sur toute la suite (`orderBy()` et `addOrderBy()` partagent le même), quel que soit le nombre d'appels : la suite ne repasse qu'une fois tous les appels corrigés, à chercher à partir de la méthode publique que nomme le message. Une dépréciation levée à la compilation du conteneur (une option de bundle absente, par exemple) n'apparaît qu'avec un cache vide, comme en CI : lancer `make cc` avant de conclure qu'il n'en reste plus.

## Mettre à jour les dépendances

1. Regarder d'abord ce qui bouge : `make composer c='update "symfony/*" --dry-run'` (ou les paquets visés). Un motif comme `symfony/*` attrape aussi les paquets en contrainte `^` (UX, maker-bundle), qui peuvent changer de version mineure.
2. Lancer la mise à jour sans `--dry-run`. `bump-after-update` est activé : Composer remonte les contraintes de `composer.json` aux versions installées.
3. `make composer c="recipes"` liste les recipes à mettre à jour. Chacune se met à jour avec `make composer c="recipes:update <paquet>"`. Flex refuse de tourner tant que l'index git contient des changements : committer entre deux.
4. Finir par `make audit` puis `make check`.

Retirer un paquet se fait par `make composer c="remove <paquet>"`, qui retire aussi sa recipe (config, entrée de `config/bundles.php`). Exception : `dama/doctrine-test-bundle`, dont la recipe est dans `recipes-contrib`, que le projet n'autorise pas (`allow-contrib`) ; son bundle (`config/bundles.php`) et son extension (`phpunit.dist.xml`) ont été déclarés à la main et se retirent de même.

Dependabot (`.github/dependabot.yml`) ouvre chaque semaine, le dimanche à 8 h (heure de Paris), des PR vers `develop` groupées par écosystème : paquets Composer, image de base du `Dockerfile` (étiquette et digest), images tierces de `compose.yaml` et `compose.prod.yaml` (étiquette et digest : PostgreSQL, Redis, exporters de métriques) et Actions des workflows et des actions locales de `.github/actions/` (épinglées par SHA, version en commentaire). Une vérification se lance aussi à la main, après une alerte de Trivy par exemple : sur GitHub, Insights → Dependency graph → Dependabot, cliquer sur le fichier surveillé (`compose.yaml` pour PostgreSQL et Redis, `compose.prod.yaml` pour les exporters, `Dockerfile`, `composer.json`, un workflow), puis « Check for updates ». GitHub attend quelques jours après la sortie d'une version avant de la proposer : son journal dit alors « Skipping tag … due to cooldown period ». Pour une faille urgente, mettre à jour la référence à la main (exploitation.md, « Scan des failles (Trivy) »). Les mises à jour mineures et correctives sont groupées, une version majeure arrive seule. Une PR de Dependabot se traite comme une branche `chore/` : la récupérer, lancer `make check`, mettre à jour à la main les recipes Flex si besoin (étape 3), puis merger. Une PR qui change le digest de l'image de base retire aussi les éventuels `apk upgrade` provisoires de la stage `base` dont la nouvelle image livre déjà la version corrigée : la commande de vérification est dans leur commentaire (exploitation.md, « Scan des failles (Trivy) », étape 3). Restent à la main : les montées mineures et majeures des paquets `symfony/*`, Symfony UX et maker-bundle compris (ignorées par Dependabot, procédure ci-dessus ; leurs correctifs arrivent par Dependabot), la version majeure de PostgreSQL (ignorée par Dependabot : elle demande de migrer les données du volume ; à changer dans l'étiquette de l'image de `compose.yaml`, dans `serverVersion` des `DATABASE_URL` et dans `POSTGRES_VERSION` du `Dockerfile`, que `bin/check-compose` vérifie ; le client 16 vient du dépôt d'Alpine 3.24, à retirer de son `apk add` dès que l'Alpine de l'image de base fournit la nouvelle version), Mailpit, les images d'outils de `bin/check-scripts`, et l'importmap (`make console c="importmap:outdated"`).

Une PR Composer de Dependabot peut mélanger deux versions mineures de Symfony : il met à jour `composer.lock` sans Flex, donc sans lire `extra.symfony.require`, et les composants installés en dépendances indirectes passent à la version mineure suivante. Le contrôle « Versions de Symfony » de `bin/check` échoue alors et les nomme. Ne pas merger cette PR ni la corriger : la fermer, puis refaire la mise à jour par Flex sur une branche `chore/`, avec `make composer c="update"` et les étapes ci-dessus.

Un `require` ou un `update` fait resynchroniser par Flex les paquets Symfony UX : `importmap.php` gagne les CSS Bootstrap de tom-select et perd son `declare(strict_types=1)`. Quand le paquet n'apporte pas de JavaScript, annuler ce changement avec `git checkout importmap.php` : le contrôle « Importmap » de `bin/check` le refuse sinon.

## Migrations

`make migration` génère une migration à partir des entités, `make migrate` l'applique (voir aussi `CODING_STANDARDS.md`).

En prod, `bin/deploy` passe les migrations avec la nouvelle image, pendant que l'ancien code sert encore, puis remplace les conteneurs ([exploitation.md](exploitation.md#bindeploy)). L'ancien code tourne donc sur le nouveau schéma le temps du remplacement (jusqu'à 5 minutes pour le worker, remplacé une fois `app` en bonne santé), et un retour arrière le fait tourner sur le schéma migré jusqu'au déploiement suivant. Les migrations suivent donc la règle expand/contract ([ADR 0009](adr/0009-migrations-expand-contract.md)) : une migration ne fait qu'ajouter, et ce qui casserait l'ancien code attend une release suivante :

- ajouter une colonne nullable (ou avec une valeur par défaut), puis la rendre obligatoire dans une release suivante ;
- renommer en deux temps : ajouter la nouvelle colonne et y recopier les données, puis supprimer l'ancienne dans une release suivante, une fois le code passé à la nouvelle ;
- supprimer une colonne ou une table dans une release suivante, une fois en prod le code qui ne s'en sert plus.

Toutes les migrations en attente passent dans une seule transaction (`all_or_nothing`) : si l'une échoue, le lot entier est annulé.

Les migrations gardent le `down()` que génère le maker, mais ni le déploiement ni le retour arrière ne l'exécutent : il n'est ni maintenu ni testé. Le schéma ne fait qu'avancer : revenir au-delà de la release précédente, ou sur une migration qui n'a pas suivi la règle, passe par la restauration du dump pris avant migration ([exploitation.md](exploitation.md#retour-arrière)).

## Environnement de prod (local)

```bash
cp .env.prod.local.example .env.prod.local   # puis renseigner les valeurs
make down                                    # libère le port 80 du dev
make prod-up
```

Les secrets de la prod réelle (serveur) ne suivent pas ce modèle : voir [exploitation.md](exploitation.md#secrets).

La prod locale construit l'image depuis les sources (`compose.prod-local.yaml` remet le `build`), sous le nom `ghcr.io/v-gael/stopcast:local` (`IMAGE_TAG=local`, fixé par le `Makefile`). La prod réelle ne construit rien : elle tire de GHCR l'image construite par la CI, étiquetée par le SHA du commit ([exploitation.md](exploitation.md#déploiement)).

La prod locale tourne sur `http://localhost/`, en HTTP seul, sans TLS ni redirection : sur le serveur, le TLS est terminé par Cloudflare et le trafic arrive par Cloudflare Tunnel (`cloudflared`) sur le réseau Docker externe `edge`, où `app` répond sous l'alias `stopcast-app` sans publier de port (`compose.prod.yaml`, [ADR 0006](adr/0006-hebergement.md)). En local, `compose.prod-local.yaml` publie le port 80 et fait de `edge` un réseau local créé par Compose. La prod locale ne teste donc ni le HTTPS ni le tunnel.

Comme en prod, `app` et les workers tournent sous `www-data`, sans capacités Linux superflues ([exploitation.md](exploitation.md#utilisateur-et-capacités)) : `docker compose exec` y ouvre une session `www-data`, qui n'écrit que dans `var/` et `/tmp`.

La prod locale sert l'appli en mode worker de FrankenPHP, comme la prod, alors que le dev reste en mode classique : tester en prod locale tout changement qui garde un état dans un service ([architecture.md](architecture.md#mode-worker-en-prod)). Les logs de `app` (`make prod-logs`) montrent au démarrage les workers lancés sur `public/index.php`.

La prod locale lance aussi un `worker`, un `realtime-worker`, un `redis` et le service `backup`, sur un dépôt restic local (`RESTIC_REPOSITORY=/srv/restic`, volume `restic_local`). Comme en prod, `.env.prod.local` doit définir `REDIS_PASSWORD`, `MAILER_DSN`, `MAILER_FROM`, `MAILER_REPLY_TO`, `TURNSTILE_SITE_KEY` et `TURNSTILE_SECRET_KEY`, sinon `compose.prod.yaml` refuse de démarrer ; `MAILER_DSN=null://null`, la valeur de `.env.prod.local.example`, n'envoie aucun mail. `make prod-logs` suit `app` et les workers. La CI ne lance pas de worker.

`make prod-verify` (`bin/prod-verify`) contrôle l'image de prod, ce que ni `make check` ni la CI ne font avant `main`, hormis le build et la taille, que la CI contrôle aussi sur toute PR vers `main` et sur une PR vers `develop` qui modifie le `Dockerfile` : à lancer quand une modification touche le `Dockerfile`, un fichier Compose, `frankenphp/`, `bin/deploy` ou `ops/`. Il vérifie d'abord, par `bin/check-env`, que `.env.prod.local` définit les variables de `.env.prod.local.example`, par leur nom seulement, sans lire ni afficher de valeur : il liste d'un coup celles qui manquent, et ne s'arrête que sur celles que les fichiers Compose exigent (`${NOM:?…}`), absentes ou vides. Il construit ensuite l'image `local`, vérifie sa taille par `bin/check-image-size` (somme des couches, plafond `MAX_IMAGE_MB` en tête du script, le même que dans la CI), la déploie par `bin/deploy` (migrations comprises), contrôle `app`, `worker` et `realtime-worker` (`www-data`, capacités, `no-new-privileges`, fuseau, version de PHP masquée, mode worker, écriture dans `var/`, aucun redémarrage des workers), puis lance `bin/smoke-test http://localhost`. Il passe tous les contrôles avant de conclure et arrête la prod locale à la fin, volumes gardés ; `bin/prod-verify --keep` la laisse tourner pour inspecter. Comme `make prod-up`, il demande le dev arrêté.

Dev, prod locale et CI locale sont trois projets Docker Compose distincts (`stopcast`, le nom du dossier, puis `stopcast-prod`, `stopcast-ci`), avec chacun leurs conteneurs et leur base : `make prod-reset` ou `make ci-down` ne touchent jamais aux données de dev. Le dev et la prod locale publient tous deux le port 80 : arrêter l'un (`make down` ou `make prod-down`) avant de lancer l'autre. La CI locale (`make ci-run`) ne publie aucun port et peut tourner pendant le dev ; elle repart à chaque fois d'une base vierge.

Depuis le renommage du projet en Stopcast, les projets Compose et l'image de dev portent le nouveau nom (`stopcast-prod`, `stopcast-ci`, image `stopcast-dev`, et `stopcast` pour le dev une fois le dossier renommé) : Compose crée de nouveaux conteneurs et de nouveaux volumes, et la base de dev repart vide. `make up`, `make migrate` et `make import` la recréent, puis `make fixtures` la remplit (le compte de dev devient `admin@stopcast.local`). Les conteneurs, volumes et l'image de l'ancien nom restent sur la machine : `docker compose ls -a` et `docker image ls` les montrent, `docker compose -p <ancien projet> down -v` et `docker image rm <ancienne image>` les suppriment.

## Proxy et hôtes de confiance

Deux variables d'environnement disent à Symfony ce qu'il peut croire des en-têtes de la requête (`config/packages/framework.yaml`) :

- `TRUSTED_PROXIES` : adresses IP ou plages CIDR des proxys placés devant l'application, séparées par des virgules. Quand la requête vient de l'un d'eux, Symfony lit l'IP du client, le protocole (HTTPS), l'hôte et le port dans `X-Forwarded-For`, `X-Forwarded-Proto`, `X-Forwarded-Host` et `X-Forwarded-Port`. Sans cela, il voit l'IP du proxy : la limite d'essais à la connexion (par identifiant + IP) mettrait tous les utilisateurs dans le même compteur, les logs perdraient l'IP réelle et l'application, servie en HTTP derrière le proxy, générerait des liens en `http://`. Vide par défaut : aucun proxy, ces en-têtes sont ignorés. `CF-Connecting-IP` n'est jamais lu.
- `TRUSTED_HOSTS` : hôtes acceptés dans l'en-tête `Host` (ou `X-Forwarded-Host` venant d'un proxy de confiance), en expressions régulières séparées par des virgules ; tout autre hôte reçoit une 400. Les liens des emails (réinitialisation du mot de passe, invitation) sont construits pendant la requête à partir de cet hôte : sans liste, un `Host` forgé produirait un lien vers un domaine piégé. Ancrer chaque motif (`^…$`) : `localhost` seul accepterait aussi `localhost.piege.example`. Vide, tout hôte est accepté.

Valeurs par environnement :

| Environnement | `TRUSTED_PROXIES` | `TRUSTED_HOSTS` |
|---|---|---|
| `.env` (tests compris) | vide | `localhost` et `127.0.0.1` |
| `.env.dev` | vide | `localhost` et toute adresse IPv4, pour un appareil du réseau local |
| Prod (`compose.prod.yaml`, depuis `.env.prod.local`) | plage du réseau `edge` (`172.30.0.0/24` sur le serveur) | domaine servi (`stopcast.gaelv.com`) et `localhost`, que le healthcheck interroge (`curl http://localhost/health`) |

`compose.prod.yaml` passe les deux variables aux services `app` et `worker` : une valeur vide dans `.env.prod.local` l'emporte sur celle de `.env`, et désactive donc la vérification de l'hôte.

## Conventions

- Règles de code vérifiées en relecture, en plus de `make check` : [CODING_STANDARDS.md](../CODING_STANDARDS.md).
- Commits au format [Conventional Commits](https://www.conventionalcommits.org/), en anglais.
- Gitflow : branches créées depuis `develop`, mergées en `--no-ff` ; `main` ne reçoit que les releases (`release/X.Y.Z`) et les correctifs urgents (`hotfix/X.Y.Z`, créée depuis `main`). Le préfixe suit le type du commit principal : `feature/<nom>` pour une fonctionnalité, `fix/<nom>` pour une correction, `chore/<nom>` pour l'outillage et l'entretien.
- Quand `develop` avance pendant qu'une PR est ouverte, fusionner `develop` dans la branche en local, puis pousser : relancer un check de la PR ne suffit pas, il réutilise l'ancien commit de fusion avec `develop`.

### Publier une release

Les versions suivent [SemVer](https://semver.org/lang/fr/), étiquetées `vX.Y.Z` sur `main`. Tant que la version est en `0.x` : le mineur monte pour une fonctionnalité ou un changement incompatible (`0.1.0` → `0.2.0`), le patch pour des corrections seules (`0.1.0` → `0.1.1`).

Merger sur `main` met en production ([exploitation.md](exploitation.md#déploiement)). Depuis `develop` à jour :

```sh
git switch -c release/X.Y.Z
git push -u origin release/X.Y.Z
gh pr create --base main --title 'chore(release): vX.Y.Z' --body '<résumé de la release>'
```

Sur une PR vers `main`, la CI construit aussi l'image de prod, contrôle sa taille et la scanne avec Trivy, sans la publier (job « Image de production »). La CI passée, merger la PR avec un commit de merge : c'est le seul geste. La CI de `main` déploie, puis son job `release` lit la version dans le message du commit de merge (`bin/release-version`), pose le tag annoté `vX.Y.Z` sur ce commit, ajoute l'étiquette `vX.Y.Z` à son image sans la reconstruire et publie la release GitHub avec ses notes générées.

```sh
gh pr merge --merge release/X.Y.Z
```

Si le job `release` échoue après un déploiement réussi, le relancer depuis l'onglet Actions (`gh run rerun <id> --failed`) : un tag déjà posé sur ce commit est gardé, l'étiquette d'image refaite, la release créée si elle manque. Si le tag existe sur un autre commit, le job échoue sans rien modifier. Pour remplacer les notes générées : `gh release edit vX.Y.Z --notes-file <fichier>`.

Si la branche de release a reçu des commits, les ramener ensuite dans `develop` par une PR de `main` vers `develop`, mergée avec un commit de merge. Sinon, il n'y a rien à ramener.

```sh
gh pr create --base develop --head main --title 'chore(release): merge vX.Y.Z into develop' --body 'Back-merge of vX.Y.Z.'
```

Le ruleset de `develop` exige une PR à jour avec la branche, ce qu'une PR dont la tête est `main` ne peut pas être. Pour la merger :

1. Ne pas cliquer sur « Update branch » : ce bouton fusionnerait `develop` dans `main`, qui ne reçoit que des releases et des hotfixes, et un push sur `main` déploie.
2. Attendre que les trois checks requis par le ruleset soient verts : « Qualité et tests », « Titre de PR » et « Fichiers Compose, scripts et workflows ». Un check rouge se corrige comme sur toute PR, le contournement ne sert pas à passer outre.
3. Vérifier que `develop` n'a pas bougé depuis l'ouverture de la PR : la CI a testé la fusion de `main` dans le `develop` de ce moment-là. `gh pr view <n> --json createdAt --jq .createdAt` donne l'ouverture, `git fetch origin develop && git log -1 --format=%cI origin/develop` la date du dernier commit de `develop`, qui doit être antérieure. Sinon, une relance de la CI ne suffit pas (elle réutilise l'ancien commit de fusion, voir « Conventions ») : fermer la PR et en ouvrir une nouvelle par la même commande, qui refait le commit de fusion, puis reprendre à l'étape 2.
4. Merger par le menu du bouton de merge : « Create a merge commit » coché, puis « Bypass requirements ». Le ruleset de `develop` réserve ce contournement au rôle Admin du dépôt.

Les notes listent les PR mergées depuis la release précédente, rangées par `.github/release.yml` en Fonctionnalités, Corrections, Sécurité et Maintenance. GitHub ne les trie que par labels : `label-release-notes.yml` pose le label d'après le titre de chaque PR.

| Titre de la PR | Label | Catégorie |
|---|---|---|
| `chore(release): …` | `release` | Aucune, exclue des notes |
| type ou scope `security` | `security` | Sécurité |
| `feat…` | `enhancement` | Fonctionnalités |
| `fix…` | `bug` | Corrections |
| Le reste | Aucun | Maintenance |

Le même workflow fait échouer, par son check « Titre de PR » (`bin/check-pr`), une PR qui sort du cycle :

| Base | Branche source | Titre exigé |
|---|---|---|
| `main` | `release/X.Y.Z` | Exactement `chore(release): vX.Y.Z` |
| `main` | `hotfix/X.Y.Z` | `fix: …` ou `fix(<scope>): …`, sans `!` |
| `main` | Toute autre | Refusée |
| `develop` | `main` | Exactement `chore(release): merge vX.Y.Z into develop`, `vX.Y.Z` étant un tag existant |
| Toute autre | Toute autre | [Conventional Commits](https://www.conventionalcommits.org/) avec un type du dépôt (`feat`, `fix`, `docs`, `chore`, `refactor`, `test`, `build`, `ci`, `style`, `revert`, `perf`, `security`), ou `Revert "<titre conforme>"` posé par le bouton Revert de GitHub |

Pour une `release/X.Y.Z` ou une `hotfix/X.Y.Z`, `X.Y.Z` est une version SemVer sans préfixe, le tag `vX.Y.Z` n'existe pas encore et la version dépasse le plus grand tag `v*` ; pour un hotfix, seul le patch monte. Sans aucun tag, toute version passe. Pour essayer un titre en local : `PR_BASE=main PR_HEAD=release/0.3.0 PR_TITLE='chore(release): v0.3.0' bin/check-pr < /dev/null` (les tags, un par ligne, sur l'entrée standard). Le check est requis par les rulesets de `main` et `develop`.

Ce workflow se déclenche en `pull_request_target`, donc depuis sa version sur la branche par défaut, `main`, et il y prend aussi `bin/check-pr` : une modification de l'un ou de l'autre n'agit qu'une fois mergée sur `main`. GitHub bloque par défaut cet événement sur les dépôts publics : une règle du dépôt (Settings → Actions → Policies, « Label de release : pull_request_target ») l'autorise pour ce seul workflow. Sans elle, il échoue au démarrage (`startup_failure`) et le check « Titre de PR », requis, reste en attente sur toutes les PR. Si le workflow change de nom de fichier, mettre à jour le chemin dans la règle.

### Corriger la prod en urgence

Un correctif qui ne peut pas attendre la prochaine release part de `main`, pas de `develop`, pour ne livrer que lui. Sa version est le dernier tag, patch augmenté (`v0.2.1` → `0.2.2`) :

```sh
git fetch origin --tags
git switch -c hotfix/X.Y.Z origin/main
# correctif et commits
git push -u origin hotfix/X.Y.Z
gh pr create --base main --title 'fix: <description>' --body '<le problème en prod et le correctif>'
```

Le titre `fix: …` (ou `fix(<scope>): …`, dont `fix(security): …`) range le correctif dans les notes de la version. La CI passée, merger la PR avec un commit de merge : la CI déploie, puis publie la release `vX.Y.Z` comme ci-dessus. Ramener ensuite le correctif dans `develop`, toujours, par la PR `chore(release): merge vX.Y.Z into develop`, mergée avec un commit de merge par contournement du ruleset, sans « Update branch » (voir « Publier une release »).

Si une `release/*` est ouverte pendant le hotfix, y fusionner `origin/main` puis pousser, pour que la CI de la PR de release reteste le tout : `git switch release/A.B.C && git fetch origin && git merge origin/main && git push`.
