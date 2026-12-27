# Spec #1824 — le sourcing dit quand la consommation des jobs lancés est inconnue

Mode nuit : spec validée en autonomie. Suite de `1140-coverage-by-container-stock.md`.

## Contexte

Le constat principal de l'issue (consommation perdue sans container ou avec un container illisible) est déjà corrigé dans main par #1784 (`655e623f4`, postérieur au tag V0.37) : `ProjectContainerFulfillment::fulfillmentsOf()` transmet les quantités consommées dans les trois états du container, tests `#[Group('issue-1784')]`.

Reste l'attendu « consommation inconnue : le reste est inconnu, jamais le requis complet présenté comme sûr ». Dans ce cas `ProjectLineFulfillments` ne porte que l'état `Unknown`, et le sourcing, le cockpit, les actions, le plan minéral et le BOM affichent `requis − apports` sans le dire.

## Règles

1. `ProjectLineFulfillments::ofUnknownConsumption()` : état `Unknown` et `isConsumptionUnknown()` vrai. `ProjectContainerFulfillment` l'emploie quand `StartedJobConsumption::isUnknown()`, quel que soit le container. Un container illisible avec une consommation connue reste `false`.
2. `remainingOf()` est inchangé (entier, borne haute : `requis − apports`). `sourceableQuantityOf(ligne)` : `null` pour une ligne matière dont la consommation est inconnue et le reste positif, sinon `remainingOf()`.
3. `SourceMaterialActions` : l'action reste listée (réservations des autres inchangées), sa `quantity` est `null`. Les multibuy du front l'ignorent déjà et la comptent comme ignorée.
4. Cockpit : l'action suivante `source_material` a une `quantity` `null` (texte « quantité inconnue » existant). Comptes et pourcentages inchangés.
5. `GET /industry/projects/{projectId}/material-sourcing` et le plan minéral gagnent `startedJobConsumptionUnknown` (booléen). Les quantités restent, l'écran les annonce comme un maximum.
6. BOM : quand `containerStockState` vaut `unknown` et le reste est positif, la colonne « reste » affiche `≤ n` (la colonne « fourni » affiche déjà `≥ n`). Vrai aussi pour un container illisible.

## Exemples chiffrés (ligne matière, requis 38 200, apports 500)

| # | Container | Consommation | `remainingOf` | `sourceableQuantityOf` | `isConsumptionUnknown` |
|---|---|---|---|---|---|
| 1 | aucun | 3 213 connue | 34 987 | 34 987 | non |
| 2 | illisible | 3 213 connue | 34 987 | 34 987 | non |
| 3 | aucun | inconnue | 37 700 | `null` | oui |
| 4 | lisible | inconnue | 37 700 | `null` | oui |
| 5 | aucun | inconnue, apports 38 200 | 0 | 0 | oui |

## Apports et consommation

Pas de double compte : `fulfilledOf = max(apports, min(container + consommé, requis))` (inchangé).

## Hors périmètre

- Le moment où la consommation devient inconnue (`StartedJobConsumption::of`, `JobMaterialNeedsMapper`) : #1825, traitée en parallèle.
- `getRemainingQuantity()` de la ligne (réservations, plafonds d'apport, liaison automatique d'achats, besoins PI, coût BOM restant) : plafonds et estimations qui ignorent aussi le container.
- Aucun montant ni réglage retiré.

## Terme du glossaire

**Consommation des jobs lancés** : inconnue, le sourcing n'affiche plus une quantité à acheter comme sûre.
