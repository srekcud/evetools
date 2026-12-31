# Mise en production

## Vue d'ensemble

```
git tag V0.14 && git push origin V0.14
        │
        ▼
Release (.github/workflows/release.yml)
  0. release-notes : RELEASE_NOTES.txt contient une section pour la version
  1. ci       : suites Unit, Integration et Functional (ci.yml réutilisé)
  2. images   : base (pull, ou build + push si le tag n'existe pas) → app → proxy, push sur ghcr.io/srekcud/evetools-{app,proxy}:V0.14
  3. deploy   : environnement GitHub "production", ssh vers le serveur
  4. github-release : GitHub Release du tag, notes générées depuis le tag V* précédent (PR groupées par label, .github/release.yml)
        │
        ▼
Serveur : bin/deploy V0.14 (commande forcée de la clé SSH)
  checkout du tag → pull des images → pg_dump → arrêt des services applicatifs (page de maintenance)
  → up de l'infra (postgres, rabbitmq, redis, recréés seulement si leur définition a changé)
  → migrations dans un conteneur jetable → démarrage des services applicatifs (attente healthcheck) → proxy
```

Aucun build sur le serveur. Une image par version : revenir en arrière consiste à redéployer un tag précédent.

## Déployer

- **Avant le tag** : ajouter en tête de `frontend/public/RELEASE_NOTES.txt` une section `Version 0.14 (AAAA-MM-JJ)`, rédigée pour les joueurs (lien « Release notes » du bas de page). Sans elle, le job `release-notes` échoue et rien n'est construit. La version affichée dans l'app vient du tag (`VITE_APP_VERSION`), sans fichier à modifier.
- **Nouvelle version** : `git tag V0.14 && git push origin V0.14`. Le déploiement ne part que si la CI et le build des images sont verts.
- **Redéployer / revenir à une version déjà construite** : Actions → Release → *Run workflow*, `version = V0.13`. Pas de rebuild.
- **Depuis le serveur, sans GitHub** : `make deploy VERSION=V0.14` (ou `bin/deploy V0.14`).

- **GitHub Release** : créée par le job `github-release` après un déploiement réussi, sur push de tag uniquement (ni après un échec, ni sur *Run workflow*). Une release qui existe déjà pour le tag, brouillon écrit à la main compris, est gardée telle quelle. Les PR sont rangées par label (`feature`/`enhancement`, `bug`, `ux`, `tech-debt`/`infra`/`perf`) ; une PR sans label tombe dans *Other changes*.

Si l'environnement `production` a un *required reviewer*, le job `deploy` attend une validation dans l'onglet Actions.

## Image de base

`Dockerfile.base` (FrankenPHP, extensions PHP, Composer) est publiée sur `ghcr.io/srekcud/evetools-base:<empreinte>-<AAAAMM>` : `<empreinte>` = 12 premiers caractères du SHA-256 de `Dockerfile.base`, `<AAAAMM>` = mois UTC du build (`bin/base-image-tag`).

- Le job `images` fait `docker manifest inspect` du tag : s'il existe, `docker pull` (étape « Pull the base image ») ; sinon `docker build --pull` puis `docker push` (étape « Build and push the base image »).
- La base est donc reconstruite quand `Dockerfile.base` change, et au plus une fois par mois sinon, ce qui récupère les correctifs d'Alpine et de FrankenPHP sans workflow planifié.
- Une release sans changement de base réutilise les mêmes couches : `bin/deploy` ne télécharge que les couches applicatives.
- L'image app se construit avec `--build-arg BASE_IMAGE=<tag ci-dessus>` ; sans argument, `FROM evetools-base:latest` (`make base-build` puis `docker compose build app`, inchangé en local).
- Les anciens tags de base restent dans GHCR : les supprimer à la main (Packages → evetools-base) quand ils s'accumulent.

## Ce que fait `bin/deploy`

| Étape | Échec |
|---|---|
| Vérifie le format `V<maj>.<min>[.<patch>]`, prend un verrou (`.deploy.lock`) | arrêt, rien n'est touché |
| `git checkout` du tag (compose et scripts alignés sur la version) | arrêt, rien n'est touché (ex. modifications locales sur le serveur) |
| `docker pull` des deux images | arrêt, rien n'est touché |
| `pg_dump` (format custom) dans `$BACKUP_DIR` (défaut `~/backups/evetools`), 10 derniers gardés (`BACKUPS_KEPT`) | arrêt, rien n'est touché |
| Classement des services d'après `docker compose config` : image `evetools-app` = services applicatifs (`app`, `worker`, `worker-on-demand`, tout futur worker), image `evetools-proxy` = proxy, le reste = infra. Aucune liste en dur | arrêt, rien n'est touché (aucun service n'utilise l'image `evetools-app`) |
| Arrêt de tous les services applicatifs dont un conteneur existe : le proxy sert `maintenance.html` | — |
| `up -d --wait` des services d'infra, sans `--force-recreate` : Compose ne recrée qu'un conteneur dont la configuration a changé, le log dit `==> infra <service>: recreated\|created\|unchanged` | sort en erreur, le site reste en maintenance |
| `doctrine:migrations:migrate` avec la nouvelle image, conteneur `--rm` | redémarre les anciens conteneurs applicatifs qui existaient, affiche le chemin de la sauvegarde, sort en erreur |
| `up --force-recreate --wait` de tous les services applicatifs (healthchecks, un nouveau service est créé ici), puis `proxy` | sort en erreur, le site reste en maintenance : voir *Rollback* |
| Écrit la version dans `.deployed-version`, purge les images orphelines | — |

Recréer `postgres` coupe la base quelques secondes : cela arrive pendant la maintenance, après la sauvegarde.

Recréer `rabbitmq` (changement de sa définition dans `docker-compose*.yml`) : files, exchanges et messages sont durables, mais RabbitMQ range ses données sous son nom de nœud, par défaut le hostname du conteneur, qui change à chaque recréation. Sans `hostname:` fixe dans le compose, le nouveau conteneur repart d'un nœud vide : Symfony redéclare les files, les messages encore en file sont perdus. Vider les files avant un changement de définition de `rabbitmq`, ou fixer le hostname.

Une migration Doctrine sur PostgreSQL tourne dans une transaction, mais plusieurs migrations d'un même déploiement ne sont pas atomiques entre elles : après un échec, la base peut contenir une partie des migrations.

## Rollback

1. Code seul (migrations compatibles avec l'ancienne version) : redéployer le tag précédent (*Run workflow* ou `bin/deploy V0.13`).
2. Schéma incompatible : restaurer la sauvegarde prise avant le déploiement, puis redéployer le tag précédent.

```bash
export APP_VERSION=$(cat .deployed-version)
PROD="docker compose -f docker-compose.yaml -f docker-compose.prod.yml"
$PROD stop worker worker-on-demand app
$PROD exec -T postgres sh -c 'pg_restore -U "$POSTGRES_USER" -d "$POSTGRES_DB" --clean --if-exists' < ~/backups/evetools/<fichier>.dump
bin/deploy V0.13
```

## Commandes manuelles en prod

`docker-compose.prod.yml` exige `APP_VERSION` :

```bash
export APP_VERSION=$(cat .deployed-version)
docker compose -f docker-compose.yaml -f docker-compose.prod.yml logs -f worker
docker compose -f docker-compose.yaml -f docker-compose.prod.yml exec app php bin/console <commande>
```

Le plan stocké des projets industriels (`stored_plan.cache`) n'est invalidé ni par `app:seed-rig-categories` ni par un réimport forcé de la même build SDE : le vider après l'une de ces deux commandes.

```bash
docker compose -f docker-compose.yaml -f docker-compose.prod.yml exec app php bin/console cache:pool:clear stored_plan.cache
```

## Mise en place (une fois)

### Serveur

Prérequis : Docker Compose ≥ 2.17 (`up --wait-timeout`), `flock` (util-linux), le checkout git actuel avec son `.env` et `config/jwt/*.pem`. Le `git fetch` lancé par la commande forcée n'a ni agent SSH ni saisie de passphrase : le dépôt étant public, `git remote set-url origin https://github.com/srekcud/evetools.git` suffit. Les clés JWT ne sont plus dans l'image : elles sont montées en lecture seule depuis `./config/jwt`.

1. Mettre le checkout sur une version qui contient `bin/deploy` : `git fetch --tags && git checkout V0.14`.
2. Générer une clé dédiée (sur un poste, pas sur le serveur) : `ssh-keygen -t ed25519 -N '' -C evetools-deploy -f evetools_deploy`.
3. Dans `~/.ssh/authorized_keys` de l'utilisateur propriétaire du checkout, la clé publique avec une commande forcée :
   ```
   command="/chemin/vers/evetools/bin/deploy",restrict ssh-ed25519 AAAA... evetools-deploy
   ```
   Cette clé ne peut rien faire d'autre que lancer `bin/deploy` avec une version validée.
4. Récupérer l'empreinte d'hôte : `ssh-keyscan -t ed25519 <host>`.
5. Swap de 2 Go (sans swap, un pic mémoire tue un conteneur au lieu de ralentir) :
   ```
   sudo fallocate -l 2G /swapfile
   sudo chmod 600 /swapfile
   sudo mkswap /swapfile
   sudo swapon /swapfile
   echo '/swapfile none swap sw 0 0' | sudo tee -a /etc/fstab
   free -h
   ```
   `free -h` doit afficher 2,0Gi sur la ligne `Swap`.

### GitHub

- Environnement `production` (Settings → Environments), avec de préférence *Required reviewers* = soi-même pour garder un bouton de validation :
  - secrets `DEPLOY_SSH_KEY` (clé privée de l'étape 2) et `DEPLOY_SSH_KNOWN_HOSTS` (sortie de `ssh-keyscan`)
  - variables `DEPLOY_HOST` et `DEPLOY_USER`
- Variable de dépôt `VAPID_PUBLIC_KEY` (clé publique, lue au build du frontend ; sans elle les notifications push sont désactivées côté navigateur).
- Après la première release : passer les paquets `evetools-app` et `evetools-proxy` en *Public* (`evetools-base` n'est lu que par le job `images`, qui s'authentifie avec `GITHUB_TOKEN` : *Public* est facultatif) (Package settings → Visibility). Sinon, `docker login ghcr.io` sur le serveur avec un token `read:packages`.

Les images ne contiennent aucun secret : `.env` et `config/jwt/*.pem` sont exclus par `.dockerignore`, l'image embarque un `.env` vide et reçoit sa configuration par l'environnement de `docker-compose.prod.yml`.

## PostHog

Deux variables du `.env` du serveur, transmises à `app`, `worker` et `worker-on-demand` par `docker-compose.prod.yml` :

- `POSTHOG_PERSONAL_API_KEY` : clé personnelle PostHog avec le droit d'écriture sur les personnes, utilisée pour supprimer chez PostHog la personne, les événements et les enregistrements d'un compte supprimé. Jamais dans le dépôt.
- `POSTHOG_PROJECT_ID` : identifiant du projet PostHog (Cloud UE).

Si l'une des deux est vide, aucune requête n'est envoyée et rien n'est supprimé chez PostHog. Un échec est journalisé, retenté par Messenger puis placé dans la file `failed`.

## Mercure

Le hub est celui de FrankenPHP (`frankenphp/Caddyfile`), protocole Mercure 1.0.

- `MERCURE_JWT_SECRET` : secret HMAC du hub et du bundle, 32 octets au moins (en dessous, le hub démarre avec un avertissement).
- `MERCURE_RESOURCE_IDENTIFIER` : identifiant du hub, porté par `iss` et `aud` des JWT. Défaut du compose : `https://${DOMAIN}/.well-known/mercure`. Il doit être identique pour `app` et `worker`.
- Les navigateurs reçoivent leur JWT dans le cookie `__Secure-mercure_access_token` (`GET /api/mercure/token`) et s'abonnent avec `?match=<topic>`. Le paramètre `?topic=` et le JWT en query string répondent 400.

## Mode worker de FrankenPHP

Le conteneur `app` sert PHP en mode worker (`frankenphp/Caddyfile`, bloc `php_server { worker { … } }`) : le noyau Symfony démarre une fois par thread, 8 workers sur `public/index.php`, un thread simple (`num_threads 1`). Le runtime natif de `symfony/runtime` gère la boucle, aucune dépendance ajoutée.

- `FRANKENPHP_LOOP_MAX 500` : chaque worker relance son script après 500 requêtes, ce qui borne la mémoire retenue. `max_requests` de FrankenPHP (expérimental) n'est pas utilisé.
- `memory_limit` (512 Mo, image de base) s'applique par requête ; la limite du conteneur est celle de `docker-compose.prod.yml`. Mesures locales : environ 110 Mo avec 8 workers sur une route publique, 378 Mo avec 4 workers après environ 800 lectures de projet (#1868).
- Un service qui garde un état entre deux requêtes (mémo, cache en mémoire) implémente `ResetInterface` (étiquette `kernel.reset`) ; `tests/Unit/Architecture/WorkerMemoryResetTest.php` échoue pour toute classe à état qui n'est ni remise à zéro ni justifiée dans sa liste.
- Avant chaque requête d'un worker, `WorkerDatabaseConnectionKeeper` fait un `SELECT 1` : une connexion fermée par le serveur (redémarrage de PostgreSQL au déploiement) est rouverte sans faire échouer la requête.
- Vérification locale de l'image : `tests/infra/verify-worker-mode.sh` (démarrage à froid, limite de boucle, reconnexion).
- Le code est figé dans le worker : un changement de code passe par une nouvelle image et le recreate du conteneur, comme avant.

## Profileur Symfony pour les admins

Le profileur est présent dans l'image de prod, avec `collect: false` : rien n'est collecté par défaut. Une requête principale sous `/api` n'est profilée que si l'utilisateur du JWT est admin (`AdminChecker`) et que la requête porte `_profile=1` ; la réponse porte alors `X-Debug-Token`. Une requête sans le paramètre, ou d'un non-admin ou d'un anonyme, n'est jamais profilée et n'a aucun en-tête `X-Debug-Token`. Dans `Admin.vue`, l'interrupteur « Profiler mes requêtes » (retenu dans `localStorage`) ajoute `_profile=1` à chaque requête API tant qu'il est actif.

- Les profils restent dans le stockage fichier par défaut du conteneur `app` (`var/cache/prod/profiler`), sans volume : ils disparaissent à chaque release. À chaque requête profilée (et seulement elle), `AdminProfilingSubscriber` supprime ceux de plus de 24 h.
- `/_profiler` n'est jamais servi par le domaine public : le proxy ne le relaie pas. Le conteneur `app` publie son port HTTP sur la boucle locale du serveur seulement (`127.0.0.1:9180`, `docker-compose.prod.yml`). Lecture depuis un poste, par tunnel SSH vers le serveur de prod :

```bash
ssh -N -L 9180:127.0.0.1:9180 <utilisateur>@<serveur-de-prod>
```

puis ouvrir `http://localhost:9180/_profiler/<token>` (le jeton est dans `X-Debug-Token`). `X-Debug-Token-Link` pointe vers le domaine public, qui ne sert pas le profileur : utiliser le jeton avec l'adresse du tunnel.
- Un profil contient les en-têtes de la requête (`Authorization` compris), les cookies et `$_SERVER`, donc probablement les variables d'environnement du conteneur : c'est la raison de l'accès par tunnel seulement et de la rétention de 24 h. La route `/_profiler/open` (lecture d'un fichier du projet) répond 404 (`ProfilerFileOpenBlocker`).
- Avant la release : vérifier que le port 9180 est libre sur le serveur. Après : comparer la taille de l'image et la mémoire des workers à la release précédente, vérifier qu'une réponse d'un non-admin n'a pas de `X-Debug-Token`, que `https://<domaine>/_profiler` ne sert pas le profileur et que le tunnel le sert.

## Cache navigateur du front

Le proxy (`proxy/Caddyfile`, bloc de repli du front) pose `Cache-Control` : `public, max-age=31536000, immutable` sur `/assets/*` (noms hachés par Vite, seulement si le fichier existe), `public, max-age=2592000` sur `/fonts/*` (noms non hachés), `no-cache` sur tout le reste, `index.html`, ses replis SPA, `/auth/eve/callback` et `sw-notifications.js` compris. Un chunk disparu après un déploiement retombe sur `index.html` en `no-cache`, jamais en `immutable`. Vérification locale de l'image du proxy : `tests/infra/verify-proxy-cache-headers.sh` (`PROXY_IMAGE=<image>` pour réutiliser une image déjà construite), le conteneur jetable et ses volumes sont supprimés (#1887).

## Relais PostHog

Le proxy relaie l'ingestion PostHog sous le domaine de l'application pour que les bloqueurs de publicités ne l'écartent pas (#2138) : `/ingest/static/*` vers `eu-assets.i.posthog.com`, `/ingest/*` vers `eu.i.posthog.com`, préfixe `/ingest` retiré, en-tête `Host` de la cible, dans `proxy/Caddyfile` et `proxy/Caddyfile.dev`, avant le repli du front. L'image du proxy construit le front avec `VITE_POSTHOG_HOST=/ingest` par défaut (`proxy/Dockerfile`). Caddy transmet l'adresse IP du visiteur dans `X-Forwarded-For` : la localisation approximative annoncée dans la politique de confidentialité reste celle du visiteur.

## Worker des syncs à la demande

Deux workers consomment les messages Messenger :

- `worker` : transports `async` et `scheduler_default` (tâches planifiées et syncs des autres modules). Il garde `async` pour consommer les messages d'assets publiés avant le déploiement de #838.
- `worker-on-demand` : transport `on_demand` seul (exchange et file `on_demand`), qui porte `SyncCharacterAssets`, `SyncCorporationAssets`, `TriggerAssetsSync` et `TriggerCorporationAssetsSync`. Une sync d'assets longue ne bloque plus les tâches planifiées.

Démarrage : `bin/deploy` arrête, recrée et crée `worker-on-demand` comme `app` et `worker` (tout service construit sur l'image `evetools-app` est pris en compte). Commande du conteneur : `bin/console messenger:consume on_demand --time-limit=3600 --memory-limit=256M`.

- La limite de conteneur (512M, comme `worker`) est une valeur par défaut : lire `free -m` sur le serveur avant le premier démarrage.
- L'état admin lève `message_unacked_too_long` (dégradé) quand un message reste en cours plus de 3600 s ; `GET /api/admin/queues` expose aussi `queues.on_demand`.
