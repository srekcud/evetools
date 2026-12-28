# #1905 — Durée max des jobs : stockée par utilisateur, prise en compte au découpage

## Règles

1. `IndustryUserSettings.maxJobDurationDays` (flottant, en jours) : défaut 2, minimum 0,5. Un utilisateur sans réglage a 2.
2. `GET /api/industry/settings` le rend ; `PATCH` l'écrit. Absent ou `null` : inchangé (comme les autres champs).
3. Valeur sous 0,5 ou au-dessus de 3650 : 422 (même mécanisme `Assert` que les autres champs de l'input), rien n'est écrit.
4. Au lancement, chaque job d'une ligne fabrication ou réaction est plafonné au nombre de runs dont la durée tient dans la durée max de l'utilisateur qui lance, en plus du plafond du blueprint.
5. Nombre de jobs = max(runs / plafond blueprint, runs / plafond durée, slots libres), répartition égale inchangée.
6. Un run plus long que la durée max : le plafond vaut 1 run (jobs d'un run).
7. La durée est celle du planning du projet (temps de base, TE de la ligne, compétences du personnage, bonus de la structure prévue) : `PlanningLine::durationOf`.
8. Les jobs d'une ligne ont un seul plafond : celui du personnage le plus lent parmi ceux qui ont un slot libre de l'activité ; aucun slot libre : le plus lent de tous les personnages connus du lecteur.
9. Durée inconnue (temps de base ou TE absent, structure prévue introuvable, aucun personnage avec compétences) : pas de plafond durée, découpage actuel.
10. Le champ « Durée max des jobs » des réglages Industrie lit et écrit cette valeur ; il survit au rechargement.
11. Aide FR et EN : le réglage pilote le découpage au lancement.

## Exemples (1 h par run)

| Runs | Plafond blueprint | Slots libres | Durée max | Jobs |
|---|---|---|---|---|
| 100 | 200 | 1 | 2 j | 34, 33, 33 |
| 100 | 200 | 1 | 10 j | 100 |
| 100 | 200 | 5 | 2 j | 5 × 20 |
| 1 (3 j par run) | 200 | 1 | 2 j | 1 |

## Hors périmètre

- Planning du projet (`/planning`), copies et invention.
- Plafond différent par personnage sur une même ligne.

## Décisions prises (mode nuit)

- 422 plutôt que ramener à 0,5 ; borne haute 3650 jours pour refuser les valeurs non finies.
- Règle 8 : un plafond unique et prudent, aucun job ne dépasse la durée quel que soit le personnage.
