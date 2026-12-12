
# Gestion des frais de déplacement

## 1. Présentation

Application web de gestion des missions professionnelles et des frais de déplacement.

Elle permet aux employés de déclarer leurs frais, aux managers de traiter les demandes de remboursement et aux administrateurs de gérer les utilisateurs, les catégories et les statistiques.

## 2. Technologies utilisées

- PHP 8
- MySQL
- HTML, CSS et JavaScript
- XAMPP
- Git et GitHub

## 3. Prérequis

- PHP 8.1 ou supérieur
- MySQL compatible avec les triggers du projet
- XAMPP ou environnement PHP/MySQL équivalent
- Un navigateur web

## 4. Installation

### 4.1 Récupérer le projet

Cloner le dépôt GitHub :

```bash
git clone https://github.com/DexayMG/gestion_frais_de_deplacement.git
```

Ouvrir ensuite le dossier du projet.

### 4.2 Préparer la base de données

1. Démarrer MySQL depuis XAMPP.
2. Ouvrir phpMyAdmin.
3. Importer `database/schema.sql` dans une installation neuve.
4. Importer ensuite `database/reference.sql`.

Le premier script crée la base `gestion_frais`, ses tables, ses relations et ses triggers.

Le second ajoute les catégories : Transport, Hébergement, Restauration et Autres dépenses.

### 4.3 Configurer la connexion MySQL

Copier :

`config/config.example.php`

vers :

`config/config.php`

Adapter les paramètres locaux :

```php
<?php
return [
    'db_host' => 'localhost',
    'db_name' => 'gestion_frais',
    'db_user' => 'root',
    'db_pass' => '',
];
```

Ne jamais publier `config/config.php` sur GitHub.

### 4.4 Démarrer l'application

Depuis le dossier du projet, lancer :

```powershell
C:\xampp\php\php.exe -S localhost:8000 -t public
```

Ouvrir dans le navigateur :

http://localhost:8000

La connexion nécessite un compte utilisateur préalablement créé dans la base.

## 5. Rôles et fonctionnalités

### Employé
- Consulter et gérer ses missions.
- Déclarer ses frais de déplacement.
- Consulter les justificatifs associés.
- Suivre l'état des demandes de remboursement.

### Manager
- Consulter les frais de son équipe.
- Valider ou refuser les frais.
- Justifier les refus par un commentaire.
- Marquer les frais validés comme remboursés.

### Administrateur
- Gérer les utilisateurs.
- Gérer les catégories de frais.
- Consulter les rapports par employé.
- Analyser les dépenses par catégorie, par mois et par employé.

Certaines fonctionnalités peuvent être en attente de validation ou de tests selon l'état des Pull Requests.

## 6. Structure du projet

- `app/` : authentification, configuration et composants partagés.
- `config/` : configuration locale de la base de données.
- `core/` : fonctions de sécurité.
- `database/` : scripts SQL.
- `public/admin/` : fonctionnalités Administrateur.
- `public/manager/` : fonctionnalités Manager.
- `public/employe/` : fonctionnalités Employé.
- `public/css/` : styles de l'application.
- `docs/` : documentation complémentaire.

## 7. Sécurité

L'application utilise des contrôles d'accès par rôle, des requêtes SQL préparées et une protection CSRF pour les opérations sensibles.

Les mots de passe doivent être stockés sous forme de hash sécurisé.

## 8. Démonstration

Le scénario de démonstration et le manuel utilisateur sont préparés dans la documentation du projet.

## 9. Équipe

Projet académique réalisé en équipe dans le cadre du développement d'une application web de gestion des frais de déplacement.
