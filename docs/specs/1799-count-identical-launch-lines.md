# #1799 — Count identical launch lines once, copy lines included

Circuit `m`, mode nuit. **Front seulement** : la BOM, le plan et `GET .../place-actions` ne changent pas (une ligne de BOM par BPC reste la règle, #1450).

## Contexte

Les lignes de copie d'invention sont des `launch_job` comme les autres (même produit, même station, mêmes runs). Le regroupement de #1803 (`identicalActionRows`) les couvre déjà dans la liste de À faire (« n × 1 run to launch ») et dans les cartes du Flow (`buildFlowGrid`, `count` et `memberKeys`). Reste le compte : le badge de l'onglet À faire (`openActionCount` du store) et le résumé « n actions » de la page À faire comptent encore les lignes une à une, donc 15 copies identiques donnent 15 là où la liste en montre 1. Décision de Sylvain (2026-12-27) : option (b), le compteur compte les groupes.

## Règles

R1. Le nombre d'actions ouvertes est le nombre de lignes après regroupement des `launch_job` identiques (`identicalActionRows(actions).length`), même règle d'identité que la liste. Les autres codes ne sont jamais regroupés.

R2. Le badge de l'onglet À faire (lu avec `fetchOpenActionCount`, `fetchAll`) et le résumé de la page À faire suivent R1. Le nombre de projets du résumé ne change pas.

R3. Une ligne regroupée dont les runs sont inconnus (`quantity` null) affiche aussi son nombre : « n × runs to define » (aujourd'hui le nombre est perdu dans ce cas).

R4. Le Flow suit déjà la règle de #1803 pour toute ligne `launch_job`, copies comprises : aucun changement, une garde de test le prouve avec des copies.

## Exemples

| Actions | Badge et résumé |
|---|---|
| 15 copies identiques (même produit, station, 1 run) | 1 |
| 15 copies identiques + 1 achat | 2 |
| 2 copies de runs différents | 2 |
| 2 copies identiques de 2 projets | 2 |
| aucune | 0 (pas de badge) |

## Hors périmètre

La BOM, le plan, l'API. Distinguer une copie d'une fabrication du même produit à la même station : `PlacedAction` ne porte pas son activité, les deux ne se regroupent que si tout est identique (même produit, même station, mêmes runs), ce qui est une ligne indiscernable pour le lecteur ; ajouter l'activité à `PlacedAction` est une piste séparée.

## Décisions

D1. Aucune migration, aucune commande de rattrapage : les projets d'avant la V0.37 se comportent comme les nouveaux.
D2. Le détail repliable de À faire reste le moyen de revoir les n lignes.
