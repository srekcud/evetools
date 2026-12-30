# Analyse du profil prod : bom, place-actions, sourcing-decisions (#2071)

Données : `<dossier du profil>`, image `<APP_VERSION>`, date `<AAAA-MM-JJ>`, projet profilé `<nom, id court>`, projet de référence `<nom, id court>`.
Rapport chiffré : `python3 -I tools/profile-prod-reads/analyze.py <dossier> --reference <id court de la référence> > report.md`.

## 1. Lecture rapide

Reprendre le tableau « Summary » du rapport et le compléter. Mesure d'entrée : bom 5,9 s, place-actions 5,5 s, sourcing-decisions 5,2 s sur le Leviathan, 0,3 à 0,4 s en local avec un Leviathan semé.

| Lecture | Mesure prod du 2026-12-30 | Passes chaudes de ce profil (médiane) | SQL ms | Requêtes SQL | Part SQL | Verdict |
|---|---|---|---|---|---|---|
| bom | 5 847-6 092 ms, 57 requêtes | | | | | SQL / PHP / mixte |
| place-actions | 5 484-5 641 ms, 62 requêtes | | | | | |
| sourcing-decisions | 5 157-5 262 ms, 61 requêtes | | | | | |

Règle de lecture : si la médiane de ce profil est à moins de 20 % de la mesure prod, le profil reproduit la lenteur et les causes ci-dessous sont valables. Sinon, écrire pourquoi (ESI bloquée, cache Redis froid, charge du serveur pendant la mesure) avant de conclure.

## 2. Artefacts du protocole à écarter

À retirer du classement des causes (ils n'existent pas dans le trafic réel) :
- `App\Service\ESI\TokenManager::*`, `App\Service\ESI\EsiClient::prefetch`, `Symfony\Component\HttpClient` : le conteneur n'a aucun accès sortant (DNS coupé, hôtes de l'ESI et du SSO vers `127.0.0.1`), les lectures de position et d'état en ligne échouent tout de suite et le renouvellement de jeton est tenté puis refusé. `analyze.py` retire ces piles des tableaux et affiche leur durée dans la colonne « ESI artefact ms ».
- La passe 0 (froide) : démarrage du processus, opcache et APCu vides. Elle compte seulement si elle ressemble au premier appel d'un worker.
- Le pilote lui-même (`driver.php`) : déjà retiré des piles par `analyze.py`.

## 3. Causes candidates (une ligne par cause, une issue par ligne)

Pour chaque cause : la preuve chiffrée (méthode ou requête, ms par passe chaude, part de la lecture), la lecture concernée, et ce qui la distingue de la référence. Une cause qui n'a aucun chiffre dans le rapport n'est pas une cause.

| # | Cause | Lectures touchées | Preuve (méthode ou requête, ms, %) | Écart avec la référence (ms) | Gain attendu | Circuit |
|---|---|---|---|---|---|---|
| 1 | | | | | | |
| 2 | | | | | | |
| 3 | | | | | | |

Hypothèses à confirmer ou écarter, tirées de `.claude/tasks/latency-research-2026-12-30.md` section 2.3 (statut à remplir : confirmée, écartée, non mesurable ici) :

| Hypothèse | Ce qui la confirme dans le profil | Statut |
|---|---|---|
| Volume de blueprints (11 442 en prod, environ 1 s par lecture de plan) | `ProjectProductionPlanning::ownedBlueprintsOf` (`:186`) et `OriginalBlueprintFinder::visibleBlueprintsOf` (`:92`) en inclusif, requêtes sur `owned_blueprints` et `industry_activity_products` répétées | |
| État vivant du Leviathan : 39 achats, usage personnel | méthodes de `ProjectProductionPlanning::planOf` (`:57`) et de ses appelants qui grossissent entre le Leviathan et la référence ; requêtes sur `industry_project_purchases` | |
| Liste noire de groupes du projet | `plannedProductionWithBlacklistOf` (`:110`) appelée plusieurs fois (comparer le nombre de plans calculés avec la référence) | |
| Aucun atelier choisi (`workStations: []`) | méthodes de choix d'atelier par défaut qui n'apparaissent que sur le Leviathan | |
| Structures réelles et compétences | `IndustryStructureConfigRepository::findByUser`, `CachedCharacterSkillRepository::findAllSkillsForCharacter` | |
| Coût par ligne de `bom` (jobs liés, achats, marques) | `ProjectBomProvider::provide`, requêtes `industry_project_bom_line_marks` et `industry_project_job_matches` : nombre d'appels proportionnel aux lignes | |
| Sérialisation API Platform | famille `ApiPlatform` et `Symfony\Component\Serializer` dans « Where the CPU goes » | |
| Hydratation Doctrine | familles `Doctrine\ORM\Internal`, `Doctrine\ORM\UnitOfWork`, `Hydration` ; `hydrate` de l'en-tête Server-Timing | |

## 4. Issues à créer (après relecture par Sylvain)

Une issue par cause, titre en anglais au format `perf(industry): <effet attendu>`, label `perf` et `group:` du lot, circuit selon la taille du correctif, corps : mesure avant (ms et requêtes sur le Leviathan), cause (méthode ou requête, ligne), gain attendu chiffré, comment le mesurer après (même commande `run.sh profile`, même passe chaude).

| Titre proposé | Circuit | Mesure avant | Gain attendu | Dépend de |
|---|---|---|---|---|
| | | | | |

## 5. Ce que le profil n'a pas permis de trancher

Liste des écarts restants (par exemple lecture à fort `other` dans Server-Timing sans trame PHP correspondante, ou cause qui n'apparaît qu'avec l'ESI réelle) et la mesure complémentaire proposée.
