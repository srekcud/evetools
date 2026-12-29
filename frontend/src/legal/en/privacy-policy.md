## Privacy Policy

*Effective date: February 2026*

### 1. Data Controller

Sylvain. Contact: infos@srekcud.be

### 2. Data Collected

- **EVE Online identity:** character name, character ID, corporation, alliance (provided via EVE SSO OAuth2)
- **EVE SSO access token** (encrypted in database)
- **In-game data:** assets, industry jobs, wallet transactions, mining ledger, planetary colonies, escalations, skills, blueprints
- **User preferences:** language, display settings, industry configuration
- **Account metadata:** creation date, last login date

### 3. Data NOT Collected

- No personal email address
- No payment information
- No tracking cookies or advertising cookies
- No analytics tools (no Google Analytics, no third-party trackers)
- No data shared with third parties

### 4. Legal Basis (GDPR Article 6)

- **Consent:** by connecting your EVE Online account via SSO, you consent to the processing of associated game data
- **Legitimate interest:** technical operation of the service (authentication, caching, synchronization)

### 5. Purpose

- Provide application features (industry management, mining, PVE, planetary interaction, escalations)
- Synchronize data from EVE Online's ESI API
- No commercial use, no data resale

### 6. Data Recipients

- Data is stored on OVH servers in France (EU)
- Game data is exchanged with CCP Games' ESI API (Iceland/EU)
- No transfer to third parties

### 7. Data Retention

- Data is retained as long as your account is active. An account with no login for 6 months is deleted automatically, without prior notice, as if you had deleted it yourself (see below)
- You can delete your account at any time from the [Characters](/characters) page (Danger zone). Deletion is immediate.
- Upon account deletion: your characters, EVE SSO tokens and all your personal data are erased, and the technical copies of your ESI data held in cache are deleted
- Your approved contributions and the sales you recorded in other members' group projects are kept, without any link to you, and shown as "Deleted pilot"
- Corporation data (corporation assets, moon extractions and observers, moon tax, synchronisation states) is erased once no active character of that corporation remains in EVE Tools, a character being active when its account logged in during the last 6 months and its EVE SSO token is valid
- Your EVE SSO tokens are revoked with CCP on a best-effort basis; you can also revoke EVE Tools yourself from the authorized applications page of your EVE Online account

### 8. Browser Storage

- **JWT token** (authentication): localStorage, cleared on logout
- **Display preferences:** localStorage, strictly functional
- **Temporary OAuth data:** sessionStorage, automatically cleared
- No tracking cookies

### 9. Your Rights (GDPR Articles 15-21)

- **Right of access:** view your data
- **Right to rectification:** game data is automatically updated from ESI
- **Right to erasure:** delete your account immediately from the [Characters](/characters) page; contributions and sales in other members' group projects are kept anonymized ("Deleted pilot")
- **Right to data portability:** export your data upon request
- **Right to object:** revoke OAuth access from the authorized applications page of your EVE Online account; account deletion also revokes your EVE SSO tokens with CCP

> **Contact:** infos@srekcud.be
>
> **Supervisory authority:** Autorite de protection des donnees (APD/GBA), Rue de la Presse 35, 1000 Brussels, Belgium — [https://www.autoriteprotectiondonnees.be](https://www.autoriteprotectiondonnees.be)

### 10. Security

- OAuth tokens encrypted in database
- All communications encrypted (HTTPS/TLS)
- JWT authentication with expiration
- No passwords stored (delegated to EVE SSO)

### 11. Changes to This Policy

- Any changes will be posted on this page
- Continued use after changes constitutes acceptance
