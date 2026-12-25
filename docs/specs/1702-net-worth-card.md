# #1702 — Carte « Valeur nette » sur l'Accueil

Statut : validée en mode nuit (2026-12-24). Maquette de référence : `.claude/tasks/networth-mockup-2026-12-24.html` (avant / après / partiel).

## But

Remplacer la carte KPI Portefeuille de `Dashboard.vue`, à la même place, par une carte **Valeur nette** : somme des portefeuilles, de l'inventaire, des ordres de vente et des ordres d'achat des personnages de l'utilisateur (aucun actif de corporation). La carte Personnages reste.

## Règles

1. **Quatre lignes**, dans cet ordre : Portefeuilles, Inventaire (Jita vente, lien vers `/assets`), Ordres de vente, Ordres d'achat. Le total est la somme des lignes connues ; une ligne inconnue n'ajoute rien et rend le total **partiel**.
2. **Portefeuilles** : inchangé, `/api/me/wallets` (`totalBalance`, `incomplete`, solde `null` = inconnu). Un échec de la requête rend la ligne inconnue (`—`), jamais 0.
3. **Inventaire** : actifs personnels (`CachedAsset`, `isCorporationAsset = false`) de tous les personnages de l'utilisateur, quantités agrégées par type, valorisées au meilleur prix de vente Jita **du cache** (`JitaMarketService::getPrices`, aucun repli ESI à la volée : une page d'accueil ne déclenche pas des milliers d'appels).
4. Un personnage dont l'inventaire n'a **jamais été synchronisé** (`CachedAssetRepository::hasCharacterAssets` faux) est compté dans `inventoryCharactersNeverSynced` ; l'inventaire est alors partiel, la ligne affiche `n/N` (n personnages synchronisés sur N) avec un lien « Synchroniser » vers `/assets`, et le total dit « Partial total: inventory never synced for N characters ».
5. Un type d'actif sans prix de vente Jita dans le cache n'est **pas valorisé à 0** : il est compté dans `inventoryUnpricedTypeCount`, exclu du montant, et la ligne dit « {count} types without a Jita sell price » (montant = borne basse), le total est partiel.
6. **Ordres de vente** : `CachedCharacterOrder`, somme de `price × volumeRemain` sur les personnages de l'utilisateur.
7. **Ordres d'achat** : `CachedCharacterBuyOrder`, somme de `price × volumeRemain` (décision de nuit : l'`escrow` ESI n'est pas stocké, aucune migration ; pour un ordre en cours l'escrow vaut ce produit).
8. Aucun autre utilisateur n'est lu : tout est filtré sur les personnages de l'utilisateur connecté.
9. **Barre empilée** : un segment par ligne connue, largeur proportionnelle au montant, mêmes couleurs que la maquette (ambre, émeraude, bleu, violet). Sans ligne connue, pas de barre.
10. Chargement : spinner. Échec de `/api/me/net-worth` : lignes Inventaire, Ordres de vente et Ordres d'achat à `—`, bandeau `ErrorBanner` (`data-testid="dashboard-wallet-error"` conservé pour l'échec des portefeuilles, `dashboard-net-worth-error` pour la nouvelle ressource) avec bouton Réessayer qui relance la requête en échec.
11. Pas de nouveau topic Mercure ni de sync planifiée : lecture seule de données locales.
12. i18n FR + EN sous `dashboard.kpi.*` ; la clé `dashboard.kpi.wallet` n'est plus utilisée par la carte (ne la supprime pas si une autre vue la lit).

## Ressource API

`GET /api/me/net-worth` (`NetWorthResource`, API Platform, `ROLE_USER`, provider `NetWorthProvider`, `skip_null_values: false`), id `current`, champs :

| Champ | Type | Sens |
|---|---|---|
| `characterCount` | int | personnages de l'utilisateur |
| `inventoryCharactersSynced` | int | personnages avec inventaire synchronisé |
| `inventoryCharactersNeverSynced` | int | `characterCount − inventoryCharactersSynced` |
| `inventoryValue` | float | valeur Jita vente des types valorisés |
| `inventoryUnpricedTypeCount` | int | types d'actifs sans prix |
| `sellOrdersValue` | float | règle 6 |
| `buyOrdersValue` | float | règle 7 |

Les montants sont toujours des nombres (0.0 si aucune ligne, ce qui est exact : somme vide) ; l'inconnu passe par les deux compteurs, jamais par un montant. Le calcul vit dans un service `NetWorthCalculator` (couche Service) qui retourne un objet valeur ; le provider ne fait que l'appel et le mapping.

## Exemples chiffrés

| Cas | Entrée | Sortie |
|---|---|---|
| Ordres de vente | 2 ordres : 100,0 × 10 et 50,5 × 4 | `sellOrdersValue` = 1202.0 |
| Ordres d'achat | 1 ordre : 20,0 × 5 (volumeTotal 8) | `buyOrdersValue` = 100.0 |
| Inventaire valorisé | type A ×3 à 10,0 + type A ×2 chez un 2e personnage, type B ×1 à 4,0 | `inventoryValue` = 54.0, unpriced 0 |
| Type sans prix | type A ×3 à 10,0, type C ×7 sans prix | `inventoryValue` = 30.0, `inventoryUnpricedTypeCount` = 1 |
| Jamais synchronisé | 2 personnages dont un sans aucun actif | synced 1, neverSynced 1 |
| Isolement | assets et ordres d'un autre utilisateur | ignorés |
| Total front | portefeuilles 1000, inventaire 3000, vente 500, achat 250 | total 4750, non partiel |
| Partiel front | inventaire jamais synchronisé pour 2 personnages | message « inventory never synced for 2 characters », total = somme des 3 autres lignes |

## Cas limites

- Utilisateur sans personnage : tout à 0, `characterCount` 0, aucun message partiel.
- Personnage dont l'inventaire est synchronisé mais vide (aucun actif) : indiscernable d'un jamais synchronisé via `hasCharacterAssets` ; reste compté « jamais synchronisé » (limite connue, journalisée en Décisions).
- Ordre d'achat ou de vente avec `volumeRemain` 0 : contribue 0.
- Actifs de corporation (`isCorporationAsset = true`) : jamais comptés.

## Hors périmètre

Contrats de courrier ou d'échange en cours, vaisseaux assemblés (leurs contenus sont déjà des actifs comptés individuellement), valeur des BPO/BPC (aucun prix), actifs de corporation, structures de marché hors Jita, sync à la demande des actifs depuis la carte.

## Tests attendus (proportionnés)

- Unit `NetWorthCalculator` : une méthode par ligne du tableau d'exemples (isolation comprise), avec doubles aux frontières.
- Functional `GET /api/me/net-worth` : 401 sans jeton, forme de la réponse pour un utilisateur seed, isolement entre deux utilisateurs.
- Vitest : composant carte (total, partiel inventaire, type sans prix, échec de requête) et `Dashboard` (carte Valeur nette présente, plus de carte Portefeuille) ; adapter `DashboardUnknownBalance.spec.ts` et `DashboardLoadFailures.spec.ts` au nouvel emplacement du message de solde inconnu sans affaiblir leurs assertions.

## Contrat front (repères de test)

Carte dans `Dashboard.vue` : `data-testid` `net-worth-card`, `net-worth-total`, `net-worth-line-wallets`, `net-worth-line-inventory`, `net-worth-line-sell-orders`, `net-worth-line-buy-orders` (chaque ligne contient son montant `formatIsk` ou `—`), `net-worth-partial` (messages de total partiel), `net-worth-inventory-sync-link`, `net-worth-bar`. Pas de `data-testid="dashboard-wallet-card"` : la carte Portefeuille disparaît.
