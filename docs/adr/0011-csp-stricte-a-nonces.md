# CSP stricte à nonces, bloquante

Statut : accepté.

Le site envoie une Content Security Policy bloquante (`config/packages/nelmio_security.yaml`), sans liste blanche large ni `'unsafe-inline'` :

- `default-src`, `script-src`, `style-src`, `connect-src`, `font-src` et `form-action` sur `'self'` ; `img-src` ajoute `data:` ;
- `frame-ancestors 'none'` et `X-Frame-Options: DENY` : le site ne s'affiche pas dans un cadre, sauf les routes `_frameable` (aperçus de la page d'affichage, écran de la vitrine), que `SameOriginFramingListener` ouvre au site lui-même ;
- un nonce par réponse, ajouté à `script-src` et `style-src` sur les pages qui appellent `csp_nonce()` (`base.html.twig`) ;
- `https://challenges.cloudflare.com` en `script-src` et `frame-src`, pour le widget Turnstile ([ADR 0004](0004-captcha-turnstile.md)) ; en dev seulement, `https://cdn.jsdelivr.net` en `script-src`, pour le hot reload de FrankenPHP ;
- ni en-tête `X-Content-Security-Policy` des navigateurs d'avant CSP 1.0 (`compat_headers: false`), ni `'unsafe-inline'` de repli pour les navigateurs sans CSP 2 (`level1_fallback: false`).

Le site gère des comptes et sert des pages publiques. Une injection de HTML qui passerait la protection de Twig ne doit pas pouvoir exécuter de script ni modifier le style de la page.

## Options écartées

- **CSP en mode `report-only`** : elle signale les violations sans les bloquer, et ne protège donc de rien.
- **`'unsafe-inline'` pour `style-src`**, le relâchement le plus courant : les attributs `style` faciliteraient la mise en page, mais une injection pourrait alors masquer ou imiter des éléments de la page.
- **Hachés des scripts en ligne** au lieu d'un nonce : chaque modification de script changerait la politique.

## Conséquences

- Aucun attribut `style` dans le HTML. Les valeurs calculées (couleurs des lignes, angle du compte à rebours) passent par le CSSOM depuis un contrôleur Stimulus ; les valeurs fixes passent par des classes, écrites en entier pour que Tailwind les trouve. Le QR code (`QrCodeSvg`) n'a ni dimensions ni style : la feuille de style lui donne sa taille. La grille des passages a autant de lignes qu'un écran a de passages (`DisplayGridTest`).
- Les feuilles de style sont liées par un `<link>`, jamais importées en JavaScript : AssetMapper remplace un import de CSS par un module `data:` que `script-src 'self'` bloque, ce qui fait tomber tout le JavaScript de la page (`NoCssImportedFromJavaScriptTest`, [développement](../developpement.md#front--twig-et-tailwind)).
- Turbo lit le nonce de la page (`<meta name="csp-nonce">`) pour sa barre de progression et les scripts qu'il réexécute. Après une visite Turbo, le document garde la CSP de la première page : un script en ligne d'une page suivante est refusé, et passe donc par un contrôleur Stimulus.
- Les emails ne sont pas concernés : leurs styles sont en ligne, les clients mail ignorant les feuilles de style.
- Les tests navigateur échouent sur toute violation CSP signalée dans la console de Chrome ; BrowserKit n'exécute pas la CSP.
