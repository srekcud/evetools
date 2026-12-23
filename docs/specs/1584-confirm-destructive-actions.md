# #1584 — Confirmer les actions destructrices des projets de groupe

Front seul, aucune migration, aucun endpoint. Circuit `circuit:m`. Source : audit UX 2026-12-23, Industrie §7.2.

## Problème

Un clic suffit, sans confirmation ni annulation, pour refuser une demande d'adhésion, refuser un apport, supprimer un achat, délier un job, délier le contrat de transport ou retirer un container. Le renvoi d'un membre passe déjà par `ConfirmModal` (`MemberTable.vue`).

## Règles

1. **Refuser une demande d'adhésion** (`PendingRequestsTable`) : le bouton « Reject » ouvre un `ConfirmModal` qui nomme le pilote (`pilotName(member.characterName)`). Rien n'est envoyé avant la confirmation ; « Annuler » ou la fermeture ne change rien. Le toast `requestRejected` suit la confirmation.
2. **Refuser un apport** (`ContributionTable`) : les deux boutons « Reject » (apport en attente, apport approuvé doublonnant un dérivé) ouvrent un `ConfirmModal` qui nomme le pilote et l'objet (`memberCharacterName`, `bomItemTypeName`). Aucune requête avant la confirmation. Toast `contributionRejected` après.
3. **Supprimer un achat** (`LinePurchases`) : le bouton `purchase-delete` affiche une icône corbeille (plus de « × ») et ouvre un `ConfirmModal` qui nomme la quantité, le type (`item.typeName`) et le prix unitaire. La suppression n'est envoyée qu'à la confirmation. Les attributs `aria-label` et `title` restent « Delete ».
4. **Retirer un container** (`FactoryPersonalStock`) : `factory-container-remove` ouvre un `ConfirmModal` qui nomme le container (`container.name`). `store.removeContainer` n'est appelé qu'à la confirmation.
5. **Délier un job** (`useProjectJobActions.unlinkJob`) : pas de modale. La déliaison part tout de suite ; le toast de succès `jobUnlinked` porte un bouton « Annuler » (`toast-action`). L'annulation rappelle `projectStore.linkJob(projectId, match.bomLineId, match.esiJobId, match.runs)` avec le match lu dans `projectStore.bomItems` avant la déliaison, puis toast `jobLinked` (succès) ou toast d'erreur. Match introuvable dans `bomItems` : toast sans bouton Annuler (jamais de valeur par défaut).
6. **Délier le contrat de transport** (`ProjectCourier`) : pas de modale. Après `courierStore.unlinkContract`, si `courierStore.error` est nul, toast `courierUnlinked` avec « Annuler » ; l'annulation rappelle `courierStore.linkContract(projectId, contractId)` (id lu avant la déliaison), puis toast `courierLinked` ou toast d'erreur. Si l'erreur du store est posée, toast d'erreur et pas d'annulation.
7. **Retirer un apport** (`ContributionTable` apport propre, `LineReservation` correction solo) : une confirmation en deux temps existe déjà sur origin/main (`askWithdrawal` puis `confirmWithdrawal` ; `isConfirmingRemoval`). Elle est conservée telle quelle, aucune modale ajoutée (décision : ne rien retirer ni remplacer sans accord).
8. **`useToast`** : `showToast(message, type, options?)` accepte `options.action = { label, run }`. Un toast avec action reste affiché 8 000 ms (au lieu de 3 500). `ToastContainer` rend un bouton `data-testid="toast-action"` portant `action.label` ; son clic exécute `run` puis ferme le toast. Sans `options`, comportement inchangé.
9. i18n en+fr : titres et sous-titres des confirmations, `common.actions.undo`, `groupIndustry.toasts.courierUnlinked`, `courierLinked`. Aucune clé retirée.

## Exemples

| Action | Avant | Après |
|---|---|---|
| Clic « Reject » sur la demande d'Aria | requête immédiate | modale « Reject Aria Solberg's request? », requête à « Reject » |
| Clic « Reject » sur l'apport 100 Tritanium d'Aria | requête immédiate | modale nommant Aria et Tritanium, requête à la confirmation |
| Clic corbeille sur l'achat 5 × 1.2 M | requête immédiate | modale « Delete the purchase of 5 × Tritanium? » |
| Clic « Unlink » sur un job | toast « Job unlinked » | même toast + bouton « Undo » qui relie le job |
| Clic « Unlink » sur le contrat 777 | aucun retour | toast « Courier contract unlinked » + « Undo » qui relie le contrat 777 |

## Cas limites

- Annuler la modale puis la rouvrir sur une autre ligne nomme la bonne cible.
- Échec de l'action confirmée : le comportement actuel (toast d'erreur ou message de store) est conservé.
- `isSubmitting` désactive déjà la corbeille de `LinePurchases` pendant une requête.
- Annuler une déliaison dont le relien échoue : toast d'erreur, aucune boucle.

## Hors périmètre

- Retrait d'un apport (déjà confirmé en deux temps, règle 7), renvoi de membre (déjà modale).
- Toasts de succès des autres actions (issue #7.3 de l'audit).
- Backend : aucune modification.

## Décisions ouvertes (à trancher par Sylvain)

- Remplacer la confirmation en deux temps du retrait d'apport par un `ConfirmModal` nommant l'objet ? Non fait : l'issue la listait mais elle est déjà protégée.
