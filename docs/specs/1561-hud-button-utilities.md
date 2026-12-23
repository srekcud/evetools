# #1561 — Utilitaires `btn-*` HUD en contraste AA

Circuit M, front seul, aucune donnée ni route touchée. Source : `.claude/tasks/ux-audit-2026-12-23/shell-transverse.md` §2.1 et `accessibility.md` A1, A2.

## Règles

1. `frontend/src/style.css` définit six `@utility` : `btn-primary`, `btn-secondary`, `btn-danger`, `btn-ghost`, `btn-success`, `btn-warning`. L'utilitaire `eve-button` (jamais utilisé) est supprimé.
2. Chaque utilitaire porte : `rounded-sm`, une bordure fine, `font-display` (Rajdhani), `uppercase`, `tracking-wider`, `font-semibold`, un focus visible (`focus-visible:outline-*`), et un seul style désactivé (`disabled:opacity-50 disabled:cursor-not-allowed disabled:shadow-none`). Le survol ne s'applique pas à un contrôle désactivé (`not-disabled:hover:`).
3. Les utilitaires ne fixent ni padding, ni taille de texte, ni `display` : ces classes restent sur chaque site d'appel.
4. Couleurs (contraste WCAG AA, 4,5:1 au repos et au survol) :

| Utilitaire | Repos | Survol |
|---|---|---|
| `btn-primary` | `bg-cyan-600` + `text-white` (5,28:1) | `bg-cyan-800` (7,22:1) + lueur `shadow-[0_0_12px_rgb(6_182_212/0.5)]` |
| `btn-success` | `bg-emerald-500` + `text-slate-950` (8,15:1) | `bg-emerald-400` |
| `btn-warning` | `bg-amber-500` + `text-slate-950` (9,44:1) | `bg-amber-400` |
| `btn-danger` | `bg-red-600` + `text-white` | `bg-red-700` (6,42:1) |
| `btn-secondary` | transparent, bordure `slate-600`, `text-slate-200` | `bg-slate-800` |
| `btn-ghost` | transparent, bordure transparente, `text-slate-300` | `bg-slate-800`, `text-slate-100` |

5. `ConfirmModal` : `colorMap.btn` vaut `btn-danger` (red), `btn-success` (emerald), `btn-primary` (cyan) ; le bouton Annuler utilise `btn-secondary`. Le contrat (props, événements, `disabled` pendant `isLoading`) ne change pas.
6. Remplacement mécanique : toute chaîne de classes qui porte `bg-cyan-600` et `hover:bg-cyan-500` reçoit `btn-primary` ; `bg-amber-600` devient `btn-warning`, `bg-emerald-600` devient `btn-success`. On retire du même coup les classes que l'utilitaire porte déjà (`bg-*`, `hover:bg-*`, `text-white`, `rounded-*`, `font-medium`, `font-semibold`, `transition-*`, `hover:-translate-y-px`, `disabled:opacity-*`, `disabled:cursor-not-allowed`, `disabled:bg-slate-*`, `disabled:text-slate-500`). Padding, taille, flex, gap, largeur restent.
7. Cas manuels : `ShareLinkCard` et `MiningInvitationLink` (état copié → `btn-success`, état normal → `btn-secondary`), `PiPlannerTree.choiceButtonClass` (`bg-amber-600 text-white` → `bg-amber-500 text-slate-950`), `Characters.vue` (bouton ambre sans couleur de texte).
8. Un test statique vitest refuse dans `frontend/src` : `hover:bg-cyan-500` avec `text-white`, et les jetons `bg-amber-600` / `bg-emerald-600`.

## Hors périmètre

Les boutons rouges pleins hors `ConfirmModal`, les boutons translucides (`bg-cyan-500/20`, bordure cyan), la taille uniforme des boutons, la migration des 686 boutons : suites de l'audit.

## Décision prise en autonomie

Hauteur et padding restent par site : les écrans mêlent des boutons de tailles différentes, une taille fixe changerait des mises en page hors de l'issue.
