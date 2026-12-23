# Commandes du jour — module PrestaShop 9

Auteur : **Hervé D**.

Cockpit mobile pour administrer **les commandes et les clients du jour** depuis une
application Android. Le module expose une API JSON protégée par token ; l'app
« Commandes du jour » s'y connecte.

Compatible **PrestaShop 9.0 → 9.2+** (testé sur 9.2.1). Aucune modification du cœur,
aucune table ajoutée. Désinstallation propre (onglet et configuration supprimés).

## Installation

1. BO → **Modules → Installez un module** → charger le zip `commandesdujour-1.0.0.zip`.
2. Ouvrir l'onglet **Vendre → Commandes du jour**.
3. Cliquer sur **« Générer un nouveau token »** et copier immédiatement le token
   (il n'est affiché qu'une seule fois ; seul son hash est stocké).
4. Dans l'application Android : saisir l'**adresse de la boutique** (ex.
   `https://ma-boutique.com`) et le **token**, puis « Tester » et « Enregistrer ».

## Fonctionnalités de l'API

| Action | Paramètres | Description |
|---|---|---|
| `ping` | — | Nom de la boutique, versions, fuseau (sans token) |
| `orders` | `date` (AAAA-MM-JJ, défaut : aujourd'hui) | Commandes du jour : client, téléphone, total, statut, ville |
| `customers` | `date` | Clients créés ce jour : coordonnées, ville, nb commandes, total dépensé |
| `order` | `id_order` | Détail : produits, totaux, adresses, transporteur, historique |
| `statuses` | — | Statuts de commande disponibles |
| `setstatus` | POST `id_order`, `id_order_state`, `send_email` (0/1) | Changement de statut (avec e-mail client optionnel) |
| `search` | `q` (2 car. min) | Recherche commandes + clients (référence, nom, e-mail, téléphone) |

URL : `/index.php?fc=module&module=commandesdujour&controller=api&action=…`
Authentification : en-tête **`X-Api-Token`** (ou paramètre `apitoken`).

## Sécurité

- Le token est stocké **haché (SHA-256)** ; il est régénérable à tout moment depuis le BO
  (l'ancien est immédiatement révoqué).
- L'API peut être désactivée d'un clic depuis la page de configuration.
- Utilisez une boutique en **HTTPS**.

## App Android

Téléchargement : `CommandesDuJour-1.0.apk` (Android 8.0+, sideload autorisé).
Écrans : Commandes du jour / Clients du jour (sélecteur de date, rafraîchissement
par tiré), fiche commande (produits, totaux, coordonnées, changement de statut),
recherche globale, coup de fil direct depuis une commande ou un client.
