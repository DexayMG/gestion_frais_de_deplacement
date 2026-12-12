-- Données de référence : les 4 catégories de frais demandées par le sujet.
-- À importer UNE fois, après schema.sql. Rejouable sans doublons.
USE gestion_frais;

INSERT IGNORE INTO categorie_frais (libelle) VALUES
  ('Transport'),
  ('Hébergement'),
  ('Restauration'),
  ('Autres dépenses');
