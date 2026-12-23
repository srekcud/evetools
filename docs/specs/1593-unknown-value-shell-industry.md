# #1593 : UnknownValue à la place des tirets et zéros, shell et industrie

Source : issue #1593, `.claude/tasks/ux-audit-2026-12-23/shell-transverse.md` §1.6 et §3.2, `industry.md` §7.7, §10.3, §12.2. Front seul. Après #1558 (`UnknownValue` avec `reason`, `data-*` transmis à la racine).

## Règles

1. **Un inconnu s'écrit `UnknownValue`**, jamais `—`, `-`, `0` ni « Valeur inconnue » en italique. Un vrai zéro s'écrit `0`. Le tiret reste réservé au « sans objet » (ex. colonne « En cours » d'un blueprint qui n'est pas utilisé).
2. **Tranquility (`MainLayout`)** : l'indicateur est visible à toutes les largeurs. Sous `xl`, seul le losange coloré reste, avec `aria-label` (même texte que le titre) et un texte `sr-only` ; à partir de `xl`, texte complet. Joueurs inconnus (`players` absent ou non numérique) : `UnknownValue` à la place du nombre, titre sans « 0 joueur ». `players === 0` reste affiché `0`. `vip: true` affiche « VIP » en ambre.
3. **Un composable `useEsiStatus`** porte les deux contrôles ESI : l'état du serveur (`/latest/status/`, joueurs, VIP, 420, erreur) pour `MainLayout`, et la santé des endpoints (`/status.json`, maintenance, dégradé, injoignable) pour `Login`. Comportement et messages de `Login` inchangés.
4. **Dashboard** : un solde total inconnu s'affiche `UnknownValue`. **Appraisal** : dans le tableau copié, un prix ou un total inconnu s'écrit avec le libellé `shopping.unknown`, plus `-`.
5. **ProjectTransportSection et CompanionTransportPane** : chaque absence (origine, destination, volume, quantité, ETA de production) est un `UnknownValue` portant `data-unknown="true"`.
6. **Invention** (`ProjectInvention`, `InventionOptionsPanel`) : un écart de coût `null` est un `UnknownValue`, un écart `0` s'écrit `0`. Plus aucune fusion de `null` et `0`.
7. **ProjectCourier** : origine, destination, volume, collatéral, récompense, lieu inconnus sont des `UnknownValue` ; le texte copié dans le presse-papiers utilise `common.unknownValue`, plus `—`.
8. **IntermediateStockProposal** : `containerQuantity === null` est un `UnknownValue`, `0` s'écrit `0`.
9. **StationView** : la tuile « accès » sans information d'accès est un `UnknownValue`.
10. **FactoryBlueprints** : un blueprint sans division ni propriétaire connu affiche un `UnknownValue` dans « Où ». La colonne « En cours » garde le tiret.
11. **Structure sans nom** : `SellStructureSelect` et `GroupIndustryDetail` n'écrivent plus `Structure ${id}` ; la clé `groupIndustry.sellStructure.unnamed` (« Unnamed structure (access lost?) », FR équivalent) donne le libellé de l'option (le `?` final du libellé la signale comme inconnue : une `<option>` ne peut pas contenir de composant).

## Exemples

| Cas | Avant | Après |
|---|---|---|
| `players: null`, `xl` | « ESI OK - 0 players online » | `UnknownValue` + titre « ESI OK - players unknown » |
| `players: 0` | rien affiché | `0` |
| `vip: true` | ignoré | « VIP » ambre |
| écart invention `0` | `—` | `0` |
| écart invention `null` | `—` | `UnknownValue` |
| `containerQuantity: null` | `—` | `UnknownValue` |
| `ownerName: null`, sans division | `—` | `UnknownValue` |
| nom de structure absent | « Structure 60003760 » | « Unnamed structure (access lost?) » |

## Hors périmètre

`UnknownContributionValue` (tiret violet pointillé) et ses autres appelants, `GroupCompanion`, `ProjectSellOrdersCard`, `CompanionLinePlace`, `CompanionJobActivityRuns` (même motif, autres écrans : question dans le journal), `RevenueLineGrid`, `MoonChunkName`, les modules hors shell et industrie, aucune clé i18n supprimée.

## Décisions ouvertes

Aucune.
