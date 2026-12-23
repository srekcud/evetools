# #1611 — Modale « nouveau projet » réduite, Créer désactivé expliqué

Circuit M, front seul (`NewProjectModal.vue`, i18n FR/EN). Source : `.claude/tasks/ux-audit-2026-12-23/industry.md` §5.1, §5.3, §5.4, §5.5. Aucune route, aucun champ du payload, aucune donnée touchés.

## Règles

1. **Réglages avancés sortis de la modale.** La case « hors système favori », le champ « économie minimale », la case « exclure l'invention » et le bloc « blacklist de production » ne sont plus rendus dans la modale. La modale garde : produits (ajout, collage, modèle), tableau des lignes, nom, privé, usage personnel, structure de vente, personnages producteurs, conteneurs, surcharge des tarifs de location.
2. **Le payload ne change pas.** `POST /industry/projects` envoie toujours `acceptsOutsideFavoriteSystem`, `minimumOutsideSaving`, `excludesInvention`, `blacklistCategoryKeys`, `blacklistGroupIds`, `blacklistTypeIds`. Leurs valeurs viennent de ce qui existait déjà : défauts de l'utilisateur (`applyBlacklistDefaults` : blacklist et exclusion d'invention des réglages Industrie), valeurs d'un modèle appliqué (`applyTemplate`), sinon `false` / `500 000` (`DEFAULT_MINIMUM_OUTSIDE_SAVING`). Un projet créé sans toucher aux réglages est donc identique à avant.
3. **Où les modifier ensuite** (rien n'est retiré du produit) : la politique hors système favori et le seuil restent à l'étape 2 du setup (`ProjectSetupStations`, `IskInput` avec message inline) ; la blacklist et l'exclusion d'invention restent dans `ProjectPrepareBlock` de la page projet. La modale affiche une ligne d'aide (`data-testid="new-project-advanced-hint"`) qui le dit.
4. **Défauts indisponibles.** L'alerte `blacklistDefaultsUnavailable` (`role="alert"`) reste affichée : une lecture ratée des réglages ne doit pas être silencieuse.
5. **Raison de blocage sous Créer.** Un paragraphe `data-testid="create-blocked-reason"` (`role="status"`) apparaît sous le bouton, entre la note BOM et les boutons, quand Créer est désactivé hors envoi en cours. Première raison dans cet ordre : (a) aucun produit (liste vide et aucun produit sélectionné) → « Add at least one product to create the project. » ; (b) un tarif de location invalide → « Fix the invalid rental rate before creating the project. ». Aucune raison quand Créer est actif ; pendant l'envoi (`isCreating`) le bouton reste désactivé sans raison.
6. **Libellés visibles ME / TE / Runs.** Les trois champs de la ligne d'ajout passent par `FormField` : libellés visibles au-dessus, « ME 0-10 », « TE 0-20 », « Runs » (clé existante `columnRuns`). La ligne de légende séparée (`columnItem`, ME, TE, Runs, `uppercase`) disparaît. Les inputs gardent leurs `min`/`max` ; le `title` et le `placeholder` sont retirés (le libellé les remplace).
7. **Tarifs de location.** Chaque tarif est un `<input type="number" min="0" step="…">` (`step` = 1 pour un tarif par run ou par jour, ISK entiers). Un tarif vide, non fini ou négatif est invalide : message inline `role="alert"` sous le champ (`data-testid="line-rental-rate-error-<key>"`, « Enter a rate of 0 or more. »), champ `aria-invalid="true"` et `aria-describedby` vers le message ; Créer est désactivé (règle 5b). Le payload `lineRentalRatesOverride` n'est envoyé que si l'utilisateur a modifié un tarif, comme avant.

## Cas limites

- Liste vide mais un produit sélectionné dans la recherche : Créer actif (comme aujourd'hui, `canCreate`), pas de raison.
- Surcharge des tarifs repliée ou jamais ouverte : aucun tarif invalide.
- Un modèle applique ses réglages (hors système favori, seuil, invention, blacklist) : ils partent dans le payload alors que la modale ne les montre plus (règle 2).
- Les clés i18n devenues inutilisées (`outsideFavoriteLabel`, `minimumSavingLabel`, `excludeInvention*`, `blacklistLabel`, `blacklistDesc`, `blacklistHint`, `blacklistFromSettings`, `blacklistSettingsItems`, `columnItem`) sont conservées : d'autres écrans et tests de libellés les lisent, et la décision du 2026-11-06 interdit de retirer sans accord.

## Hors périmètre

Étape 3 du setup (clavier, #5.2), format de collage (#5.6), barre d'étapes (#5.7), `ProjectPrepareBlock` (déjà le lieu d'édition), migration d'autres champs vers `FormField`.

## Décisions prises en autonomie

- Les réglages sortent de l'interface de la modale mais restent dans le payload (défauts + modèle) : retirer aussi le payload aurait changé les projets créés (blacklist des réglages utilisateur non appliquée).
- Le message inline du seuil d'économie n'est plus à écrire dans la modale (champ déplacé) ; l'étape 2 du setup le porte déjà via `IskInput`.
- Question pour Sylvain (non bloquante) : supprimer les clés i18n devenues mortes ?
