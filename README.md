# HD Gîte Manager — Gestion & Réservation de Gîtes

Module PrestaShop (**1.7.0 à 9.x.x**, zéro override) par **Hervé D**.

![HD Gîte Manager — Back-Office PrestaShop](docs/banner-bo-v1.3.0.png)

## Présentation

**HD Gîte Manager** transforme PrestaShop en plateforme de réservation autonome pour un ou plusieurs gîtes, sans commission d'intermédiaire et compatible avec tous les modules de paiement PrestaShop :
- Gestion mono-gîte ou multi-gîtes (calendriers, tarifs, photos, équipements et produits virtuels indépendants).
- Calendrier interactif 2 mois avec devis en temps réel : tarif standard, tarif week-end, saisons tarifaires (priorités & nuits min.), frais de ménage, taxe de séjour automatique (adultes) et options facultatives (4 modes de calcul).
- Protection anti-double réservation par verrou SQL transactionnel.
- Paiements différés (virement, chèque) : statut **En attente de confirmation**, tempo de libération automatique paramétrable et relance par e-mail en 1 clic.
- Gestion complète des **cautions / dépôts de garantie** (TVA 0 %, hors facture séjour) : chèque/espèces à l'arrivée, virement avant séjour ou empreinte CB sans débit via lien externe (Swikly, Stripe…), suivi des statuts et e-mails dédiés.
- **API REST mobile & appairage par QR code** (nouvel onglet *Application mobile (QR)*) pour piloter vos gîtes depuis l’[application Android HD Gîte Manager](https://github.com/gringo1er-rgb/hdgitemanager-android), avec double profil de tokens SHA-256 : **Propriétaire** (accès complet) et **Conciergerie / Ménage** (lecture seule sans données financières).
- Blocage manuel de dates, export iCal (`.ics`) global et par gîte, et CRON optionnel.

## Application Android compagnon

Pilotez vos gîtes sur le terrain (tableau de bord KPI, planning multi-gîtes, relances, cautions, état des lieux photo, mode Conciergerie, notifications & cache hors-ligne) :
👉 **https://github.com/gringo1er-rgb/hdgitemanager-android**

## Installation

Téléchargez l'archive `hdgitemanager-X.Y.Z.zip` depuis l'onglet **Releases** et importez-la dans **Modules → Gestionnaire de modules → Installer un module**.

## Historique des versions

### v1.3.0
- Ajout de l'API REST JSON mobile (`controllers/front/api.php`, 19 actions, fonctionnelle même en mode maintenance).
- Nouvel onglet Back-Office **Application mobile (QR)** avec génération locale de QR code SVG (ISO/IEC 18004, zéro appel externe) et gestion indépendante de deux tokens SHA-256 révocables (**Propriétaire** et **Conciergerie / Ménage**).

### v1.2.0
- Gestion complète des cautions par gîte (montant, mode, lien externe, modalités) et affichage transparent vitrine/devis/panier/checkout.
- Suivi par réservation (À recevoir, Reçue avec référence, Restituée avec e-mail automatique, Retenue avec montant et motif) et demande automatique à J-X jours par CRON.

### v1.1.0
- Statut « En attente de confirmation » pour les paiements différés avec tempo de libération automatique paramétrable et passage automatique à Confirmée dès réception du règlement.
- Bouton « Relancer par mail » en 1 clic + confirmation manuelle, endpoint CRON, correctif SQL `FOR UPDATE` et chargement conditionnel des assets.

### v1.0.0
- Version initiale : multi-gîtes, calendrier interactif 2 mois, saisons, ménage, taxe de séjour, options, verrou anti-double réservation, blocage manuel, tableau de bord 6 onglets et export iCal.
