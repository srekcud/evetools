# 1557 : raccourcis k/m/b dans les champs ISK

Issue : #1557. Circuit `circuit:m`. Front seul, aucune route, aucune migration.

## Règles

1. `parseIskValue` (`frontend/src/composables/useIskParser.ts`) devient strict. Après retrait des espaces et des virgules, seul `^-?(\d+\.?\d*|\.\d+)[kmb]?$` (insensible à la casse) est lu ; tout le reste renvoie `null` (`abc`, `1x`, `1bb`, `1k2`, `--5`, `1e9`, `k`). Le résultat reste arrondi à 2 décimales. Chaîne vide ou blanche : `null`. Un nombre négatif est lu tel quel (`-5k` = `-5000`) ; le refus des négatifs est la charge de `IskInput`.
2. Nouveau composant `frontend/src/components/common/IskInput.vue`, `v-model` de type `number | null`.
   - `<input type="text" inputmode="decimal" autocomplete="off">`, `inheritAttrs: false` : `id`, `class`, `data-testid`, `aria-label`, `placeholder`, `disabled`, `required`, `name` et `@change`/`@blur` vont sur l'`<input>`. Racine : un `div` en colonne qui ne change pas la largeur fixée par `class`.
   - Props : `modelValue: number | null`, `min?: number` (défaut `0`).
   - Chaque frappe émet `update:modelValue` avec `parseIskValue(texte)`. Texte vide : `null`, champ non invalide. Texte non vide dont la lecture est `null`, ou lecture `< min` : `null` et champ invalide.
   - Le texte saisi reste tel quel au blur (aucun reformatage). Le champ garde son propre texte ; il ne le réécrit depuis `modelValue` que si la valeur reçue diffère de la lecture du texte courant (remise à zéro ou préremplissage du parent, y compris `null` qui vide le champ valide). Un texte invalide n'est pas effacé par un `null` identique.
   - Invalide : classe `border-red-500` en plus des classes de l'appelant, `aria-invalid="true"`, message `common.iskInput.invalid` (`data-testid="isk-input-invalid"`) sous le champ, relié par `aria-describedby`.
   - Valide et non vide : indice `data-testid="isk-input-hint"` sous le champ, `= ` suivi de `formatIskFull` (`useFormatters`) pour un entier, `formatIskExact` s'il a des décimales. Les deux se lisent dans la langue de l'interface. Style HUD : `text-xs font-mono text-slate-500`, `tabular-nums`, `truncate` pour qu'un indice de milliards ne déborde pas du champ.
   - Aucune valeur par défaut plausible : jamais `0` pour un texte illisible.
3. Clés i18n `common.iskInput.invalid` (FR et EN) : `Valeur invalide : un nombre, avec k, m ou b (ex. 1,5m)` / `Invalid value: a number, optionally with k, m or b (e.g. 1.5m)`. Les tests i18n de parité des clés doivent rester verts.
4. Champs migrés vers `IskInput` (liste de l'issue, plus ceux trouvés par le grep, tous des montants ISK) :

| Composant | Champ |
|---|---|
| `group-industry/LinePurchases.vue` | `manualUnitPrice` |
| `group-industry/SalesTable.vue` | `saleForm.unitPrice` |
| `group-industry/ContributeModal.vue` | `estimatedValue` |
| `group-industry/ContributionTable.vue` | `editValue` |
| `group-industry/ProjectSetupStations.vue` | `thresholdDraft` |
| `group-industry/NewProjectModal.vue` | `minimumOutsideSaving` |
| `industry/BatchScanTab.vue` | `bpcPriceInput` |
| `industry/FeesConfig.vue` | `exportCostPerM3`, `jumpBridgeCostPerM3` |
| `industry/ProductionOpportunitiesCard.vue` | `capitalInput` |
| `ledger/pve/AddExpenseDialog.vue` | `newExpense.amount` |
| `ledger/pve/AddLootSaleDialog.vue` | `newLootSale.amount` |
| `ledger/pve/LootSaleActions.vue` | `sale.price` |
| `market/AlertFormModal.vue` | `threshold`, seulement quand l'alerte porte sur un prix |
| `views/Appraisal.vue` | `transportCostPerM3` |

   Restent des `type="number"` : `EscalationFormModal` (`formPrice` est un prix en millions d'ISK : suffixe `m`, suggestions `150m` ; `IskInput` lirait `150m` comme 150 000 000 dans un champ en millions, décision à prendre par Sylvain), quantités, runs, ME/TE, pourcentages, durées, jours, minutes, `MoonTaxRefineryForm` (taux de taxe, pas de l'ISK), `MiningValuationControls` (taxe d'export en %).
5. Chaque formulaire garde sa validation, ses `min` et son bouton désactivé. Là où un nombre était exigé, `null` est refusé (le bouton reste désactivé ou l'erreur de champ s'affiche) ; la charge envoyée à l'API reste un `number` ou le champ est omis comme avant, jamais une chaîne. Les `ref<number | string>` de ces champs deviennent `ref<number | null>` ; le test `typeof x === 'number'` devient `x !== null`.
6. Une contrainte `step` ne sert plus (le navigateur ne valide plus) : le `min` du formulaire est porté par la prop `min` de `IskInput` quand il vaut autre chose que `0`. `ProductionOpportunitiesCard` garde sa règle actuelle (entier strictement positif) dans `applyCapital`.
7. Aucun commentaire dans le code, aucun nom de joueur, de personnage ou de corporation dans le code, les tests et les données de test.

## Exemples

| Saisie | `parseIskValue` | `IskInput` émet |
|---|---|---|
| `1k`, `1K` | 1000 | 1000 |
| `1m`, `1M` | 1000000 | 1000000 |
| `1b`, `1B`, `2b` | 1000000000, 2000000000 | idem |
| `1.5b` | 1500000000 | 1500000000 |
| `250.5m` | 250500000 | 250500000 |
| `1 500 000`, `1,500,000` | 1500000 | 1500000 |
| `1500000` | 1500000 | 1500000 |
| `` (vide), `   ` | `null` | `null`, valide |
| `abc`, `1x`, `1bb`, `1k2`, `k` | `null` | `null`, invalide |
| `-5k` | -5000 | `null`, invalide (min 0) |

Indice pour `2b` en `en` : `= 2,000,000,000 ISK`. Pour `1.234b` : `= 1,234,000,000 ISK`. Pour `250.55` : `= 250.55 ISK`.

## Cas limites

- Préremplissage par le parent (ex. valeur du serveur `150000000`) : le champ affiche `150000000`, l'indice `= 150,000,000 ISK`.
- Remise à zéro du parent (`null`) après une saisie valide : le champ se vide ; après une saisie invalide, il garde le texte invalide.
- `disabled` : le champ et son indice restent affichés, aucune émission.
- Nom très long ou valeur à 12 chiffres : l'indice est tronqué (`truncate`), jamais de défilement horizontal de la page.

## Tests (au plus 15 front)

- `parseIskValue` : le tableau ci-dessus, en un test paramétré.
- `IskInput` : émission de `2b`, `null` sur vide, `null` plus marque invalide sur `1bb`, refus du négatif, indice sur `2b` et sur décimale, préremplissage, remise à zéro par le parent, texte conservé au blur.
- Un formulaire migré de bout en bout : `AddExpenseDialog` (saisie `1.5b`, envoi de `1500000000` en nombre ; `abc` : envoi refusé).

## Hors périmètre

Reformatage au blur, locale décimale française (`1,5` lu comme `15`), séparateur de milliers affiché dans le champ, quantités, runs, ME/TE, pourcentages, tout code backend, `GroupIndustryDetail.vue` et l'onglet Invention (#1556).

## Décisions ouvertes

Aucune. Pris pour la nuit : composant partagé unique, texte invalide = `null` et champ marqué, validation de chaque formulaire conservée.
