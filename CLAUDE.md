# EVE Tools - Contexte Projet

## Description

Application web d'utilitaires pour EVE Online :
- Gestion de flottes de minage
- Projets industriels
- Calcul de gains PVE
- Alertes intel

## Stack Technique

- **Backend**: Symfony 8.2 + API Platform 5.1
- **Frontend**: Vue.js 3.5 + Vite + Tailwind CSS 4
- **Runtime**: FrankenPHP 1.14 (PHP 8.6) Alpine
- **Database**: PostgreSQL 16
- **Queue**: RabbitMQ (Symfony Messenger)
- **Cache**: Redis
- **Auth**: JWT + OAuth2 EVE SSO
- **Real-time**: Mercure (SSE via FrankenPHP)

---

## Environnement de développement

**IMPORTANT**: PHP n'est PAS installé sur la machine locale. Toutes les commandes PHP/Symfony doivent être exécutées via Docker :

```bash
docker compose exec app php bin/console <commande>
```

---

## API EVE Online (ESI)

- **Base URL**: `https://esi.evetech.net/latest`
- **Auth**: OAuth 2.0 via EVE SSO, `Authorization: Bearer <token>`
- **Rate Limit**: **420** = budget d'erreurs épuisé (`x-esi-error-limit-*`), **429** = rate limit. Support ETag / Cache-Control. Comportement du client : `.claude/skills/esi-api/SKILL.md`.
- **Pagination**: `page` param + header `X-Pages` → toujours `EsiClient::getPaginated()` (un `get()` ne lit que la page 1)
- **34 scopes** (`AuthenticationService::REQUIRED_SCOPES`) : assets, wallet, contracts, industry, mining, blueprints, skills, location, fleet, structures, search, notifications, killmails, market, ordres de marché du personnage, UI, corp projects, PI, standings, contacts corporation et alliance, fits sauvegardés

---

## Static Data Export (SDE)

```bash
# JSON Lines (recommandé - streaming)
https://developers.eveonline.com/static-data/eve-online-static-data-latest-jsonl.zip
```

Tables importées : types, groups, categories, marketGroups, map (regions/constellations/systems/jumps), stations, blueprints, industryActivity (materials/products/skills), planet schematics. Entités Doctrine dans `src/Entity/Sde/`.

Hiérarchie : `categories → groups → types`

---

## Commandes utiles

```bash
# Docker
make up / make down / make logs / make shell

# Database
make db-migrate / make db-create

# SDE
make sde-import

# Tests
make test               # toutes les suites en parallèle (ParaTest, TEST_WORKERS=8), sans couverture ; nécessite make test-db
make test-unit
make test-db            # (re)crée eve_app_test et eve_app_test1..N (une base par worker, suffixe TEST_TOKEN)
make test-integration
make test-functional
make infection          # mutation testing (FILTER=src/...)
make deptrac            # rapport de couches (n'échoue jamais)

# Messenger
make messenger

# Aide : tables des scopes ESI et des fréquences de sync (frontend/src/help/{fr,en}/data/), à relancer après un changement de scope, de tâche planifiée ou de description
docker compose exec app php bin/console app:help:generate-tables

# Deploy : pousser un tag V0.x lance .github/workflows/release.yml (CI → images GHCR → bin/deploy en SSH)
make deploy VERSION=V0.x   # sur le serveur uniquement, voir docs/deploy.md
make base-build            # image de base locale (dev)
```

**Architecture Docker** :
- `evetools-base:latest` — Image de base (PHP, extensions, Composer). En local via `make base-build`. En CI : publiée sur `ghcr.io/srekcud/evetools-base:<empreinte de Dockerfile.base>-<AAAAMM>` (`bin/base-image-tag`), reconstruite seulement si `Dockerfile.base` change ou au changement de mois, passée au `Dockerfile` par `BASE_IMAGE`.
- `evetools-app` — Image applicative. `app` et `worker` partagent la même image. En prod : `ghcr.io/srekcud/evetools-app:V0.x` (et `evetools-proxy`), sans `.env` ni clés JWT.

**IMPORTANT**: Lors de changements impliquant des seeds, fixtures ou commandes console, toujours rappeler à l'utilisateur d'exécuter ces commandes en production après le déploiement.

---

## Préférences Git

- **NE PAS ajouter de "Co-Authored-By: Claude"** dans les commits
- Format de version : `V0.x` (ex: V0.1, V0.2, V0.10)

---

## Règle absolue — Ne jamais deviner

**JAMAIS deviner** un nom de queue, de config, d'endpoint, de table, de variable d'env, de méthode, etc. **TOUJOURS vérifier dans le code source** (config/, .env, entities, etc.) AVANT de répondre à l'utilisateur ou d'écrire du code. Lire le fichier de config pertinent prend 2 secondes, deviner et se tromper fait perdre du temps.

---

## Documentation de référence

- [`docs/glossary.md`](docs/glossary.md) — langage ubiquitaire (FR + EN)
- [`docs/adr/`](docs/adr/) — décisions d'architecture
- [`docs/quality/baseline.md`](docs/quality/baseline.md) — métriques de qualité de référence
- [`docs/quality/defect-log.md`](docs/quality/defect-log.md) — défauts trouvés après fusion, relus par `/skill-retro`
- [`docs/frontend-api-types.md`](docs/frontend-api-types.md) — types API générés depuis OpenAPI (`types:generate`, snapshot, gardes CI)
- [`docs/deploy.md`](docs/deploy.md) — mise en production (release par tag, `bin/deploy`, rollback, mise en place)
- [`docs/modules/industry.md`](docs/modules/industry.md) — carte du module Industry (classes, appelants, tests, où chercher une règle)
- [`docs/modules/intel.md`](docs/modules/intel.md) — carte du module Intel (lecture des logs de chat dans le navigateur, carte, itinéraire, ponts, compagnon)

### Règles

- **Un symbole métier porte un nom du glossaire.** Si le terme manque, proposer de l'ajouter au glossaire plutôt qu'inventer un synonyme.
- **Pas de `|| true`, pas de `?? 0` ni de catch silencieux sur une donnée métier.** Une donnée ESI manquante doit remonter une erreur explicite ou un état « inconnu », jamais une valeur par défaut plausible.
- **Langue** : rapports d'agents, documents de `.claude/tasks/` et échanges avec Sylvain en français. Code, noms de tests, identifiants, messages de commit et descriptions de PR en anglais.
- **Pas de commentaire dans le code, tests compris.** Le pourquoi va dans le commit ou la PR. Un test de caractérisation qui fige un bug porte `Currently…IssueN` dans son nom et `#[Group('issue-N')]`.

---

## Préférences de développement

- **Toujours utiliser API Platform** pour les endpoints API, jamais de contrôleurs Symfony classiques
- POST sans body : `input: EmptyInput::class` (pas `input: false`)
- DELETE : toujours fournir un `provider` qui renvoie la resource
- ApiResources sans identifiant : pas de `$id` avec `#[ApiProperty(identifier: true)]`
- PATCH content type : `application/merge-patch+json`

### Règles API Platform — Sub-resources (OBLIGATOIRE)

Toute opération utilisant un paramètre parent dans le `uriTemplate` (ex: `{projectId}`) **DOIT** déclarer `uriVariables` avec `Link`. Sans ça, API Platform 5 ne résout pas les variables et renvoie des erreurs 400, ou 404 quand la ressource a plusieurs identifiants : chaque variable reçoit alors un lien composite. Une ressource à plusieurs `#[ApiProperty(identifier: true)]` donne donc aussi `identifiers` à chaque lien (`new Link(fromClass: self::class, identifiers: ['characterId'])`), vérifié par `tests/Integration/ApiResource/UriVariableLinksTest.php`.

```php
use ApiPlatform\Metadata\Link;

// Collection sous un parent
new GetCollection(
    uriTemplate: '/parent/{parentId}/children',
    uriVariables: ['parentId' => new Link(fromClass: ParentResource::class)],
)

// Item sous un parent (2 variables)
new Patch(
    uriTemplate: '/parent/{parentId}/children/{id}',
    uriVariables: [
        'parentId' => new Link(fromClass: ParentResource::class),
        'id' => new Link(fromClass: self::class),
    ],
)
```

### Noms de méthodes Entity — Pièges connus

- `Character` : le champ EVE est `eveCharacterId` → `getEveCharacterId()` (PAS `getCharacterId()`)
- Toujours vérifier les getters/setters existants dans l'entité avant d'écrire du code qui les appelle

---

## Mercure (temps réel)

- Hub : `/.well-known/mercure` (intégré dans FrankenPHP/Caddy)
- Backend : `MercurePublisherService` (syncStarted → syncProgress → syncCompleted/syncError)
- Protocole Mercure 1.0 (FrankenPHP 1.14) : `GET /api/mercure/token` (`TokenProvider`) pose le cookie `__Secure-mercure_access_token` (JWT `authorization_details`, `iss` et `aud` = `MERCURE_RESOURCE_IDENTIFIER`), le hub (`frankenphp/Caddyfile`, bloc `issuer`) vérifie le même secret `MERCURE_JWT_SECRET` (32 octets au moins). Pas de JWT en query string
- Frontend : `stores/sync.ts` (EventSource sur `?match=<topic>` + cookie, token via `/api/mercure/token`). Cookie limité à 4096 octets par les navigateurs : au-delà d'environ 30 projets acceptés, `TokenProvider` lève une `LengthException`
- Topics : `/user/{userId}/sync/{syncType}`
- Types sync (`MercurePublisherService::getTopicsForUser()`) : character-assets, corporation-assets, ansiblex, industry-jobs, industry-job-completed, industry-project, pve, mining, corporation-mining-extractions, wallet-transactions, market-structure, planetary, public-contracts, admin-sync, mining-operation-snapshot, moon-tax, blueprints
- Topic partagé admin : `/admin/health` (`MercurePublisherService::ADMIN_HEALTH_TOPIC`), autorisé dans le jeton Mercure des seuls admins (`TokenProvider`), message `{adminHealth: esi-error-budget|failed-messages}` puis refetch côté `Admin.vue` ; budget ESI limité à une publication par fenêtre (`EsiErrorBudgetBroadcaster`)
- Autres topics utilisateur : `/user/{userId}/alerts/planetary-expiry`, `/user/{userId}/alerts/market-price`, `/user/{userId}/notifications`, `/user/{userId}/mining-operations`
- Topic de corporation Intel : `/corp/{corporationId}/intel` (privé, relais des rapports d'intel, `MercurePublisherService::publishIntelRelay()`, déclaré dans `getGroupTopics()`), message `{intelRelay: true, reports}` consommé par `stores/sync.ts` puis `stores/intelRelay.ts`
- Les syncs globales (market-jita, alert-prices, cost-indices, adjusted-prices…) n'ont pas de topic dédié : `SyncTracker` les suit et notifie via `admin-sync`

---

## Scheduler

Source : `src/Scheduler/SyncScheduler.php`.

| Tâche | Intervalle |
|-------|------------|
| Industry jobs sync | 30 min |
| PVE data sync | 1h |
| Mining ledger sync | 1h |
| Wallet transactions sync (et lignes de frais de contrat du journal wallet, #500) : tick qui ne lit que les personnages dont l'`Expires` ESI est passé (lecture du wallet, #916) | 5 min |
| Market sync (Jita + Structure) | 1h |
| Planetary colonies sync | 30 min |
| Alert prices check | 30 min |
| Public contracts (The Forge) | 30 min |
| Corporation moon chunks (extractions) | 30 min |
| Opérations de minage récurrentes (occurrences `weekly` et `chunk`) | 30 min |
| Alertes de chunk lunaire (suiveurs d'une raffinerie : prêt dans 1 h, arrivé) | 5 min |
| Relais des notifications de structure du jeu (attaque, renfort, carburant bas, ancrage), timers de renfort (bouclier ou armure perdus, `StructureTimer`) et rappel une heure avant leur sortie, purge des timers sortis depuis plus d'un jour | 5 min |
| Ordres de vente des personnages comparés au meilleur prix (produits des projets vendables, Jita 4-4 et structures suivies ; position, sous-coté depuis, prix à copier) | 5 min |
| Taxe lunaire (ledger des observers + journal wallet corpo, par corporation à raffinerie ouverte) | 1h |
| Blueprints sync (blueprints personnels + corpo, par utilisateur actif) | 1h |
| Alerte d'un contrat de courrier lié à un projet qui échoue (une notification par contrat, propriétaire du projet) | 30 min |
| Volumes journaliers régionaux (The Forge, sous les clés `jita_volume_<typeId>` lues par le classement « quoi produire », plus les régions de la structure par défaut et des structures préférées, produits fabricables ; environ 4 200 requêtes d'historique par région ; plus l'historique des produits P2 à P4 de The Forge) | 24h |
| Build SDE (dernière build CCP comparée à la build importée ; alerte admins, aucun import automatique) | 24h |
| Volumes reconditionnés (table `type_packaged_volumes`, un appel ESI `/universe/types/{id}` par type présent dans les assets, hors conteneurs de station ; suivi `packaged-volumes`) | 7 jours |
| Cost indices | 2h |
| Adjusted prices | 24h |
| Ansiblex sync | 12h |
| Réservations de ligne échues (48 h, `IndustryProjectLineReservation`, #1301) : suppression et publication `line_reserved` | 30 min |
| Suppression des comptes sans connexion depuis 6 mois (`InactiveAccountPurger`, `AccountDeletionService`, hors comptes de démo) puis des données de corporation sans personnage actif ; `app:purge-inactive-accounts --dry-run` | 1 jour |
| Purge notifications + historique marché + listes d'achats partagées expirées + runs de sync de plus de 30 jours | 1 jour |

Les assets ne sont pas planifiés : sync à la demande (refresh, ou admin via `TriggerAssetsSync`).

---

## Roadmap

### Implémenté
- V0.1–V0.6 : Auth, assets, PVE, contracts, industry, escalations, PI
- V0.7 : i18n bilingue
- V0.8 : Stack upgrade, Valuator/Appraisal, PHPStan 8, GDPR
- V0.9 : Weighted Price + Open In-Game Window
- V0.10 : Market Browser, Notifications
- V0.11 : Cost Estimation, Profit Margins, BPC Kit, Public Contracts
- V0.12 : Industry Scanner, Slot Tracker, Stockpile
- V0.13 : Group Industry, BPC Prices, Corp Assets Sharing, Scanner Favorites
- Notifications Hub (partiel) : notifications in-app, push Web (Service Worker), alertes PI, jobs terminés, alertes prix

### Planifié
- **Notifications Hub — reste** : notifications ESI in-game (scope demandé, non consommé)
- **Intel Map** : Carte 2D (pixi.js/d3.js), pathfinding Dijkstra (stargates + Ansiblex), overlays PI/industry/escalations
- **Corp Projects Dashboard** : ESI `GET /corporations/{id}/projects/`, cursor-based pagination
- **Simulateur PI** : Ranking profitabilité → Builder visuel → Templates importables JSON natif EVE
- **Comptabilité Corp** : 7 divisions wallet, journal, contrats, ordres marché. Scopes: wallet/contracts/orders corp
- **Fleet Tracker** : Suivi minage/PVE temps réel
- **Skill Planner** : Arbre compétences, prérequis par blueprint/ship

### Upgrades infrastructure
- PostgreSQL 18 (Q3 2026)
- Symfony : suivre la dernière version stable (ADR-0010)

---

## Points en suspens

- **Ansiblex** : la sync planifiée (12h) passe par `syncFromCharacter()` (structures corpo du main). `syncViaSearch()` reste à la demande uniquement (`POST /api/me/ansiblex/discover`).
- **Sessions PVE** : Feature supprimée (table `pve_sessions` supprimée). Ne pas implémenter `/api/pve/sessions/*`.

---

## Ressources externes

- [EVE Developers Portal](https://developers.eveonline.com/)
- [ESI API Explorer](https://developers.eveonline.com/api-explorer)
- [Static Data](https://developers.eveonline.com/static-data)
- [ESI Documentation](https://docs.esi.evetech.net/)

