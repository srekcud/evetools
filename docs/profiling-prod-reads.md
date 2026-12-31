# Profilage des lectures de projet en prod (#2071)

Procédure pour profiler `bom`, `place-actions` et `sourcing-decisions` d'un projet lent (le Leviathan) sur les données de prod, avec Excimer dans un conteneur jetable de l'image de prod, la base de prod en lecture seule et aucune copie de données. Les commandes sont lancées par Sylvain, sur le serveur ; l'analyse se fait ensuite sur un poste.

Contexte et mesures d'entrée : `.claude/tasks/latency-research-2026-12-30.md` sections 2.1 et 2.3. Décision : option B de #2071 (2026-12-30).

Les fichiers sont dans `tools/profile-prod-reads/` :

| Fichier | Rôle |
|---|---|
| `run.sh` | s'exécute sur le serveur : lance le conteneur jetable (`docker compose run --rm`) avec les garde-fous ci-dessous |
| `profile.compose.yml` | surcharge de Compose ajoutée à la commande (`-f`), sans toucher aux fichiers de prod : retire l'adresse IP fixe `10.169.0.5` du service `app` (déjà prise par le conteneur de prod, un second conteneur échouerait avec « Address already in use »), ne garde que le montage `./config/jwt` en lecture seule (pas de `caddy_data` ni `caddy_config`), coupe la résolution DNS externe et redirige les hôtes de l'ESI, du SSO, de zKillboard et de PostHog vers `127.0.0.1`, limite à 1 cœur, ajoute `init` pour que `Ctrl-C` arrête PHP, désactive le healthcheck et le redémarrage |
| `container.sh` | s'exécute dans le conteneur de profil : charge Excimer (compilé avant, voir ci-dessous), puis lance le pilote |
| `driver.php` | s'exécute dans le conteneur : démarre le noyau de prod, génère un JWT de 30 minutes en mémoire, joue les lectures et écrit les profils |
| `analyze.py` | s'exécute sur un poste : transforme le dossier de profils en rapport markdown |
| `analysis-template.md` | gabarit de l'analyse (verdict par lecture, causes, issues à créer) |

## Ce qui est garanti, et par quoi

| Risque | Garde-fou | Où |
|---|---|---|
| Écriture dans la base de prod | `PGOPTIONS=-c default_transaction_read_only=on` : toute écriture échoue en `25006`. Le pilote refuse de démarrer si `SHOW default_transaction_read_only` ne répond pas `on` | `run.sh`, `driver.php` |
| Requête qui s'éternise ou transaction oubliée | `statement_timeout` 120 s, `idle_in_transaction_session_timeout` 60 s ; la session s'appelle `evetools-profile-2071` dans `pg_stat_activity` | `run.sh` |
| Messages mis en file (workers de prod) | `MESSENGER_TRANSPORT_DSN=in-memory://` : rien n'atteint RabbitMQ | `run.sh` |
| Verrous partagés avec la prod | `LOCK_DSN=flock` : verrous locaux au conteneur | `run.sh` |
| Appels à l'ESI ou au SSO avec les jetons des joueurs | `TokenManager` appelle `https://login.eveonline.com` en dur et le SSO fait tourner le refresh token : un renouvellement hors prod, dont l'écriture échouerait en `25006`, ferait perdre le nouveau jeton au joueur. Le conteneur n'a donc aucune résolution externe (`dns: 127.0.0.1`), `login.eveonline.com`, `esi.evetech.net`, `images.evetech.net`, `developers.eveonline.com`, `zkillboard.com` et `eu.posthog.com` pointent vers `127.0.0.1`, `ESI_BASE_URL=http://127.0.0.1:1`. Le pilote refuse de démarrer si `login.eveonline.com` ou `esi.evetech.net` ne résout pas en `127.x` | `profile.compose.yml`, `run.sh`, `driver.php` |
| Événements temps réel envoyés aux joueurs | `MERCURE_URL=http://127.0.0.1:1/...` | `run.sh` |
| Conteneur ou volume oublié | `docker compose run --rm --no-deps --name evetools-profile-2071` : conteneur et volumes anonymes supprimés à la sortie, y compris sur Ctrl-C (testé) ; `run.sh` compare la liste des volumes avant et après et nomme les nouveaux ; `verify-clean` liste les conteneurs `evetools-profile-2071*` restants | `run.sh` |
| Charge | un seul processus PHP, 1 cœur imposé (`cpus`), limite mémoire du service `app` (1 536 Mo), refus de démarrer sous 1 024 Mo disponibles ; la compilation d'Excimer est limitée à 1 cœur | `run.sh`, `profile.compose.yml` |
| Code compilé et téléchargé dans un conteneur qui porte des secrets | Excimer (version épinglée `excimer-1.2.8`) est compilé par un `docker run` de la même image, sans variable d'environnement, sans réseau de prod, sans montage de clés ; seul le dossier `ext/` du dossier de sortie est monté. Le conteneur de profil ne reçoit que le `.so`, en lecture seule | `run.sh` |
| Fichiers du serveur modifiés ou lisibles par d'autres comptes | rien n'est écrit dans `/opt/evetools` : sorties dans `~/evetools-profile-<date>` (droits `0700`), outil dans `~/profile-prod-reads` | `run.sh` |
| Secret affiché | le JWT n'est jamais écrit ; aucun script n'affiche de variable d'environnement ; les sorties contiennent des noms de fonctions, le texte des requêtes SQL sans leurs paramètres, les identifiants et noms de projets | `driver.php` |

Ce qui reste partagé avec la prod : **Redis** (`REDIS_URL` inchangé, nécessaire aux carnets d'ordres et aux caches). Les lectures peuvent y ajouter des entrées de cache que l'application y écrit de toute façon, avec leur durée de vie, et supprimer une entrée (par exemple le porteur de rôle de corporation dans `CorporationRoleReader`) que la lecture suivante de la prod recrée ; aucune file, aucun verrou, aucun compteur d'erreur ESI (le budget ne se met à jour que sur une réponse de l'ESI, et aucune ne peut arriver).

Conséquence de l'ESI bloquée : les lectures qui demandent une position de personnage (`place-actions`) la reçoivent inconnue, ou depuis le cache Redis de l'ESI s'il est encore valide. Les appels échouent tout de suite, mais `TokenManager`, `EsiClient::prefetch` et `HttpClient` restent dans le profil sans exister dans le trafic réel : `analyze.py` retire de ses tableaux les piles qui les traversent et affiche leur durée à part.

Si une lecture échoue avec `cannot execute ... in a read-only transaction` (`container.stderr.log`), cette lecture écrit en base : c'est un constat à noter, pas un réglage à contourner. Ne pas retirer `default_transaction_read_only`.

## Prérequis

- Docker Compose ≥ 2.24 (le fichier `profile.compose.yml` utilise la balise `!override` ; `run.sh` refuse une version plus ancienne), l'image `ghcr.io/srekcud/evetools-app:<version déployée>` déjà présente (elle l'est après `bin/deploy`), accès sortant pour compiler Excimer (étape sans secret de `run.sh`, `install-php-extensions` télécharge les paquets Alpine et l'extension PECL, environ 1 à 2 minutes ; le conteneur de profil n'a, lui, aucun accès sortant).
- Un compte de joueur administrateur propriétaire du projet : l'en-tête `Server-Timing` (SQL, ESI, cache, hydratation, mémoire) n'est servi qu'aux administrateurs. Par défaut le pilote prend le premier identifiant de `ADMIN_CHARACTER_IDS` ; autre personnage : `EVE_CHARACTER_ID=<id EVE>` devant la commande.
- Un moment calme : la mesure prend un cœur pendant quelques minutes. Lancer `run.sh` dans `tmux` ou `screen` : si la session SSH tombe, le conteneur continue jusqu'à la fin de ses passes, puis se supprime ; pour l'arrêter tout de suite, `docker rm --force --volumes evetools-profile-2071 evetools-profile-2071-build`.

## Procédure

`<serveur>` est l'hôte SSH habituel. Les chemins sont ceux de `docs/deploy.md` (`/opt/evetools`).

**1. Copier l'outil sur le serveur** (depuis un poste, dans un checkout de la branche ou de `main` qui contient `tools/profile-prod-reads/`) :

```bash
scp -r tools/profile-prod-reads <serveur>:~/profile-prod-reads
```

L'outil reste hors de `/opt/evetools` : `bin/deploy` refuse un checkout modifié.

**2. Contexte en lecture seule** (optionnel, volumes à joindre à l'analyse) :

```bash
cd /opt/evetools && export APP_VERSION=$(cat .deployed-version)
DC="docker compose -f docker-compose.yaml -f docker-compose.prod.yml"
PSQL='psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -At'
$DC exec -T postgres sh -c "$PSQL -c \"select coalesce(corporation_id::text,'perso'), count(*) from owned_blueprints group by 1 order by 2 desc\""
$DC exec -T postgres sh -c "$PSQL -c \"select p.name, p.status, count(*) from industry_project_bom_lines l join industry_projects p on p.id = l.project_id group by 1,2 order by 3 desc limit 10\""
$DC exec -T postgres sh -c "$PSQL -c \"select 'purchases', count(*) from industry_project_purchases union all select 'job_matches', count(*) from industry_project_job_matches union all select 'marks', count(*) from industry_project_bom_line_marks union all select 'jobs', count(*) from cached_industry_jobs union all select 'structures', count(*) from industry_structure_configs\""
```

**3. Lister les projets du joueur** (aucun Excimer, quelques secondes) :

```bash
cd ~/profile-prod-reads
./run.sh projects
```

Colonnes : identifiant, statut, lignes de BOM, nom. Repérer le Leviathan et un projet de référence de taille proche mais rapide (Nomad ou Ishtar d'après la mesure du 2026-12-30).

**4. Vérifier le montage sans profiler** :

```bash
./run.sh check
```

Attendu : `excimer=1.2.x`, `default_transaction_read_only=on`, `application_name=evetools-profile-2071`, `api_me_status=200`, `api_me_server_timing=present`. Une ligne `error:` arrête tout : ne pas poursuivre.

**5. Profiler** (le nom suffit s'il ne correspond qu'à un projet, sinon l'identifiant de l'étape 3) :

```bash
./run.sh profile --project=Leviathan --project=Nomad --passes=4
```

`--project` se répète ou prend une liste séparée par des virgules (`--project=Leviathan,Nomad`) : les deux formes profilent tous les projets cités.

Mesure V0.41 du 2026-12-31 (#1983, #2041) : les lectures restées lentes sont dominées par le PHP hors SQL (`overview` 4,2 s sur 5,5 s, `place-actions-all` 4,3 s sur 5,3 s, `slots` 3,9 s sur 4,8 s). Les profiler aussi, en une seconde passe :

```bash
./run.sh profile --project=Nomad --reads=overview,place-actions-all,slots --passes=4
```

Par défaut : `bom`, `place-actions`, `sourcing-decisions`, 4 passes dans le même processus (la passe 0 est froide, les passes 1 à 3 imitent un worker chaud), échantillonnage Excimer toutes les 1 ms en temps réel. Options : `--reads=` (aussi `station-quantities`, `work-stations`, `overview`, `place-actions-all`, `slots`), `--passes=`, `--period-ms=`, `--speedscope` (un fichier JSON par lecture, à ouvrir sur speedscope.app). Environ 2 à 4 minutes en tout, dont la compilation d'Excimer (réutilisée si le dossier de sortie la contient déjà). `Ctrl-C` arrête et supprime le conteneur.

**6. Vérifier le nettoyage** (`run.sh` le fait déjà en sortie, à relancer après une interruption) :

```bash
./run.sh verify-clean
git -C /opt/evetools status --short
```

Attendu : « no leftover profiling container » et aucune ligne de `git status`.

**7. Récupérer les profils puis tout supprimer du serveur** (depuis le poste) :

```bash
scp -r <serveur>:~/evetools-profile-<date> ./profile-prod-2071
ssh <serveur> 'rm -rf ~/evetools-profile-* ~/profile-prod-reads'
```

Les fichiers écrits par le conteneur appartiennent à `root` dans un dossier qui appartient à l'utilisateur : `rm -rf` fonctionne sans `sudo`.

**8. Analyser** (sur le poste, sans dépendance) :

```bash
python3 -I tools/profile-prod-reads/analyze.py ./profile-prod-2071 --reference <id court du projet de référence> > report.md
```

Puis remplir `tools/profile-prod-reads/analysis-template.md` (copie dans `.claude/tasks/`) à partir de `report.md`. Les dossiers de profils contiennent des données de joueurs (noms de projets) : ne pas les committer, les supprimer après l'analyse.

## Vérification locale de l'outil

`tests/infra/verify-profile-prod-reads.sh` (images Docker locales, volumes éphémères, aucun accès à la prod) vérifie : shellcheck, le rapport d'`analyze.py` sur un jeu de profils fixe (`tests/infra/fixtures/profile-prod-reads/`), les arguments de `docker run` (compilation sans secret) et de `docker compose run` de `run.sh` avec un faux `docker` (base en lecture seule, file en mémoire, verrous locaux, ESI et Mercure bloqués, aucun port publié), le contenu de `profile.compose.yml` (DNS coupé, hôtes redirigés, 1 cœur, trois montages seulement), le refus de démarrer du pilote quand les hôtes de l'ESI et du SSO résolvent vers l'extérieur, qu'une écriture échoue en `25006` avec les réglages de session de `run.sh` sur un PostgreSQL jetable, et qu'Excimer se compile sur l'image de base. Le montage complet (noyau de prod, JWT, lectures réelles, `Ctrl-C`) a été joué le 2026-12-30 sur une image construite depuis ce dépôt contre la base de développement, jamais contre la prod.

## Contenu d'un dossier de profils

| Fichier | Contenu |
|---|---|
| `reads.jsonl` | une ligne par lecture et par passe : statut HTTP, octets, temps mural, en-tête `Server-Timing` brut, nombre d'échantillons, mémoire de pointe |
| `<projet>.<lecture>.pass<N>.collapsed` | piles Excimer au format « collapsed » (`a;b;c <échantillons>`), un échantillon vaut la période (1 ms) |
| `<projet>.<lecture>.pass<N>.sql.tsv` | `appels`, `ms`, texte de la requête, triées par temps ; les ms ne sont connues que pour les requêtes préparées |
| `*.speedscope.json` | avec `--speedscope` |
| `container.stderr.log` | journal de l'application (JSON, une ligne par évènement), erreurs comprises |
| `ext/` | `excimer.so` et `install.log` de la compilation d'Excimer |

## Lire le rapport

`analyze.py` donne, par lecture et par projet : les passes (dont l'en-tête `Server-Timing`), les méthodes `App\` en temps inclusif et en temps propre (la frame `App\` la plus profonde, vendor appelé compris), la répartition du CPU par famille de vendor (Doctrine, Serializer, ApiPlatform, PDO), les requêtes SQL les plus longues et les plus répétées, et, avec plusieurs projets, les méthodes qui ont le plus grossi entre un projet et la référence. Les indices du rapport sont des pistes, pas des verdicts : chaque cause retenue porte ses chiffres dans le gabarit.
