# #1588 Header : menus notifications et compte au clavier et sur mobile

Circuit m, front seul, niveau 1 (aucun montant, aucune route, aucune donnée). Source : audit UX 2026-12-23, shell-transverse §5.1, §4.1, §1.5.

## Règles

1. Largeur du menu des notifications : `w-[min(24rem,calc(100vw-1.5rem))]`. Sous `sm` il est `fixed inset-x-3 top-14` (sans largeur fixe) ; dès `sm` il reste `absolute right-0 top-full mt-2`. Le `header` porte `backdrop-blur`, donc le bloc contenant du `fixed` est le header (h-14) : `top-14` le place juste sous lui.
2. Bouton de la cloche : `aria-haspopup="dialog"`, `aria-expanded`, `aria-controls` = id du menu quand il est ouvert (absent sinon). Le nom accessible est `notificationHub.titleWithCount` quand il y a des non-lus (nombre exact, `99+` non utilisé), `notificationHub.title` sinon. Le badge visuel est `aria-hidden`.
3. Le menu est `role="dialog"` avec `aria-label` = titre, `id` stable, `tabindex="-1"`.
4. À l'ouverture, le focus passe au premier bouton du menu. Échap (où que soit le focus) ferme le menu et rend le focus au bouton de la cloche. Une fermeture par navigation vers la route d'une notification ou par clic extérieur ne rend pas le focus.
5. Chaque filtre de catégorie porte `aria-pressed` (`true` pour le filtre actif).
6. Chaque notification non lue contient un texte `sr-only` « Non lue » / « Unread » (`notificationHub.unread`) dans le bouton du titre, avant le titre ; une notification lue n'en a pas.
7. Le bouton du menu du compte porte `:aria-label="t('header.accountMenu')"` (clé existante).
8. Clés i18n ajoutées en en + fr : `notificationHub.titleWithCount` (pluriel fr), `notificationHub.unread`. Aucune clé retirée.

## Exemples

| État | Nom de la cloche (en) |
|---|---|
| 0 non lu | Notifications |
| 1 non lu | Notifications, 1 unread |
| 3 non lus | Notifications, 3 unread |

## Cas limites

- Menu ouvert puis fermé par la cloche : focus inchangé (la cloche l'a déjà).
- `notificationHub.title` sans non-lu reste le nom actuel : le test existant de la cloche ne change pas.
- Le modal de préférences (ouvert depuis le menu) n'est pas concerné.

## Hors périmètre

Navigation aux flèches dans le menu des notifications (c'est un dialog, pas un `menu`), piège de focus, refonte visuelle, autres éléments du header.

## Décisions ouvertes

Aucune.
