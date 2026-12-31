## Privacy Policy

*Effective date: December 2026*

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
- No sale or sharing of data for advertising

### 4. Legal Basis (GDPR Article 6)

- **Consent:** by connecting your EVE Online account via SSO, you consent to the processing of associated game data
- **Legitimate interest:** technical operation of the service (authentication, caching, synchronization)
- **Consent (Article 6.1.a):** audience measurement with PostHog, described in section 5.1, which you can withdraw at any time in the [account settings](/settings/account)

### 5. Purpose

- Provide application features (industry management, mining, PVE, planetary interaction, escalations)
- Synchronize data from EVE Online's ESI API
- No commercial use, no data resale

#### 5.1 Audience Measurement (PostHog)

Nothing is loaded or sent until you have accepted.

- **Processor:** PostHog, EU Cloud hosting (Frankfurt); the data transits through the EVE Tools server, which relays it to PostHog together with your IP address
- **Purposes:** usage statistics, session replay with every text and input masked, interface error tracking
- **Data sent:** your internal account ID, the pages you visit as their address template (without identifiers), with the open tab or the help page being read, usage events (for example a requested synchronisation), masked sessions, errors (type and position in the code, message only for errors raised by the JavaScript engine), device and session identifiers, clicks, scrolls and pointer movements in recordings, technical information about the browser (type, system, screen size, language, time zone) and the IP address, inherent to any web request, from which an approximate location can be derived
- **Data never sent:** names and EVE IDs of your characters, corporations and alliances. In recordings, portraits and logos are replaced by a generic image; item icons stay visible
- **Withdrawal:** untick audience measurement in the [account settings](/settings/account); sending stops immediately

### 6. Data Recipients

- Data is stored on OVH servers in France (EU)
- Game data is exchanged with CCP Games' ESI API (Iceland/EU)
- If you accepted audience measurement: PostHog, EU Cloud hosting (Frankfurt), for the data listed in section 5.1
- No other transfer to third parties

### 7. Data Retention

- Data is retained as long as your account is active. An account with no login for 6 months is deleted automatically, without prior notice, as if you had deleted it yourself (see below)
- Audience measurement data at PostHog: kept for as long as needed to optimise the application; on account deletion, including the automatic one, EVE Tools asks PostHog to delete your profile, events and recordings, which PostHog carries out asynchronously
- You can delete your account at any time from the [Characters](/characters) page (Danger zone). Deletion is immediate.
- Upon account deletion: your characters, EVE SSO tokens and all your personal data held by EVE Tools are erased, and the technical copies of your ESI data held in cache are deleted
- Your approved contributions and the sales you recorded in other members' group projects are kept, without any link to you, and shown as "Deleted pilot"
- Corporation data (corporation assets, moon extractions and observers, moon tax, synchronisation states) is erased once no active character of that corporation remains in EVE Tools, a character being active when its account logged in during the last 6 months and its EVE SSO token is valid
- Your EVE SSO tokens are revoked with CCP on a best-effort basis; you can also revoke EVE Tools yourself from the authorized applications page of your EVE Online account

### 8. Browser Storage

- **JWT token** (authentication): localStorage, cleared on logout
- **Display preferences:** localStorage, strictly functional
- **Temporary OAuth data:** sessionStorage, automatically cleared
- **Audience measurement choice:** localStorage (`evetools.analyticsConsent.<account ID>`), specific to each account
- **PostHog:** `ph_*` and `__ph_*` keys in localStorage and sessionStorage, set only after your consent; they stay in the browser after a withdrawal and are cleared with the site data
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
