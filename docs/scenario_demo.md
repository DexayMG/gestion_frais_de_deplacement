
# Scénario de démonstration finale
## Application : Gestion des frais de déplacement

### 1. Objectif

Présenter le fonctionnement de l'application à travers les trois rôles : Employé, Manager et Administrateur.

### 2. Préparation avant la démonstration

- Démarrer le serveur PHP et MySQL.
- Vérifier la connexion à la base `gestion_frais`.
- Préparer trois comptes de test : Administrateur, Manager et Employé.
- Vérifier que l'employé appartient à l'équipe du manager.
- Préparer une mission, des catégories et des frais de test.
- Préparer un justificatif pour la validation.

### 3. Déroulement de la démonstration

#### Étape 1 — Connexion Employé
1. Se connecter avec le compte Employé.
2. Présenter le tableau de bord.
3. Consulter les missions.
4. Déclarer un nouveau frais.
5. Présenter son statut initial : EN_ATTENTE.

#### Étape 2 — Traitement Manager
1. Se déconnecter du compte Employé.
2. Se connecter avec le compte Manager.
3. Ouvrir les frais de l'équipe.
4. Consulter le détail du frais déclaré.
5. Valider le frais si son justificatif est disponible.
6. Montrer le passage au statut VALIDE.
7. Marquer le frais comme remboursé.
8. Vérifier le statut REMBOURSE.

#### Étape 3 — Exemple de refus
1. Sélectionner un autre frais EN_ATTENTE.
2. Cliquer sur « Refuser ce frais ».
3. Saisir un commentaire obligatoire.
4. Confirmer le refus.
5. Vérifier le statut REFUSE.

#### Étape 4 — Suivi Employé
1. Revenir au compte Employé.
2. Consulter « Mes frais ».
3. Vérifier les statuts des frais traités.
4. Présenter le motif du refus.

#### Étape 5 — Espace Administrateur
1. Se connecter avec le compte Administrateur.
2. Présenter la gestion des utilisateurs.
3. Consulter les catégories de frais.
4. Ouvrir les rapports.
5. Ouvrir « Statistiques ».
6. Présenter les totaux par catégorie, mois et employé.
7. Modifier le filtre par période.
8. Présenter le graphique des dépenses mensuelles.

### 4. Vérifications de sécurité

- Un employé ne doit pas accéder aux frais d'un autre employé.
- Un manager ne doit pas traiter les frais hors de son équipe.
- Seul un administrateur doit accéder aux statistiques globales.
- Un frais non validé ne doit pas pouvoir être marqué comme remboursé.

### 5. Conclusion

Cette démonstration présente le cycle de gestion d'un frais de déplacement, depuis sa déclaration jusqu'à son remboursement, ainsi que les outils d'administration et d'analyse.

### 6. Remarque

Le scénario doit être exécuté et vérifié avant la présentation. Les fonctionnalités non encore intégrées ou non fonctionnelles devront être adaptées ou retirées de la démonstration.
