## Politique de confidentialité

*Date d'entrée en vigueur : février 2026*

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
- Aucun outil d'analyse (ni Google Analytics, ni traceur tiers)
- Aucune donnée partagée avec des tiers

### 4. Base légale (article 6 du RGPD)

- **Consentement :** en connectant votre compte EVE Online via SSO, vous consentez au traitement des données de jeu associées
- **Intérêt légitime :** fonctionnement technique du service (authentification, mise en cache, synchronisation)

### 5. Finalités

- Fournir les fonctionnalités de l'application (gestion industrielle, minage, PVE, interaction planétaire, escalades)
- Synchroniser les données de l'API ESI d'EVE Online
- Aucun usage commercial, aucune revente de données

### 6. Destinataires des données

- Les données sont stockées sur des serveurs OVH en France (UE)
- Les données de jeu sont échangées avec l'API ESI de CCP Games (Islande/UE)
- Aucun transfert à des tiers

### 7. Conservation des données

- Les données sont conservées tant que votre compte est actif. Un compte sans connexion depuis 6 mois est supprimé automatiquement, sans avertissement préalable, comme si vous l'aviez supprimé vous-même (voir ci-dessous)
- Vous pouvez supprimer votre compte à tout moment depuis la page [Personnages](/characters) (zone de danger). La suppression est immédiate.
- À la suppression du compte : vos personnages, vos jetons EVE SSO et toutes vos données personnelles sont effacés, et les copies techniques de vos données ESI conservées en cache sont supprimées
- Vos contributions approuvées et les ventes que vous avez enregistrées dans les projets de groupe d'autres membres sont conservées, sans aucun lien avec vous, et affichées comme « Pilote supprimé »
- Les données de corporation (assets de corporation, extractions et observateurs lunaires, taxe lunaire, états de synchronisation) sont effacées dès qu'aucun personnage actif de cette corporation ne reste dans EVE Tools, un personnage étant actif quand son compte s'est connecté au cours des 6 derniers mois et que son jeton EVE SSO est valide
- Vos jetons EVE SSO sont révoqués auprès de CCP au mieux de nos moyens ; vous pouvez aussi révoquer vous-même EVE Tools depuis la page des applications autorisées de votre compte EVE Online

### 8. Stockage dans le navigateur

- **Jeton JWT** (authentification) : localStorage, effacé à la déconnexion
- **Préférences d'affichage :** localStorage, strictement fonctionnel
- **Données OAuth temporaires :** sessionStorage, effacées automatiquement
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
