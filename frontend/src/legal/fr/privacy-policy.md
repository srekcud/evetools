## Politique de confidentialité

*Date d'entrée en vigueur : décembre 2026*

### 1. Responsable du traitement

Sylvain. Contact : infos@srekcud.be

### 2. Données collectées

- **Identité EVE Online :** nom du personnage, identifiant du personnage, corporation, alliance (fournis via EVE SSO OAuth2)
- **Jeton d'accès EVE SSO** (chiffré en base de données)
- **Données de jeu :** assets, jobs industriels, transactions du wallet, registre de minage, colonies planétaires, escalades, compétences, blueprints
- **Préférences de l'utilisateur :** langue, réglages d'affichage, configuration industrielle
- **Métadonnées du compte :** date de création, date de dernière connexion

### 3. Données NON collectées

- Aucune adresse e-mail personnelle
- Aucune information de paiement
- Aucun cookie de suivi ni cookie publicitaire
- Aucune revente ni partage de données à des fins publicitaires

### 4. Base légale (article 6 du RGPD)

- **Consentement :** en connectant votre compte EVE Online via SSO, vous consentez au traitement des données de jeu associées
- **Intérêt légitime :** fonctionnement technique du service (authentification, mise en cache, synchronisation)
- **Consentement (article 6.1.a) :** mesure d'audience avec PostHog, décrite à la section 5.1, révocable à tout moment dans les [réglages du compte](/settings/account)

### 5. Finalités

- Fournir les fonctionnalités de l'application (gestion industrielle, minage, PVE, interaction planétaire, escalades)
- Synchroniser les données de l'API ESI d'EVE Online
- Aucun usage commercial, aucune revente de données

#### 5.1 Mesure d'audience (PostHog)

Rien n'est chargé ni envoyé tant que vous n'avez pas accepté.

- **Sous-traitant :** PostHog, hébergement Cloud UE (Francfort) ; les données transitent par le serveur d'EVE Tools, qui les relaie à PostHog avec votre adresse IP
- **Finalités :** statistiques d'usage, enregistrement de session avec tous les textes et champs de saisie masqués, suivi des erreurs de l'interface
- **Données envoyées :** identifiant interne de votre compte, pages consultées sous la forme de leur modèle d'adresse (sans identifiants), avec l'onglet ouvert ou la page d'aide lue, événements d'usage (par exemple une synchronisation demandée), sessions masquées, erreurs (type et position dans le code, message seulement pour les erreurs du moteur JavaScript), identifiants d'appareil et de session, clics, défilements et mouvements du pointeur dans les enregistrements, informations techniques sur le navigateur (type, système, taille d'écran, langue, fuseau horaire) et adresse IP, inhérente à toute requête web, dont une localisation approximative peut être déduite
- **Données jamais envoyées :** noms et identifiants EVE de vos personnages, corporations et alliances. Dans les enregistrements, les portraits et logos sont remplacés par une image générique ; les icônes d'objets restent visibles
- **Retrait :** décochez la mesure d'audience dans les [réglages du compte](/settings/account) ; l'envoi s'arrête immédiatement

### 6. Destinataires des données

- Les données sont stockées sur des serveurs OVH en France (UE)
- Les données de jeu sont échangées avec l'API ESI de CCP Games (Islande/UE)
- Si vous avez accepté la mesure d'audience : PostHog, hébergement Cloud UE (Francfort), pour les données listées à la section 5.1
- Aucun autre transfert à des tiers

### 7. Conservation des données

- Les données sont conservées tant que votre compte est actif. Un compte sans connexion depuis 6 mois est supprimé automatiquement, sans avertissement préalable, comme si vous l'aviez supprimé vous-même (voir ci-dessous)
- Données de mesure d'audience chez PostHog : conservées le temps nécessaire aux optimisations de l'application ; à la suppression du compte, y compris automatique, EVE Tools demande à PostHog de supprimer votre profil, vos événements et vos enregistrements, ce que PostHog exécute en différé
- Vous pouvez supprimer votre compte à tout moment depuis la page [Personnages](/characters) (zone de danger). La suppression est immédiate.
- À la suppression du compte : vos personnages, vos jetons EVE SSO et toutes vos données personnelles détenues par EVE Tools sont effacés, et les copies techniques de vos données ESI conservées en cache sont supprimées
- Vos contributions approuvées et les ventes que vous avez enregistrées dans les projets de groupe d'autres membres sont conservées, sans aucun lien avec vous, et affichées comme « Pilote supprimé »
- Les données de corporation (assets de corporation, extractions et observateurs lunaires, taxe lunaire, états de synchronisation) sont effacées dès qu'aucun personnage actif de cette corporation ne reste dans EVE Tools, un personnage étant actif quand son compte s'est connecté au cours des 6 derniers mois et que son jeton EVE SSO est valide
- Vos jetons EVE SSO sont révoqués auprès de CCP au mieux de nos moyens ; vous pouvez aussi révoquer vous-même EVE Tools depuis la page des applications autorisées de votre compte EVE Online

### 8. Stockage dans le navigateur

- **Jeton JWT** (authentification) : localStorage, effacé à la déconnexion
- **Préférences d'affichage :** localStorage, strictement fonctionnel
- **Données OAuth temporaires :** sessionStorage, effacées automatiquement
- **Choix sur la mesure d'audience :** localStorage (`evetools.analyticsConsent.<identifiant du compte>`), propre à chaque compte
- **PostHog :** clés `ph_*` et `__ph_*` dans le localStorage et le sessionStorage, déposées uniquement après votre accord ; elles restent dans le navigateur après un retrait et s'effacent avec les données du site
- Aucun cookie de suivi

### 9. Vos droits (articles 15 à 21 du RGPD)

- **Droit d'accès :** consulter vos données
- **Droit de rectification :** les données de jeu sont mises à jour automatiquement depuis l'ESI
- **Droit à l'effacement :** supprimez immédiatement votre compte depuis la page [Personnages](/characters) ; les contributions et les ventes dans les projets de groupe d'autres membres sont conservées sous forme anonyme (« Pilote supprimé »)
- **Droit à la portabilité des données :** exporter vos données sur demande
- **Droit d'opposition :** révoquez l'accès OAuth depuis la page des applications autorisées de votre compte EVE Online ; la suppression du compte révoque aussi vos jetons EVE SSO auprès de CCP

> **Contact :** infos@srekcud.be
>
> **Autorité de contrôle :** Autorité de protection des données (APD/GBA), Rue de la Presse 35, 1000 Bruxelles, Belgique — [https://www.autoriteprotectiondonnees.be](https://www.autoriteprotectiondonnees.be)

### 10. Sécurité

- Jetons OAuth chiffrés en base de données
- Toutes les communications sont chiffrées (HTTPS/TLS)
- Authentification JWT avec expiration
- Aucun mot de passe stocké (délégué à EVE SSO)

### 11. Modifications de cette politique

- Toute modification sera publiée sur cette page
- La poursuite de l'utilisation après une modification vaut acceptation
