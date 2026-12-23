# Commandes du jour — module PrestaShop 9

**Auteur : Hervé D.** Cockpit mobile pour administrer les commandes et clients du jour
depuis l'app Android [CommandesDuJour-Android](https://github.com/gringo1er-rgb/commandesdujour-android).

- API JSON protégée par token (page BO *Vendre → Commandes du jour*)
- Commandes du jour, clients du jour, détail commande, changement de statut, recherche
- Total TTC réellement payé : jour et mois de la date consultée
- Compatible PrestaShop 9.0 → 9.2+ (testé sur 9.2.1), aucune table ajoutée

## Installation
1. Télécharger le zip de la dernière release et l'installer depuis le BO (Modules → Installez un module).
2. Ouvrir *Vendre → Commandes du jour* et générer un token.
3. Configurer l'app Android avec l'adresse de la boutique et ce token.

Toutes les versions sont dans les [releases](../../releases).
