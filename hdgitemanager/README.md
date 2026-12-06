# HD Gîte Manager — Gestion & Réservation de Gîtes pour PrestaShop

**Auteur :** Hervé D  
**Version :** 1.0.0  
**Compatibilité PrestaShop :** `1.7.0.0` → `9.x.x` (PrestaShop 1.7, 8 et 9)  
**Compatibilité PHP :** `7.2` → `8.5`  
**Thèmes compatibles :** Classic (PS 1.7 / 8), Hummingbird (PS 9) et thèmes tiers  
**Surcharges du cœur (overrides) :** Aucune (`0` override — mises à jour PrestaShop sans risque)

---

## Présentation

**HD Gîte Manager** transforme n'importe quelle boutique PrestaShop en **site vitrine et plateforme de réservation autonome** pour **un ou plusieurs gîtes / meublés de tourisme**, en exploitant nativement le tunnel de commande, les moyens de paiement (Stripe, PayPal, PayPlug, virement…), les factures PDF et les e-mails de PrestaShop.

### Adaptation automatique selon votre version de PrestaShop
* **PrestaShop 8.1+ & 9.x :** calcul dynamique du montant du séjour via le hook natif `actionProductPriceCalculation`.
* **PrestaShop 1.7.x & 8.0.x :** gestion automatique d'un `SpecificPrice` lié au panier (`id_cart`), purgé à l'expiration du verrou.
* **Fiche commande Back-Office :** utilise `displayAdminOrderMain` (PS 1.7.7+ / 8 / 9) ou `displayAdminOrder` (PS 1.7.0–1.7.6) automatiquement.

---

## Installation (2 minutes)

1. Dans votre Back-Office PrestaShop, allez dans **Modules → Gestionnaire de modules → Installer un module**.
2. Téléversez l'archive **`hdgitemanager-1.0.0.zip`**.
3. Cliquez sur **Configurer** ou ouvrez le nouvel onglet du menu latéral **Vendre → Gestion des Gîtes**.

> Dès l'installation, un premier gîte modèle, deux saisons exemples et trois options facultatives sont créés et immédiatement personnalisables.

---

## Descriptif complet des options (Back-Office)

L'interface d'administration est organisée en **6 onglets** accessibles sans toucher au code :

### 1. Calendrier & Réservations
* **Vue mensuelle par gîte** : visualise d'un coup d'œil les nuits libres, réservées (vert), bloquées manuellement (orange) et en cours de paiement (bleu).
* **Blocage manuel de dates** : fermez instantanément des dates (travaux, usage personnel, fermeture annuelle) pour les rendre indisponibles en ligne.
* **Saisie manuelle (téléphone / direct)** : enregistrez une réservation prise hors ligne avec calcul automatique du prix estimé.
* **Libération / Annulation** : libérez des dates en 1 clic. Les commandes PrestaShop annulées ou remboursées libèrent également leurs dates automatiquement.
* **Flux iCal privés (`.ics`)** : URL sécurisée par jeton secret (par gîte et globale) à coller dans Google Calendar, Apple Calendar ou Outlook.

### 2. Mes Gîtes (mode 1 gîte ou multi-gîtes)
Pour chaque hébergement, vous configurez :
* **Identité vitrine :** nom, accroche, localisation, photo principale (Hero), description complète et liste d'équipements.
* **Tarif de base (€ / nuit) :** prix appliqué par défaut hors saison spécifique.
* **Tarif week-end (€ / nuit) :** tarif optionnel appliqué automatiquement aux nuits du vendredi et du samedi (`0` = désactivé).
* **Frais de ménage (€ / séjour) :** forfait fixe ajouté une fois par séjour.
* **Taxe de séjour (€ / adulte / nuit) :** calculée automatiquement selon `tarif × nombre d'adultes × nombre de nuits` (les enfants ne sont pas facturés).
* **Durée de séjour :** nombre minimum et maximum de nuits autorisées.
* **Capacité d'accueil :** adultes max, enfants max et capacité totale max (le moteur bloque automatiquement tout dépassement).
* **Horaires :** heure d'arrivée (ex. `16h00`) et heure de départ (ex. `10h00`), rappelés sur la vitrine et le récapitulatif de commande.
* **Produit virtuel automatique :** chaque gîte crée son propre produit virtuel PrestaShop (invisible en catalogue classique, sans frais de port).
* *Affichage intelligent :* avec **1 gîte actif**, la vitrine s'affiche directement ; dès **2 gîtes actifs**, un sélecteur de logement apparaît automatiquement en haut de page.

### 3. Saisons tarifaires
* **Périmètre :** applicable à **Tous les gîtes** ou à un **gîte spécifique**.
* **Période :** date de début et date de fin.
* **Tarifs saisonniers :** prix par nuit + tarif week-end saisonnier optionnel.
* **Durée minimum propre à la saison :** ex. imposer 4 ou 7 nuits minimum en haute saison été.
* **Priorité :** en cas de chevauchement de deux périodes (ex. un pont férié au sein d'une moyenne saison), la priorité la plus élevée l'emporte.

### 4. Options facultatives (Extras)
Ajoutez autant de services additionnels que souhaité (globaux ou propres à un gîte), avec **4 modes de calcul** :
* **Forfait par séjour** *(ex. kit bébé, arrivée anticipée / départ tardif)*
* **Par nuit** *(ex. location de vélos, bois de cheminée, chauffage piscine)*
* **Par personne** *(ex. linge de lit & serviettes)*
* **Par personne et par nuit** *(ex. petit-déjeuner)*

### 5. Réglages généraux
* **Affichage page d'accueil :** activer ou désactiver l'affichage de la vitrine sur la page d'accueil (`Oui` par défaut). Dans tous les cas, une page dédiée reste accessible sur `/module/hdgitemanager/booking`.
* **Couleurs de la marque :** sélecteur de **couleur principale** et **couleur d'accent** pour harmoniser instantanément le module à votre charte graphique.
* **Verrou panier anti-double réservation (minutes) :** durée pendant laquelle des dates en cours de paiement sont verrouillées par transaction SQL (`20 min` par défaut), empêchant techniquement toute double réservation simultanée.
* **Coordonnées :** e-mail et téléphone affichés dans les informations pratiques.

### 6. Guide des options intégré
Un résumé pratique directement consultable dans le Back-Office pour prendre en main toutes les fonctionnalités à tout moment.
