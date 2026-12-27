# #1853 · Project to do : répartition par pilote repliée

## Contexte

Le panneau latéral « Project to do » de la page projet (`ProjectFlowActions` → `TodoPlaceGroup`,
prop `projectScoped`) affiche sous chaque action `launch_job` le tableau complet par pilote.
Avec plusieurs réactions, le panneau s'étale sur plusieurs écrans.
Maquette validée : `docs/design/mockups/project-todo-job-split.html`.

Frontend seul : ni backend, ni migration, ni action prod.

## Règles

1. Panneau projet (`projectScoped`) : la répartition est repliée par défaut. Sous chaque action
   qui a une répartition, une bascule `▸ Split across N pilots` (style du bouton
   « Show the N lines ») ; aucun tableau n'est affiché.
2. N est le nombre de lignes de la répartition, ligne « Any pilot » comprise. Pluriel accordé.
3. Un clic sur la bascule ouvre le tableau de cette action (`▾`), un second clic le referme.
   La bascule porte `aria-expanded`.
4. La bascule n'est pas la ligne de l'action : elle n'émet pas `select-action`, et la ligne
   de l'action ouvre toujours le détail.
5. Plusieurs actions peuvent être dépliées en même temps ; chaque action a son état.
   L'état n'est pas retenu au rechargement.
6. Tableau du panneau : en-tête `Pilot | Jobs × runs | Runs | (Copy)` ; la cellule des jobs et
   les en-têtes ne passent pas à la ligne ; un nom de pilote long est tronqué avec le nom
   complet en infobulle. Contenu et copie inchangés.
7. Hors panneau projet (page Industry To-do, `StationTodoSection`) : inchangé, tableau toujours
   affiché, sans bascule, en-tête « Jobs × runs per job ».
8. Libellés neufs en FR et EN sous `industryTodo.jobSplit` (bascule, en-tête court).
   FR : « Répartie sur N pilotes ».

## Exemples

Jobs de l'action : Bravo 3 × 68 et 7 × 67, Alpha 10 × 67, sans pilote 1 × 100.

| Contexte | Geste | Résultat |
|---|---|---|
| panneau projet | aucun | bascule « Split across 3 pilots », aucun tableau |
| panneau projet, FR | aucun | bascule « Répartie sur 3 pilotes » |
| panneau projet | clic bascule | 3 lignes, « 3 × 68 + 7 × 67 » ; en-tête « Jobs × runs » ; `aria-expanded` vrai |
| panneau projet, déplié | clic bascule | plus de tableau |
| panneau projet | clic bascule | aucun `select-action` émis |
| panneau projet, 2 actions | clic bascule de la 1re | tableau sous la 1re seulement |
| panneau projet, 2 actions | clic sur les 2 bascules | 2 tableaux |
| panneau projet, 1 seul pilote, 2 jobs | aucun | « Split across 1 pilot » |
| page To-do | aucun | 3 lignes affichées, aucune bascule, « Jobs × runs per job » |

## Cas limites

- Action d'un seul job, ou autre que `launch_job` : ni bascule ni tableau.
- Lignes identiques regroupées (« Show the N lines ») : chaque ligne affichée (tête et membres
  dépliés) a sa propre bascule et son propre état.
- Copie : bouton, retour « Copied » et message d'échec inchangés dans le tableau déplié.

## Accès et fraîcheur

Aucun changement : mêmes données déjà chargées, aucun nouvel appel.

## Tests existants modifiés

- `frontend/tests/components/industry-todo/todoPlaceGroupJobSplit.spec.ts` :
  « draws the grid under a row that is a button when the group is scoped to a project »
  attend les lignes sans clic ; il doit d'abord déplier.

## Hors périmètre

Page Industry To-do, mémorisation de l'état, bouton « tout déplier ».

## Glossaire

Aucun terme ajouté (« Répartition des jobs » existe déjà).

## Décisions

Comportement validé par Sylvain (commentaire de #1853). Tranché en mode nuit :
N compte la ligne « Any pilot » (règle 2) ; état par ligne affichée (cas limites).
