# #1605 — Aide et mentions légales dans le shell de l'application

Décision de Sylvain (2026-12-26), option B : la version française des mentions légales fait foi, l'anglais en est la traduction, une ligne le dit dans chaque langue. Le texte français demande une relecture juridique par Sylvain avant la mise en production.

## Règles

- `InfoPageShell` (`frontend/src/components/layout/InfoPageShell.vue`) porte l'Aide et les mentions légales : connecté, le contenu est dans `MainLayout` (menu, palette, cloche, pas d'en-tête public) ; visiteur, mise en page publique avec en-tête collant, libellé et lien de retour.
- Lien de retour du visiteur : `router.back()` quand la page précédente est dans l'application (`history.state.back`), sinon lien vers `/` (Aide) ou `/login` (mentions légales).
- Connecté, le titre de niveau un appartient à l'en-tête du layout : l'Aide abaisse ses titres d'un niveau (`renderHelpMarkdown(source, 1)`, index en `h2`) et les mentions légales n'ont pas de `h1` ; visiteur, un seul `h1` (l'index de l'Aide, le titre masqué des mentions légales).
- Mentions légales : trois sources markdown par langue (`frontend/src/legal/{fr,en}/{legal-notice,privacy-policy,ccp-disclaimer}.md`), rendues par le moteur de l'Aide dans des `section` aux ancres stables `#legal-notice`, `#privacy-policy`, `#ccp-disclaimer` (indépendantes de la langue, donc des liens du pied de page). `buildLegalCatalog` refuse un fichier mal nommé, une section inconnue ou une version manquante.
- Le texte anglais publié ne change pas ; le français le traduit fidèlement, sans modifier le fond juridique. Une ligne en tête de page dit que la version française fait foi (`legal.prevailingVersion`, dans chaque langue).
- `LegalFooter` passe par i18n (`legal.footerNotice`, `legal.sections.*`) ; l'étiquette de la navigation des sections aussi (`legal.sectionsLabel`).

## Actions Sylvain

Relecture juridique du texte français (`frontend/src/legal/fr/`) avant la mise en production.

## Hors périmètre

Aucun changement du texte juridique anglais, aucun nouveau réglage, aucune route déplacée.
