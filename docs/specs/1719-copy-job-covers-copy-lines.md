# Spec #1719 : un job de copie de N runs couvre plusieurs lignes de copie

Mode nuit : spec validée en autonomie, arbitrages tranchés sur la recommandation (voir « Décisions »). Aucune migration.

## Contexte

Un projet planifie 16 lignes de copie d'un run du même blueprint (plafond de runs d'un BPC à 1, une ligne par BPC, #1450 ; #1717 garde ce découpage et ne regroupe qu'à l'affichage). Un job ESI de copie de 10 runs tourne à la station prévue. Attendu : 10 copies en production, 6 à lancer. Constat : aucune ligne n'est couverte par le rapprochement automatique, et le Flow et le cockpit comptent les 16 copies « à lancer ».

## Preuves de l'issue

| Preuve | Verdict |
|---|---|
| `JobMatchPlanner::plan` ne lie un job qu'à une ligne dont le reste est au moins égal aux runs du job, sinon `JobToAssign` aux candidats `oversized` | **Vraie** (`fittingCandidates`, boucle `oversizedByJobId`). Voulu par #1193 R1 (« jamais un job plus gros ») et #1250 R6 (« le rapprochement automatique reste job entier »). Aucun correctif passé (`git log -S oversized`). |
| `IndustryProjectJobMatch::runs` porte une part distincte des runs du job, sans migration | **Vraie** (#1250) : `createJobMatch(..., ?int $runs)`, `copyJobState` garde la part et proratise `cost`, `successfulRuns` nul pour une part. Index simples sur `bom_line_id` et `esi_job_id`, aucune contrainte d'unicité. |
| `GET .../chain` rattache le job à un nœud alors que `GET .../bom` montre `matchedRuns: 0` pour la même ligne | **Fausse pour une même ligne.** Chaîne (`ProjectChainBuilder::jobsOf`, `computedJobStatusOf`) et BOM (`ProjectBomProvider::mapToResource`) lisent les mêmes `IndustryProjectBomLine::getJobMatches()`. Un nœud actif avec ce job porte donc un match, visible aussi dans la BOM de cette ligne. Le planificateur ne peut pas le créer ; seul un lien manuel le peut (`ManualJobLinker` ou attribution d'un job à attribuer : part par défaut = toutes les runs libres, sans plafond au reste de la ligne), soit 10 runs sur une ligne d'un run. La ligne lue à 0 dans la BOM est une autre des 16 lignes identiques. [À confirmer sur les données du projet.] Une reconstruction en place (`reconcileBomLines`) est exclue : hors brouillon, `assertNoLineIsCutBelowItsProgress` refuse une part liée supérieure aux nouveaux runs. |

## Règles

1. **Répartition d'un job de copie.** Un job ESI de copie (activité 5) dont les runs dépassent le reste de **chaque** ligne de copie éligible couvre plusieurs lignes de copie d'un même projet. Ces lignes reçoivent chacune un `IndustryProjectJobMatch` automatique dont `runs` est la part couverte : leurs restes totalisent jusqu'aux N runs du job.
2. **Un job qui tient dans une ligne** suit le chemin actuel, inchangé : une ligne, un match aux runs du job (cas d'une ligne de 16 copies).
3. **Projet bénéficiaire.** La répartition se fait seulement si un projet l'emporte nettement, avec les signaux existants (`intent`, `place`, `structure` ; score décisif = meilleur score statique de ses lignes au reste positif ; `exact_fit` et l'ancienneté ne départagent pas). Sinon le job reste un job à attribuer avec ses candidats `oversized`, comme aujourd'hui.
4. **Ordre de remplissage déterministe.** Les lignes du projet bénéficiaire au reste positif sont prises par score statique décroissant, puis par identifiant de ligne croissant. Chacune reçoit `min(reste de la ligne, runs du job non encore répartis)`.
5. **Ordre des jobs.** La répartition passe après les liens de jobs entiers de la passe, sur les restes laissés par ceux-ci, job par job par identifiant ESI croissant. Un job réparti réduit les restes avant le suivant.
6. **Excédent.** Si les restes du projet bénéficiaire totalisent moins que les runs du job, toutes ses lignes sont remplies. Les runs restantes restent libres au sens de #1250 (partageables à la main) ; le job n'est pas un job à attribuer.
7. **Signaux d'une part** : les signaux statiques de sa paire, jamais `exact_fit`.
8. **Job déjà lié** (une part dans ce projet ou dans un autre) : jamais réparti ni complété par la passe (#1250 R6 inchangé). Les liens gardés d'une passe précédente comptent dans les restes (#1245).
9. **Effets sur les lecteurs.** BOM (`matchedRuns`, `jobMatches`), chaîne (statut et `jobs` du nœud), cockpit et Flow lisent les matches par ligne : aucune logique nouvelle, chaque ligne couverte compte sa part.
10. **Un job réparti compte pour un job.** Les parts d'un même job ESI forment un seul groupe dans `ProjectJobGroup` (jobs en cours, fil d'activité `jobs_detected` et `jobs_finished`) : `jobCount` 1, `runs` et `cost` = somme des parts. Les heures d'un projet terminé (`CompletedProjectFiguresLoader`) comptent un job une fois.
11. **Fabrication, réaction, invention** : inchangées. Un job surdimensionné de ces activités reste un job à attribuer `oversized`.

## Exemples chiffrés (tests rouges)

| # | Lignes de copie (reste) | Job(s) ESI de copie | Résultat |
|---|---|---|---|
| E1 | projet A : 16 × 1 | J1 10 runs, actif, station prévue | 10 lignes (plus petits ids) avec un match de 1 run, signaux `[structure]` ; 6 lignes sans match ; cockpit : 6 copies à lancer ; chaîne : 10 nœuds `active`, 6 `todo` |
| E2 | A : 1 ligne de 16 | J1 10 runs | inchangé : 1 match de 10 runs, reste 6 |
| E3 | A : 16 × 1 | J1 20 runs | 16 matches de 1 run, 4 runs libres, aucun job à attribuer |
| E4 | A : 16 × 1 | J1 10 runs, J2 6 runs (id J1 < J2) | J1 sur les 10 premières lignes, J2 sur les 6 suivantes ; 0 à lancer |
| E5 | A : 16 × 1, dont 10 déjà liées à J1 (passe précédente) | J1 gardé, J2 6 runs | J1 inchangé, J2 sur les 6 lignes libres |
| E6 | A : 16 × 1 | J1 10 runs avec une part manuelle de 4 dans le projet B | J1 non réparti dans A, aucun match créé |
| E7 | A (plus ancien) et B : 16 × 1 chacun, aucun signal | J1 10 runs | aucun match ; J1 job à attribuer, 32 candidats `oversized` |
| E8 | A : 16 × 1 à la structure du job ; B : 16 × 1 ailleurs | J1 10 runs | 10 lignes de A, aucune de B |
| E9 | A : 16 × 1 | J1 10 runs `delivered` | 10 matches de 1 run ; 10 nœuds `done` |
| E10 | A : 16 × 1, J1 réparti sur 10 lignes | J1 passe `cancelled` | les 10 matches libérés (`releaseMatchesWithoutOutput`), 16 lignes sans match |
| E11 | A : L1 5, L2 1, L3 1, L4 1 (ids croissants, aucun signal) | J1 6 runs | L1 : 5 runs, L2 : 1 run, L3 et L4 sans match |
| E12 | A : 16 × 1, J1 coût 1 000 000 | J1 10 runs | chaque part `cost` 100 000, `successfulRuns` nul |
| E13 | A : ligne de fabrication de 10 | job de fabrication de 12 | inchangé : job à attribuer `oversized` |
| E14 | J1 réparti sur 10 lignes, actif | jobs en cours du projet | 1 groupe, `jobCount` 1, `runs` 10 ; une seule activité `jobs_detected` |

## Cas limites

- Ligne de copie au reste 0 ou couverte par le stock : jamais candidate (inchangé).
- Ligne avec un lien manuel : non recalculée (`hasManualJobMatch`), donc hors répartition.
- Ligne de copie de fabrication et ligne de copie T1 d'invention du même blueprint : toutes deux éligibles au même job 5 (limite connue #1193, #1204) ; l'ordre de la règle 4 tranche.
- Unités : la passe compare les runs du job ESI aux runs des lignes (#1193 D1). C'est exact quand une copie porte un run (cas de l'issue). Pour des BPC de plusieurs runs, le nombre de copies et `licensed_runs` (non stockés) seraient l'unité juste (voir Hors périmètre).

## Accès et fraîcheur

Aucun nouvel identifiant ni endpoint. Personnages de l'owner et des participants acceptés, jobs démarrés depuis la création du projet, jobs rejetés exclus : contrôles existants de `IndustryJobMatcher::matchOpenProjects`, inchangés.

## Tests existants contredits

- `tests/Unit/Service/Industry/IndustryJobMatcherTest.php::testACopyingJobLargerThanTheRunsOfTheCopyLineIsNeverMatched` : une ligne de copie de 10 et un job de 12 donnent désormais un match de 10 runs et 2 runs libres (règles 1 et 6).
- `tests/Unit/Industry/Domain/JobMatching/JobMatchPlannerTest.php`, `JobMatchPlannerCandidateSelectionTest.php` : les cas `oversized` (`testAJobTooLargeFor…`, `testAJobWithMoreRunsThanTheRemainderOfEveryLine…`) restent vrais pour un job non répartissable. La répartition doit être une propriété du job d'entrée qui vaut « non » par défaut, et une affectation de job entier garde sa forme actuelle.
- `ProjectRunningJobsReaderTest`, `ProjectJobActivityRecorderTest` : aucun test contredit (deux jobs distincts sur deux lignes restent deux groupes).
- Specs #1193 R1 et #1250 R6 / Hors périmètre : nuancées pour la copie (glossaire mis à jour).

## Hors périmètre

- Répartition des jobs de fabrication, de réaction et d'invention surdimensionnés (suite possible).
- Stockage de `licensed_runs` et comptage en copies pour les BPC de plusieurs runs (migration de `cached_industry_jobs`, suite possible).
- Lien manuel d'un job de copie sur une ligne plus petite : part par défaut plafonnée au reste de la ligne, ou répartition manuelle (suite possible). Pour réparer le projet de l'issue : délier le lien manuel, la passe suivante répartit.
- Regroupement à l'affichage des lignes de copie (#1717).

## Termes du glossaire

- Ajouté : **Job de copie réparti**.
- Modifiés : **Job lié** (exception copie à « jamais un job plus gros »), **Job à attribuer** (`oversized` hors copie répartie).

## Décisions (nuit)

1. **Excédent libre** plutôt que job signalé : un job de 20 sur 16 lignes laisserait sinon les 16 copies invisibles, le symptôme de l'issue. Les 4 runs restent partageables à la main (#1250).
2. **Copie seulement**, signalée au planificateur par l'appelant (activité 5) : la fabrication garde la règle du job entier.
3. **Un seul projet bénéficiaire**, mêmes signaux que l'existant. L'excédent ne va pas à un projet perdant.
4. **Répartition seulement si aucune ligne ne tient le job** : sans cela, les jobs qui tiennent dans une ligne seraient dispersés.
5. **Job déjà lié jamais complété** (#1250 R6) : stabilité des liens et absence de course avec les parts manuelles.
6. **Comptage par job** (règle 10) inclus : sans lui, un job réparti sur 10 lignes donnerait 10 entrées dans le fil d'activité et les jobs en cours, et 10 fois ses heures dans un projet terminé.
7. **Preuve « même ligne »** écartée. Le nœud rattaché vient très probablement d'un lien manuel à part pleine, non réparé automatiquement (choix de l'utilisateur, ligne non recalculée).
