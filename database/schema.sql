CREATE DATABASE IF NOT EXISTS gestion_frais CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE gestion_frais;

CREATE TABLE utilisateur (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  nom           VARCHAR(100) NOT NULL,
  prenom        VARCHAR(100) NOT NULL,
  email         VARCHAR(150) NOT NULL UNIQUE,
  mot_de_passe        VARCHAR(255) NOT NULL,            -- store a bcrypt/argon2 hash, never plain text
  role                ENUM('ADMIN','MANAGER','EMPLOYE') NOT NULL,
  statut              ENUM('ACTIF','INACTIF') NOT NULL DEFAULT 'ACTIF',
  derniere_connexion  DATETIME NULL DEFAULT NULL,
  manager_id          INT NULL,                         -- "encadre": only for EMPLOYE
  FOREIGN KEY (manager_id) REFERENCES utilisateur(id) ON DELETE SET NULL
);

CREATE TABLE categorie_frais (
  id      INT AUTO_INCREMENT PRIMARY KEY,
  libelle VARCHAR(100) NOT NULL UNIQUE
);

CREATE TABLE mission (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  destination VARCHAR(150) NOT NULL,
  date_debut  DATE NOT NULL,
  date_fin    DATE NOT NULL,
  objectif    VARCHAR(255) NOT NULL,
  employe_id  INT NOT NULL,
  FOREIGN KEY (employe_id) REFERENCES utilisateur(id),
  CHECK (date_fin >= date_debut)
);

CREATE TABLE frais (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  montant      DECIMAL(10,2) NOT NULL CHECK (montant > 0),
  date         DATE NOT NULL,
  description  VARCHAR(255),
  statut       ENUM('EN_ATTENTE','VALIDE','REFUSE','REMBOURSE') NOT NULL DEFAULT 'EN_ATTENTE',
  mission_id   INT NOT NULL,
  categorie_id INT NOT NULL,
  FOREIGN KEY (mission_id)   REFERENCES mission(id) ON DELETE CASCADE,
  FOREIGN KEY (categorie_id) REFERENCES categorie_frais(id)
);

CREATE TABLE justificatif (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  nom_fichier VARCHAR(255) NOT NULL,
  chemin      VARCHAR(500) NOT NULL,
  date_upload DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  frais_id    INT NOT NULL,
  FOREIGN KEY (frais_id) REFERENCES frais(id) ON DELETE CASCADE   -- composition
);

CREATE TABLE validation (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  date_validation DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  commentaire     VARCHAR(500),
  approuve        BOOLEAN NOT NULL,
  frais_id        INT NOT NULL UNIQUE,            -- 0..1 validation per frais
  manager_id      INT NOT NULL,
  FOREIGN KEY (frais_id)   REFERENCES frais(id) ON DELETE CASCADE,
  FOREIGN KEY (manager_id) REFERENCES utilisateur(id),
  CHECK (approuve = TRUE OR (commentaire IS NOT NULL AND commentaire <> ''))  -- comment required on refusal
);

DELIMITER //

-- Rule: only EMPLOYE can have a manager_id (replaces CHECK incompatible with ON DELETE SET NULL in MySQL 8+/9+)
CREATE TRIGGER trg_utilisateur_insert BEFORE INSERT ON utilisateur
FOR EACH ROW
BEGIN
  IF NEW.manager_id IS NOT NULL AND NEW.role <> 'EMPLOYE' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Seul un EMPLOYE peut avoir un manager_id';
  END IF;
END//

CREATE TRIGGER trg_utilisateur_update BEFORE UPDATE ON utilisateur
FOR EACH ROW
BEGIN
  IF NEW.manager_id IS NOT NULL AND NEW.role <> 'EMPLOYE' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Seul un EMPLOYE peut avoir un manager_id';
  END IF;
END//

-- Rule: a frais can only be VALIDE if it has at least one justificatif
CREATE TRIGGER trg_frais_valide BEFORE UPDATE ON frais
FOR EACH ROW
BEGIN
  IF NEW.statut = 'VALIDE' AND OLD.statut <> 'VALIDE'
     AND (SELECT COUNT(*) FROM justificatif WHERE frais_id = OLD.id) = 0 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Justificatif obligatoire pour valider un frais';
  END IF;
END//

-- Rule: a frais can only be modified/deleted while EN_ATTENTE
CREATE TRIGGER trg_frais_delete BEFORE DELETE ON frais
FOR EACH ROW
BEGIN
  IF OLD.statut <> 'EN_ATTENTE' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Seuls les frais EN_ATTENTE peuvent etre supprimes';
  END IF;
END//

-- Rule: a mission can only be deleted if none of its frais is processed
CREATE TRIGGER trg_mission_delete BEFORE DELETE ON mission
FOR EACH ROW
BEGIN
  IF (SELECT COUNT(*) FROM frais WHERE mission_id = OLD.id AND statut <> 'EN_ATTENTE') > 0 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Mission avec frais traites : suppression impossible';
  END IF;
END//

DELIMITER ;