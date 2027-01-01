# Commandes du jour — module PrestaShop 9

**Auteur : Hervé D.** Cockpit mobile pour administrer les commandes et clients du jour
depuis l'app Android [CommandesDuJour-Android](https://github.com/gringo1er-rgb/commandesdujour-android).

- API JSON protégée par token SHA-256 (page BO *Vendre → Commandes du jour*)
- **Téléchargement de facture PDF (v1.5.0)** : nouvel endpoint authentifié `action=invoice&id_order=<id>` renvoyant le PDF officiel généré par PrestaShop, + métadonnées `has_invoice` / `invoice_number` dans `action=order`
- **Connexion rapide par QR code (v1.4.0)** : lors de la génération d'un token, un QR code SVG est généré **100 % localement** (aucun service tiers) pour appairer l'application Android en un scan
- Commandes du jour, clients du jour, détail commande, changement de statut, recherche
- Total TTC réellement payé : jour et mois de la date consultée
- Compatible PrestaShop 9.0 → 9.2+ (testé sur 9.2.1), aucune table ajoutée

## Aperçu dans le back-office PrestaShop 9

![Connexion rapide par QR code — Commandes du jour PrestaShop 9](docs/screenshots/bo-qr-code.jpg)

| Configuration & état du token SHA-256 | Fiche module & endpoints API JSON / PDF |
| :---: | :---: |
| ![Configuration Commandes du jour PrestaShop 9](docs/screenshots/bo-configuration.jpg) | ![Module et API Commandes du jour PrestaShop 9](docs/screenshots/bo-module-api.jpg) |

## Installation
1. Télécharger le zip de la dernière release et l'installer depuis le BO (Modules → Installez un module).
2. Ouvrir *Vendre → Commandes du jour* et cliquer sur **Générer un nouveau token (QR code)**.
3. Dans l'app Android, toucher **Scanner un QR code** pour remplir automatiquement l'adresse et le token.

Toutes les versions sont dans les [releases](../../releases).
