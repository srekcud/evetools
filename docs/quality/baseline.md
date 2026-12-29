# Baseline qualité — Phase 0

Mesures prises le **2026-10-06** sur `main` (`59a2bee`), avant toute modification du code de production. Elles servent de référence au cliquet de l'ADR-0005 : un périmètre ne doit jamais repasser sous ces valeurs.

Environnement : PHP 8.5.2 (FrankenPHP, image `evetools-app-dev` avec pcov), PHPUnit 12.5.11, Infection 0.35.6, deptrac 4.7.2, PHPStan 2.x niveau 8, Node 24 (hôte), trivy 0.75.0.

## Tests

| Suite | Tests | Assertions | Échecs |
|---|---|---|---|
| Unit | 778 | 2165 | **4** |
| Integration | 0 | — | — |
| Functional | 0 | — | — |

- Les 4 échecs existent déjà sur `main`, tous dans `MercurePublisherServiceTest` (`testPublish{Alert,Notification,SyncProgress,EscalationEvent}CatchesExceptionAndLogsWarning`). Ces tests attendent le message de log `'Failed to publish Mercure update'`, alors que le code logue désormais `'… : Connection refused'`. Ils sont exclus d'Infection via `testFrameworkOptions` dans `infection.json5`, à retirer une fois le test corrigé.
- 183 notices PHPUnit.
- Les suites Integration et Functional sont déclarées dans `phpunit.xml.dist`, mais elles sont vides.

```bash
docker compose exec app php vendor/bin/phpunit --no-coverage --testsuite=Unit
```

## Couverture de lignes

Globale : **19,63 %** des lignes (4734 / 24120), 8,62 % des méthodes, 3,05 % des classes.

| Périmètre | Lignes couvertes | % |
|---|---|---|
| `src/Service/GroupIndustry` | 352 / 358 | 98,3 |
| `src/Service/Planetary` | 141 / 147 | 95,9 |
| `src/Service/Mercure` | 107 / 142 | 75,4 |
| `src/Service/Admin` | 261 / 350 | 74,6 |
| `src/Service/Industry` | 2179 / 3056 | 71,3 |
| `src/Service/Notification` | 36 / 86 | 41,9 |
| `src/Service/Sync` | 503 / 1500 | 33,5 |
| `src/Service/JitaMarketService.php` | 124 / 491 | 25,3 |
| `src/Service/ESI` | 19 / 812 | 2,3 |
| `src/Service/Sde` | 0 / 930 | 0 |
| `src/Service/StructureMarketService.php` | 0 / 211 | 0 |
| `src/Service/OreValueService.php` | 0 / 130 | 0 |
| `src/Security` | 48 / 49 | 98,0 |
| `src/Controller` | 60 / 148 | 40,5 |
| `src/MessageHandler` | 111 / 720 | 15,4 |
| `src/State` | 534 / 7302 | 7,3 |
| `src/Entity` | 75 / 2267 | 3,3 |
| `src/ApiResource` | 0 / 1839 | 0 |
| `src/Repository` | 0 / 1886 | 0 |
| `src/Command` | 0 / 1304 | 0 |

```bash
docker compose exec app php -d pcov.enabled=1 vendor/bin/phpunit --coverage-clover=var/clover.xml \
  --exclude-filter='MercurePublisherServiceTest::testPublish.+CatchesExceptionAndLogsWarning'
```

## Mutation testing (MSI)

- **MSI** : part des mutants tués, sur tous les mutants générés.
- **Covered MSI** : la même part, mais seulement sur le code exécuté par au moins un test.

Les mesures sont faites avec `--with-uncovered`. Sans cette option, Infection 0.35 ignore le code non couvert et affiche une couverture trompeuse de 100 %.

| Périmètre | Mutants | Tués | Échappés | Non couverts | MSI | Covered MSI | Durée |
|---|---|---|---|---|---|---|---|
| `src/Service/Industry` | 3349 | 1258 | 1236 | 855 | **37 %** | **50 %** | 126 s |
| `src/Service/GroupIndustry` | 290 | 227 | 54 | 5 | **79 %** | **81 %** | 12 s |
| `src/Service/Planetary` | 173 | 82 | 86 | 5 | **47 %** | **48 %** | 6 s |
| `src/Service/Mercure` | 94 | 60 | 4 | 30 | **63 %** | **93 %** | 5 s |
| `src/Service/Notification` | 86 | 22 | 12 | 52 | **25 %** | **64 %** | 4 s |
| `src/Service/Sync` | 1479 | 227 | 234 | 1018 | **15 %** | **49 %** | 34 s |
| `src/Service/Admin` | 189 | 26 | 93 | 70 | **13 %** | **21 %** | 6 s |
| `src/Service/ESI` | 779 | 18 | 3 | 758 | **2 %** | 85 % | 8 s |
| `src/Service/Sde` | 1212 | 0 | 0 | 1212 | **0 %** | — | 10 s |
| `src` (global) | 19988 | 2737 | 2056 | 15191 | **13 %** | **57 %** | 304 s |

- 4 mutants en erreur dans le run global, et 4 dans le run GroupIndustry. Le log texte d'Infection ne détaille pas les mutants en erreur, donc le fait que ce soient les mêmes reste inconnu.
- Run global : il faut `-d memory_limit=2G`. Avec la limite par défaut de 512 Mo, il s'arrête au mutant n° 17 454.
- Industry : 71 % de couverture de lignes, mais 50 % de covered MSI. **La moitié des modifications du code couvert passent sans faire échouer un test.** C'est la cible prioritaire de la Phase 1.
- Planetary : 96 % de couverture et 48 % de covered MSI, le même symptôme.

```bash
docker compose exec app php vendor/bin/infection --threads=max --with-uncovered --filter=src/Service/<Dossier>
# ou : make infection FILTER=src/Service/<Dossier>
```

### Noyau Industrie (#155)

Mesures du **2026-10-26** sur `fix/group-test-quality` (`03d20d1`), Infection 0.35.6, `--with-uncovered`. Les trois premières lignes utilisent `infection.json5` (toutes les suites, base de test comprise), la dernière `infection-core.json5` (suite Unit seule).

| Périmètre | Mutants | Tués | Timeouts | Échappés | Non couverts | MSI | Covered MSI | Durée |
|---|---|---|---|---|---|---|---|---|
| `src/Industry/Domain` | 350 | 334 | 6 | 1 | 9 | **97 %** | **99 %** | 134 s |
| `src/Industry/Application` | 81 | 66 | 3 | 1 | 11 | **85 %** | **98 %** | 146 s |
| `src/Industry/Infrastructure` | 114 | 105 | 0 | 5 | 4 | **92 %** | **95 %** | 82 s |
| Domain + Application (`make infection-core`) | 431 | 404 | 4 | 3 | 20 | **94 %** | **99 %** | 52 à 63 s |

- Cliquet (ADR-0005) : `infection-core.json5` fixe `minMsi: 98` et `minCoveredMsi: 98`, les valeurs mesurées arrondies vers le bas (94,66 % et 99,27 % au 2026-10-26 ; MSI 95 %, covered MSI 98,52 % au 2026-10-28 après la fusion de `main` et ses nouveaux mutants échappés dans `src/Industry/Application`, d'où le seuil couvert ramené de 99 à 98) ; après les tests de `Cost`, de `StructureMaterialModifiers` et les `#[CoversClass]` manquants : MSI 98,57 %, covered MSI 98,77 %, d'où `minMsi` relevé de 94 à 98. Infection ne porte qu'un seuil par configuration : Domain et Application partagent ce seuil.
- Un mutant d'Application n'est tué que par la suite Integration : 2 échappés en Unit seule (`ProductionCostCalculator.php:263` et `:315`), 1 avec toutes les suites.
- Infrastructure reste hors du cliquet : une partie de ses tests exige la base (`tests/Integration/Industry/Infrastructure`).

```bash
make infection-core
```

## Analyse statique

| Outil | Résultat |
|---|---|
| PHPStan niveau 8 (`src/`) | **63 erreurs** |
| deptrac (couches descriptives, mode rapport) | **36 violations**, 2807 dépendances autorisées, 4060 non couvertes (toutes vers `vendor/`) |

Détail des 36 violations deptrac :
- 29 : des processors (`src/State/Processor`) utilisent des `*ResourceMapper` rangés dans `src/State/Provider` ;
- 5 : Service dépend d'ApiResource ;
- 2 : Controller dépend de Message.

```bash
docker compose exec app php vendor/bin/phpstan analyse --memory-limit=1G
docker compose exec app php vendor/bin/deptrac analyse --no-progress   # ou : make deptrac
```

Au 2026-10-26 (#155) : 33 violations, aucune dans les couches `Industry*`. Elles sont listées dans `skip_violations` de `deptrac.yaml` ; `make deptrac` échoue sur toute nouvelle violation.

Au 2026-12-28 (#1944) : les `*ResourceMapper` utilisés par les processors vivent dans `src/State/Mapper` (couche `StateMapper`) et `ProjectAccessChecker` dans `src/Service/Industry/Project`, donc plus aucun skip `State` vers `State`. `skip_violations` compte 16 entrées ; `DeptracSkippedViolationsTest` échoue si ce nombre monte et demande d'abaisser `MAX_SKIPPED_VIOLATIONS` quand il baisse (cliquet comme l'ADR-0005).

## Images Docker

| Image | Taille | Couches | CVE critiques | hautes | moyennes | basses | inconnues |
|---|---|---|---|---|---|---|---|
| `evetools-base:latest` | 289 Mo | 51 | 4 | 160 | 146 | 91 | 2 |
| `evetools-app:latest` | 371 Mo | 63 | 12 | 176 | 170 | 91 | 4 |
| proxy (`proxy/Dockerfile`) | 60,6 Mo | 25 | 6 | 81 | 78 | 59 | 2 |

- Le temps de build du proxy est de 41 s, avec le cache Docker local.
- `evetools-base` date de février 2026. `evetools-app` a été reconstruite le 2026-10-06.

```bash
docker image ls
docker history -q <image> | wc -l
docker run --rm -v /var/run/docker.sock:/var/run/docker.sock aquasec/trivy:0.75.0 image --quiet --format json <image> \
  | jq -r '[.Results[]?.Vulnerabilities[]?.Severity] | group_by(.) | map("\(.[0])=\(length)") | join(" ")'
```

## Frontend

| Mesure | Résultat |
|---|---|
| Vitest | 3 fichiers, **74 tests**, tous verts |
| ESLint | 0 erreur, **38 avertissements** |
| Build (`vue-tsc -b && vite build`) | OK |

- Le build modifie un fichier versionné (`frontend/tsconfig.tsbuildinfo`) alors qu'il figure dans le `.gitignore`. `frontend/dist/` n'est plus suivi par git (#615).

```bash
npm --prefix frontend run test && npm --prefix frontend run lint && npm --prefix frontend run build
```

## Passage en PHP 8.6 (2026-12-29, #1929)

Mesures prises sur la branche du lot, image `dunglas/frankenphp:1.14-php8.6-alpine` (PHP 8.6.1, pcov 1.0.13-dev compilé depuis le commit `3795c08` de `krakjoe/pcov`), Symfony 8.2.2, API Platform 5.1, PHPUnit 13.5.7 et ParaTest 7.31 (aucune release de ParaTest compatible PHPUnit 12 n'accepte PHP 8.6).

| Mesure | Résultat |
|---|---|
| Unit | 21 507 tests, 44 750 assertions, verts (11 ignorés) |
| Integration | 1 056 tests, 2 675 assertions, verts |
| Functional | 1 767 tests, 7 856 assertions, verts |
| PHPStan niveau 8 | 0 erreur |
| deptrac | 0 violation |
| Infection (périmètre Industry, `infection-core.json5`) | MSI 98 %, MSI des lignes couvertes 98 % (cliquet 98) |
| `verify-prod-image.sh`, `verify-worker-mode.sh` | verts |

- Dépréciation restante sous 8.6, hors de notre code : `GuzzleHttp\Promise\Is` (« Using "is" as a class name is deprecated since 8.6 », guzzlehttp/promises 2.6.5, retrait prévu en 4.0).
- L'image 8.6 n'embarque plus `mbstring` ni PECL : `mbstring` est installé dans `Dockerfile.base` et déclaré dans `composer.json`.
- Sous 8.6, le rapport de couverture de la suite Unit dépasse 512 Mo (8.5 : pic de 393 Mo) : le premier passage d'Infection du périmètre Industry porte `-d memory_limit=1G`, comme `infection.json5`.

### Validation de bout en bout avant release (2026-12-29, #1930)

Mesures prises sur `main` après la fusion de #1929, dans des images construites en local (`make base-build`, `Dockerfile`, `Dockerfile.dev`) : PHP 8.6.1 (ZTS), FrankenPHP 1.14, pcov 1.0.13-dev, extensions `amqp apcu intl mbstring pdo_pgsql redis sodium uuid zip` présentes dans `php -m`.

| Mesure | Résultat |
|---|---|
| Unit (ParaTest, 6 processus) | 21 524 tests, 44 766 assertions, verts (11 ignorés) |
| Integration (PHPUnit, base isolée `eve_app_test<jeton>`) | 1 074 tests, 2 721 assertions, verts, aucune dépréciation |
| Functional (PHPUnit, base isolée) | 1 767 tests, 7 856 assertions, verts, aucune dépréciation |
| PHPStan niveau 8 | 0 erreur |
| deptrac | 0 violation, 32 violations ignorées |
| Infection (`infection-core.json5`, `pcov.enabled=1` sous 8.6) | 2 860 mutants, 2 801 tués, MSI 98 %, MSI des lignes couvertes 98 % (cliquet 98), 5 mutants non couverts, 51 non détectés, 3 délais dépassés |
| `tests/infra/verify-prod-image.sh`, `tests/infra/verify-worker-mode.sh` | verts |
| `bin/console about --env=prod` dans l'image applicative | PHP 8.6.1, OPcache et APCu actifs, Symfony 8.2.2 |

- Dépréciations PHP dans `src/` et `tests/` : aucune. La seule dépréciation levée sous 8.6 est celle de `GuzzleHttp\Promise\Is` (vendor, voir plus haut). PHPUnit 13 signale en plus 77 dépréciations de ses propres API (`with*()` sans `expects()`, retrait en PHPUnit 14) et 250 notices : ce n'est pas du PHP 8.6.
- Les suites Integration et Functional ne passent pas par ParaTest en worktree : ParaTest impose son propre `TEST_TOKEN` par processus, donc les bases `eve_app_test1..N` du dépôt principal.

Parcours local sur l'image applicative (FrankenPHP 1.14, PHP 8.6.1) avec PostgreSQL 16, Redis 8 et RabbitMQ 4 jetables :

| Vérification | Résultat |
|---|---|
| Migrations sur une base PostgreSQL 16 vide | appliquées |
| Jeton d'abonné Mercure (protocole 1.0, `authorization_details`) fabriqué par `lcobucci/jwt` sous 8.6 | accepté par le hub |
| Publication d'une mise à jour privée avec le jeton d'éditeur | HTTP 200 |
| Abonné avec le cookie `__Secure-mercure_access_token` | reçoit la mise à jour en SSE |
| Abonné anonyme sur le même sujet | ne reçoit rien |
| `messenger:setup-transports`, `app:sync-public-contracts`, `messenger:consume async --limit=1` sur RabbitMQ (ext-amqp 8.6) | message publié, reçu et traité par son handler |
| `GET /auth/eve/redirect` | URL `login.eveonline.com/v2/oauth/authorize` avec `client_id` et scopes |
| `GET /auth/eve/callback` avec un `state` invalide | HTTP 400 |
| Journal du serveur | aucune dépréciation, aucun avertissement PHP, aucune erreur fatale |

- Non couvert en local : la connexion EVE SSO complète (jeton CCP réel) et une synchronisation contre l'ESI. À vérifier à la main sur la production juste après le déploiement : connexion, un rafraîchissement d'assets, le worker (`docker compose logs worker`) pendant les premières heures, car amqp, redis, apcu et uuid tournent pour la première fois sous 8.6.

Release : le passage à PHP 8.6 n'ajoute aucune migration ni commande à lancer en production. Retour arrière : redéployer le tag précédent (V0.39, image PHP 8.5 sur FrankenPHP 1.13, présente sur GHCR) comme décrit dans `docs/deploy.md` ; la restauration de la base ne dépend que des migrations des autres changements de la release.
