# #1603 — Chaînes en dur des modules et avertissement `no-raw-text`

Mode nuit : spec validée en autonomie. Circuit `circuit:l` ramené à une voie courte (i18n sans logique métier, aucune nouvelle classe ni dépendance de câblage : pas de note `architect`).

## Contexte

Onze composants de module affichent du texte qui ne passe pas par `t()` : un joueur français lit de l'anglais (« Sell », « Buy », « Price », « Volume », « Price Alerts », « Item », « Status », « Loot », « Adv. Industry »), un joueur anglais lit du français approximatif (« Prix equivalent compresse Jita », « MAJ », « ~/jour », « inst. »). « Active Price Alerts » est assemblé à partir d'une variable et « alerts » n'est jamais mis au pluriel.

## Règles

1. Tout texte visible des onze composants ci-dessous (nœuds texte, attributs `title`, `aria-label`, `placeholder`, `alt`, `label`) passe par une clé i18n présente dans `en.json` et `fr.json`, avec les mêmes clés des deux côtés.
2. Le français prend les accents (« Comprimé », « Retraité », « installations », « mis à jour il y a … », « Préférences »). L'anglais est de l'anglais naturel (pas de « MAJ », « ~/jour », « ISK/j »).
3. Le pluriel passe par `t(clé, nombre)` avec la forme `une | plusieurs` déjà utilisée par le projet (`"{count} result | {count} results"`). Fin de « {{ Active }} Price Alerts » : un titre complet (« Alertes de prix actives » / « Active price alerts ») et un compteur « 1 alerte » / « 3 alertes », « 1 alert » / « 3 alerts ».
4. Noms issus du jeu (compétences, structures) : le nom anglais reste, le libellé traduit est à côté. Français : « Industry (Fabrication) », « Advanced Industry (Fabrication avancée) », « Reactions (Réactions) », « Raitaru (moyenne) - 1 % ME, 15 % TE ». Anglais : le nom seul. Les noms propres du jeu (ISK, ESI, Jita, Discord) restent tels quels.
5. Aucun changement visuel, aucun retrait de champ, de colonne ou de réglage. Les classes, la structure et les `data-testid` existants ne bougent pas. Les unités du jeu abrégées (`ME`, `TE`) restent, leur libellé long vient de la clé.
6. `eslint.config.js` : la règle `@intlify/vue-i18n/no-raw-text` est active en avertissement (`warn`), jamais en erreur, avec les symboles seuls et les termes du jeu ignorés, et la vérification des attributs `title`, `aria-label`, `placeholder`, `alt`, `label`. Le plugin `@intlify/eslint-plugin-vue-i18n` est une dépendance de développement (accord de Sylvain, 2026-12-23).
7. Après le lot, les onze fichiers ne produisent plus aucun avertissement `no-raw-text`. Les avertissements des autres fichiers restent (444 mesurés avant le lot dans 142 fichiers, dont 75 dans ces onze) : ils sont l'inventaire de la suite.

## Fichiers (chemins sous `frontend/src/components/`)

`appraisal/AppraisalResultsTable.vue`, `market/OrderBookPanel.vue`, `market/AlertsPanel.vue`, `market/AlertFormModal.vue`, `escalation/EscalationFilters.vue`, `ledger/PveTab.vue`, `ledger/MiningEntriesTable.vue`, `planetary/PiColonyCard.vue`, `planetary/PiProductionTable.vue`, `industry/StructureConfig.vue`, `industry/SkillsConfig.vue`.

## Exemples (ce seront les tests rouges)

| Composant | Locale | Entrée | Sortie attendue |
|---|---|---|---|
| `AlertsPanel` | fr | 1 alerte | titre « Alertes de prix actives », compteur « 1 alerte » |
| `AlertsPanel` | fr | 3 alertes | compteur « 3 alertes » |
| `AlertsPanel` | en | 1 alert puis 3 | « 1 alert » puis « 3 alerts » |
| `AlertsPanel` | fr | tableau | en-têtes « Objet », « Statut », « Créée » (valeurs des clés), pas « Item », « Status », « Created » |
| `OrderBookPanel` | fr / en | carnet chargé | en-têtes Prix et Volume (valeurs des clés), absents en anglais dans le français |
| `AppraisalResultsTable` | fr / en | résultat chargé | en-têtes Vente et Achat, libellé « Total », bouton d'import traduits |
| `MiningEntriesTable` | fr / en | ledger chargé | en-têtes et infobulles « Comprimé », « Retraité » (accents), pas « Compress », « Reproc. », pas « equivalent compresse » |
| `PiColonyCard` | fr / en | colonie avec flux de production | « installations » (pas « inst. »), « mis à jour » avec la durée, flux « /cycle » et « /jour » traduits |
| `EscalationFilters` | fr / en | filtres affichés | libellé « WTS (in-game) » traduit |
| `SkillsConfig` | fr | tableau | « Industry (Fabrication) », « Advanced Industry (Fabrication avancée) », « Reactions (Réactions) » ; en : noms seuls |
| `StructureConfig` | fr / en | formulaire ouvert | options de structure : nom du jeu gardé, taille et bonus traduits |
| tous | — | lint des onze fichiers | zéro avertissement `no-raw-text` |
| `eslint.config.js` | — | fichier `.vue` quelconque | sévérité de la règle = avertissement |

Les assertions comparent aux valeurs de `en.json` et `fr.json` par `messageOf` / `expectOnlyLocaleTexts` (`tests/localeTexts.ts`), jamais à une copie en dur du texte.

## Cas limites

- Pluriel zéro : « 0 alerte » en français, « 0 alerts » en anglais ; la clé porte `{count}`.
- Une valeur absente ou inconnue garde son rendu actuel (`UnknownValue`, tiret) : ce lot ne change pas la sémantique des cellules vides (voir #1604 et les issues du groupe).
- Les chaînes construites en JS dans ces fichiers (ex. `'Structure'` de repli, `'★ '`) passent aussi par `t()` quand elles sont du texte lisible.

## Accès et fraîcheur

Aucun : pas d'endpoint, pas de donnée d'utilisateur ou de corporation touchée.

## Tests existants contredits ou modifiés

Ceux qui cherchent un texte anglais ou français dur de ces composants doivent être mis à jour avec la valeur de la clé (à chercher par `grep` sur « Price Alerts », « Item », « Compress », « MAJ », « inst. », « Loot » dans `frontend/tests/`).

## Hors périmètre

- Les 369 autres avertissements (131 fichiers), dont `views/Legal.vue` (texte juridique) : inventaire pour une suite.
- Format des nombres (`toLocaleString()` sans argument, audit §6.6), confirmation de suppression d'une alerte, `UnknownValue` à la place des tirets, boutons clavier sur les lignes (autres entrées de l'audit).
- Aucune clé n'est supprimée.

## Glossaire

Aucun terme nouveau.

## Décisions (mode nuit)

- Règle `no-raw-text` en avertissement avec `ignorePattern` des symboles seuls et `ignoreText` des termes du jeu (ISK, ESI, Jita, Discord, EVE, SDE), plus les attributs : sinon 917 avertissements de bruit.
- Circuit ramené de `circuit:l` à une voie courte, sans note `architect` : aucune dépendance de câblage.
