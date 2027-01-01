---
name: fix-group
description: Traite dans un thread toutes les issues d'un label group:*, chacune selon son label circuit:* (léger, standard, complet), jusqu'à la fusion locale dans main.
argument-hint: <label group:…>
---

Groupe : `$ARGUMENTS`. Les issues d'un groupe partagent une cause racine ou les mêmes fichiers. **Un thread traite UNE issue du groupe** (la première non traitée, dans l'ordre du tri), puis s'arrête après la fusion, la fermeture et le journal : le contexte d'un thread grossit à chaque agent lancé et se relit à chaque tour, donc l'issue suivante part dans un nouveau thread, qui relit le journal et `docs/specs/` pour retrouver l'état. Exception : plusieurs issues sur une même règle (étape 1.5) restent dans le même thread.

## 1. Tri du groupe

1. `zsh -ic 'gh issue list --state open --label "$ARGUMENTS" --json number,title,labels'`.
2. Écarte les issues `circuit:decision` : elles attendent Sylvain. Note-les dans le journal.
   - Une issue labellisée `circuit:m` ou `circuit:s` dont l'attendu propose deux conceptions (un « ou » entre un choix stocké en base ou un écran de choix et une autre voie, ce qui implique un champ et une migration) est traitée comme `circuit:decision` : pas de branche, et si Sylvain est là, la question passe par `AskUserQuestion` (voies, périmètre de la première PR) ; sinon la décision attendue, avec options et recommandation, va au journal. Cas #801 : le thread de nuit a lu l'issue puis s'est bloqué.
   - Décisions déjà tranchées par Sylvain, à ne pas « corriger » : #801 (2026-11-12) les containers portant le nom du projet s'additionnent même s'ils sont dans plusieurs stations, car un projet peut s'appuyer sur des stations spécialisées (réactions, puis composants de base, etc.) ; ni choix par item id, ni station liée au projet.
3. Lis le dernier tri `.claude/tasks/caduc-sweep-*/` : une issue `corrigé` ou `caduc` n'est pas traitée, sa preuve va dans le journal. Une issue `partiel` ne garde que ce qui reste.
4. Ordre : d'abord l'issue qui porte la cause racine (souvent `circuit:l`), puis les autres. Après chaque fusion, vérifie si les suivantes sont devenues caduques (test ou `fichier::méthode` à l'appui).
5. Plusieurs issues sur une même règle : une seule spec `docs/specs/<n1>-<n2>-<slug>.md`, un seul lot rouge puis vert, chaque numéro cité dans les commits.

## 2. Circuit de chaque issue

La preuve compte, pas l'ordre : le TDD strict (spec, rouge verrouillé, vert) est réservé au `circuit:l`. Ailleurs, le thread implémente lui-même et fournit une preuve rouge.

| Label | Spec | Note de câblage (`architect`) | Implémentation | Revue |
|---|---|---|---|---|
| `circuit:s` | aucune, l'issue suffit | non | le thread, flux direct (2a) | relecteurs du diff (2a, étape 5) |
| `circuit:m` | aucune, l'issue suffit ; décisions au journal | non | le thread, flux direct (2a) | relecteurs du diff (2a, étape 5) |
| `circuit:l` | `/spec` | oui | `/tdd-red` puis `/tdd-green` | `/review` |

### 2a. Flux direct (`circuit:s`, `circuit:m`)

1. Le thread lit l'issue, localise (`grep -n`, `docs/modules/industry.md`) et implémente lui-même le code et ses tests, sans `test-writer` ni `implementer`, sans fichier `.claude/state/tdd-phase`. Exception : CSS, accessibilité, i18n ou docs pures, un seul agent `frontend-developer` ou `doc-writer` en `model: sonnet` est permis.
2. **Preuve rouge**, obligatoire dès qu'un comportement change : le test ajouté ou modifié échoue sans le correctif et passe avec. Après un commit de travail, `git checkout main -- <fichiers de production modifiés>`, lance le test (échec sur une assertion, pas sur une erreur de syntaxe), puis `git checkout HEAD -- <mêmes fichiers>` et relance (succès). Jamais `git stash` (pile partagée entre worktrees). Les deux sorties (nom du test, échec puis succès) et le commit vont au journal. Sans comportement changé (CSS, docs, code mort) : « preuve rouge : sans objet » et la raison.
3. Tests proportionnés (`/tdd-red` étape 2) et tests exhaustifs voisins (`/tdd-red` étape 5a). Un test existant dont une assertion change porte sa raison au journal.
4. `/simplify` sur le diff, puis **une seule passe de gates complets** (2b), branche rebasée sur `main`.
5. Relecteurs **en parallèle**, choisis sur le diff comme dans `/review` étape 2 (sécurité, ESI, API Platform, DDD ; `test-skeptic` si les tests ajoutés semblent faibles), puis **une seule passe de correction**. Un constat bloquant qui demande plus d'une passe : le lot passe en `circuit:l`, noté au journal.
6. Migration créée ou modifiée : validation sur base isolée comme `/tdd-green` étape 2b.

Si l'issue s'avère plus grosse que son label, change de circuit et note-le dans le journal. Jamais `backend-developer` pour un fix.

### 2b. Gates complets (tous circuits)

Une seule exécution par lot, après rebase, dans le worktree : `.claude/scripts/gates.sh <worktree>`. Le script lance en parallèle ParaTest (Unit, Integration et Functional, 4 workers), PHPStan et deptrac, Infection sur les lignes modifiées de `src/` (gate `mutation`, MSI couvert 80, comme le job CI `Mutation`) et le ratchet MSI du cœur Industry si le lot touche `src/Industry/Domain`, `src/Industry/Application` ou `tests/Unit/Industry` (gate `msi-core`, `infection-core.json5`), plus lint, Vitest (délais de test et de hook portés à 30 s, la machine est partagée entre threads) et build si `frontend/` diffère d'`origin/main` (`--front` ou `--no-front` pour forcer), restaure les fichiers suivis que le build réécrit (`tsbuildinfo`, `vite.config.js`), et rend un tableau gate, code retour, durée ; les logs sont dans `<worktree>/.claude/state/gates/`. Lot qui modifie `migrations/` : `TEST_TOKEN=<jeton> .claude/scripts/gates.sh <worktree>` (PHPUnit en série sur la base isolée, voir `/tdd-green` 2b). Code 69 de `wt-php.sh` : le `composer.lock` du worktree diffère de celui du dépôt principal, rebase le lot ou signale le dépôt principal en retard.
Le mutation testing tourne donc en local avant la PR, avec les mêmes seuils que le CI : un mutant survivant se tue dans le lot, pas dans un commit de suite après un CI rouge.

### 2c. Journal des défauts

`docs/quality/defect-log.md` reçoit une ligne par défaut qui a **franchi les preuves** : trouvé après la fusion dans `main` (Sylvain, un joueur, la prod, le CI de `main`) dans le comportement livré par un lot. Un défaut arrêté par les gates ou les relecteurs avant la fusion reste dans le journal du thread.
- Quand une issue de bug pointe un lot fusionné (PR ou commit identifiable), le thread qui la traite ajoute la ligne dans sa PR : date, issue, lot d'origine, gate franchi, cause racine, correction proposée sur le circuit (preuve, relecteur, gate, skill).
- `/skill-retro` lit ce journal : une même cause racine deux fois devient une règle automatisée ou une modification de skill.

## 3. Modèles

- En `circuit:l`, ce thread orchestre et ne lit pas `src/` ni `tests/` au-delà d'un `grep -n` ; il passe aux agents des pointeurs (fichier, méthode, `docs/modules/industry.md`).
- `circuit:s` et `circuit:m` : le thread implémente en Sonnet ; deux échecs de suite sur le même gate, il note l'état et passe le lot en `circuit:l`.
- `circuit:l` : `test-writer`, `architect`, `auditor` en Opus ; `implementer`, relecteurs, `test-skeptic` en Sonnet (fixés dans les fichiers d'agent). Un `implementer` qui bute deux fois sur le même échec : relance le lot avec `model: opus` plutôt que de boucler.

## 4. Technicité du lot (autonomie de push et de fermeture)

Elle se calcule sur le diff de la branche (`git diff main...HEAD`), jamais sur l'impression. Le niveau est le plus haut des critères atteints. Un label `tech:3` posé par Sylvain sur l'issue force le niveau 3.

| Niveau | Critères (un seul suffit pour monter) | Push de `main` | Issue |
|---|---|---|---|
| 1 routine | aucun critère des niveaux 2 et 3 : correctif ou fonctionnalité contenus dans un module, tests et gates verts | seul, si le brief du thread l'autorise | fermée seule |
| 2 sensible | migration ; nouveau endpoint ESI, scope ou sync planifiée ; nouvelle ressource API exposant des données d'un utilisateur ou d'une corporation ; montant affiché modifié ; reste volontairement ouvert (lot partiel) ; défaut hors comportement corrigé par l'étape 3b de `/tdd-green` (liste exhaustive, lint, conflit de rebase), fichier et raison au journal | seul, si le brief l'autorise, après une revue `security-reviewer` sans constat bloquant | reste ouverte avec un commentaire qui dit ce qui reste, sauf si Sylvain l'a dit fermable |
| 3 critique | code d'authentification, voter ou scoping ; suppression ou purge de données ; nouvelle dépendance ; code Industry ; Makefile, `.docker/`, CI ou déploiement ; verrou de phase levé hors de l'étape 3b de `/tdd-green` ; gate rouge non expliqué ; assertion d'un test verrouillé modifiée (`git diff main...HEAD -U0 -- tests frontend/tests` ajoute ou retire une ligne `assert*`, `expect(` ou `#[DataProvider]`) | jamais : fusion locale seulement, push à Sylvain | jamais fermée seule, commentaire en attente |

- Sans mention dans le brief du thread, le push reste à Sylvain quel que soit le niveau (règle globale).
- Le niveau et ses critères atteints vont dans le journal avant la fusion (`niveau 2 : migration, nouvel endpoint ESI`), puis dans le rapport final.
- Un doute entre deux niveaux : le plus haut.

## 5. Fusion de chaque lot

1. Rebase sur `main`, puis les gates complets (2b) et les relecteurs (2a étape 5, ou `/review` en `circuit:l`) : c'est l'unique passage de la batterie complète.
2. Fusion fast-forward dans `main`. Si le checkout principal est sur `main` : `git -C /home/sdu/Documents/projects/perso/evetools merge --ff-only <branche>`. Sinon (autre branche courante, constaté le 2026-11-03), n'y touche pas : depuis ton worktree, `git fetch . <branche>:main` (refus automatique si ce n'est pas un fast-forward).
3. Après la fusion et les gates verts, **si la technicité du lot (section 4) l'autorise** : `git push origin main` (fast-forward seulement, jamais `--force`, jamais de tag). Sinon, laisse `main` local et note-le dans le journal. Si le push est rejeté, ne résous rien : note-le dans le journal et dans le rapport.
4. Si la technicité l'autorise, ferme chaque issue dont le correctif est entièrement dans `main` : `zsh -ic 'gh issue close <n> --reason completed --comment "Corrigé dans main (<sha>) : <une ligne>."'` (commentaire en français, sans attribution IA). Une issue partielle, ou dont une décision reste ouverte, reste ouverte avec un commentaire qui dit ce qui reste. Vérifie l'état avec `gh issue view <n> --json state` avant et après (le push d'un autre thread ou une fermeture manuelle est possible).
5. Nettoyage, seulement quand tous les commits du lot sont dans `origin/main` (`git cherry origin/main <branche>` ne liste aucune ligne `+`, ou la PR du lot est fusionnée et sa pointe est celle de la branche) : copie les notes non suivies de `.claude/tasks/` du worktree dans `.claude/tasks/archive/` du checkout principal, puis `git worktree remove <worktree>` (sans `--force` ; s'il refuse, liste ce qui reste au journal et laisse le worktree), `git branch -D <branche>` et `git push origin --delete <branche>` si elle existe sur le remote. PR encore ouverte ou lot gardé en `main` local : ne retire rien et note-le au journal.

**PR d'un lot `circuit:s` ou `circuit:m`** (règle de Sylvain du 2026-12-29) : le thread la fusionne lui-même dès que tous ses checks sont verts, quel que soit le niveau de technicité (la colonne « Push de `main` » de la section 4 ne s'applique pas à cette fusion). PR ouverte et liée, `watch_pull_request`, puis aux checks verts `gh pr merge <n> --rebase --delete-branch` et `unwatch_pull_request`. `main` est protégée (2027-01-02) : les six checks CI sont requis et la PR doit être à jour avec `main`. Fusion refusée parce que la PR est en retard (`gh pr view <n> --json mergeStateStatus` rend `BEHIND`) : `gh api -X PUT repos/srekcud/evetools/pulls/<n>/update-branch -f update_method=rebase`, puis attendre de nouveau les checks verts avant `gh pr merge`. Jamais `--auto` (désactivé sur le dépôt), jamais `--admin` (contourne la protection). Check rouge, PR en conflit ou brouillon : pas de fusion, état au journal et dans le rapport. L'issue se ferme par le `Closes #N` de la PR : vérifie-le avec `gh issue view <n> --json state`, puis nettoyage (étape 5). `circuit:l` : la fusion reste à Sylvain.

Le mode nuit est le mode par défaut : les gates 🚦 de `/spec` et `/tdd-red` sont validés en autonomie. Ils restent à Sylvain seulement en mode jour, s'il le demande (consigne ou brief du thread). `circuit:decision`, la technicité (section 4) et la fusion des PR ne changent pas.

## 4b. Budget de tokens

Décision de Sylvain (2026-11-04) : une issue coûtait environ 1,2 M de tokens de sous-agents (spec 200 à 280 k, rouge 330 à 440 k, vert 350 à 410 k, revue 80 à 130 k).
- **Spec : 120 lignes au plus** (règles numérotées, tableau d'exemples chiffrés, cas limites, hors périmètre, décisions ouvertes). Ni tableau de clés i18n, ni liste d'endpoints détaillée, ni annexe harnais : l'implementer tranche. Pas de nouvelle maquette quand une maquette retenue existe.
- **Tests : proportionnés** (voir `/tdd-red` étape 2). `test-writer` en Sonnet par défaut ; `model: opus` seulement pour un calcul métier pur (répartition, dette, quantité, prix).
- **Revue sécurité : une par groupe**, pas une par issue (voir `/review`).
- Le rapport de chaque sous-agent donne ses tokens ; le thread les reporte par phase dans le journal pour mesurer l'écart. En flux direct (2a), il note la durée du lot (début, PR) et les tokens des relecteurs.

## 6. Rapport final (10 lignes max, en français)

Une ligne par issue du groupe : fermée (commit), caduque (preuve), en attente de décision, bloquée (raison). Dis si `main` est poussé (dernier commit) et si le worktree et la branche du lot sont retirés. Puis les actions prod (migration, commande console).
