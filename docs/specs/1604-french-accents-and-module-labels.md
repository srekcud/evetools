# Spec #1604 — Accents français et libellés de module dans `fr.json`

Statut : validée en autonomie (mode nuit). Circuit `circuit:m`. Front seul, aucun changement de style ni de mise en page (règle « maquette d'abord » du 2026-12-23 : texte seulement).

## Problème

`frontend/src/i18n/locales/fr.json` contient des valeurs sans accent (« Cout », « Materiaux », « Francais », « Marche ») et des libellés anglais ou ambigus (« Revenus » pour le minage, « Ledger », « Chunks », « Layouts », « YTD », actions admin en anglais).

## Termes

- **Mot interdit** : mot français sans accent qui n'a aucun sens valide sans accent (`cout`, `materiaux`, `etre`, `marche` au sens du marché…).
- **Valeur** : chaîne d'une feuille de `fr.json` ; les jetons d'interpolation `{…}` sont ignorés.

## Règles

1. **Correction** : toutes les valeurs de `fr.json` sont relues et corrigées (mots interdits accentués, participes et noms accentués selon le contexte, « a » préposition devenu « à », « Re-autoriser » devenu « Réautoriser »). Les clés, `en.json` et les textes déjà corrects ne bougent pas. Mise en forme du fichier inchangée (pas de reformatage).
2. **Garde** : un test vitest échoue si une valeur de `fr.json` contient un mot interdit. La liste noire est dans le test ; un mot ambigu (`copie`, `liste`, `compte`, `cache`, `expire`, `termine`…) n'y est pas.
3. **Libellés de module**, valeurs exactes :

| Clé | Avant | Après |
|---|---|---|
| `miningModule.tabs.myMining` et `miningModule.pages.myMining` | Revenus | Mon minage |
| `miningModule.myMining.tabs.ledger` | Ledger | Journal |
| `miningModule.moons.tabs.calendar` | Chunks | Extractions |
| `pi.tabs.layouts` | Layouts | Agencements |
| `pi.title` | Interaction Planetaire | Interaction planétaire |
| `settings.french` | Francais | Français |
| `notificationHub.settings` | Preferences | Préférences |
| `market.title` | Navigateur Marche | Navigateur Marché |
| `admin.clearCache` | Clear Cache | Vider le cache |
| `assets.subtitle` | …vos assets EVE Online | Consultez et recherchez votre inventaire EVE Online |
| `assets.characterAssets` / `assets.corporationAssets` | Assets personnage / corporation | Inventaire du personnage / de la corporation |

   `miningModule.myMining.tabs.season` reste « Saison ».
4. **Actions admin** : `admin.actions.retryFailed` et `admin.actions.purgeFailed` sont traduites en français (verbe à l'infinitif, sans anglais).
5. **YTD** : nouvelle clé `ledger.period.ytd` (en « YTD », fr « Depuis janvier »), utilisée par `LedgerPeriodSelector.vue` à la place du texte en dur. Rien d'autre ne change dans le composant (classes, ordre, `aria-pressed`).
6. **Navigation** : `sidebarNavigation.ts` garde ses `labelKey` ; le libellé visible de « Mon minage » vient de la clé i18n (le menu change de texte, pas de structure). Les tests existants qui figeaient « Revenus » pour le minage (`revenueGridLabels.spec.ts`) sont adaptés à « Mon minage », l'assertion anglaise est inchangée.
7. **Pages d'aide** (`frontend/src/help/fr/`) : seuls les libellés d'interface cités (« Mon minage », « Journal », « Extractions », « Interaction planétaire », « Navigateur Marché », « Dernière sync », « Paramètres ») sont mis à jour ; le reste du texte ne bouge pas.

## Cas limites

- `Retro-ing.` devient `Rétro-ing.` ; `The Forge` (nom EVE) et `jusqu'` ne sont pas touchés.
- Un mot qui a deux formes accentuées (`demarre`, `detecte`, `possede`, `cree`) suit le contexte : participe passé dans « projet démarré », « blueprint possédé », « Créé le ».
- `Expire` reste présent de l'indicatif (« Expire le … ») ; « Token expire » devient « Token expiré ».
- Les mots du jargon EVE en anglais (`Launchpad`, `Spread`, `Sell`) ne sont pas traduits ici.

## Tests (≤ 15)

1. Garde : aucune valeur de `fr.json` ne contient un mot interdit (message listant clé et mot).
2. La garde détecte bien un mot interdit sur un jeu d'exemples (« Cout est. », « Materiaux », « Navigateur Marche ») et laisse passer les textes corrects et les jetons `{…}`.
3. Libellés du tableau de la règle 3 (un test par groupe : minage, PI, réglages, inventaire).
4. Actions admin traduites (aucune des deux valeurs ne vaut l'anglais d'`en.json`).
5. `ledger.period.ytd` existe dans les deux langues ; le sélecteur de période affiche « Depuis janvier » en français et « YTD » en anglais.
6. `revenueGridLabels.spec.ts` : libellé minage français adapté.

## Hors périmètre

- Textes en dur des composants (`MiningEntriesTable.vue` « Compress », « Reproc. »…) : #1594 et issues voisines.
- Réécriture des pages d'aide, `en.json`, remplacement général de « assets » dans les messages (jargon conservé).

## Décisions ouvertes

- « assets » reste dans les messages d'aide, d'erreur et d'admin ; seuls le sous-titre et les bascules de la page Inventaire changent. À étendre si Sylvain le veut.
- Le libellé du menu minage passe de « Revenus » à « Mon minage » : la navigation visible change de texte.
