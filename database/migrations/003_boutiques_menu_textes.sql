-- Points de vente (localisation GPS, horaires, photos), menu du site, textes modifiables

CREATE TABLE IF NOT EXISTS boutiques (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nom          VARCHAR(100) NOT NULL,
  adresse      VARCHAR(255) NULL,
  repere       VARCHAR(255) NULL,          -- "face à la pharmacie…"
  ville        VARCHAR(100) NULL,
  telephone    VARCHAR(30) NULL,
  whatsapp     VARCHAR(20) NULL,           -- vide = numéro WhatsApp général
  latitude     DECIMAL(10,7) NULL,
  longitude    DECIMAL(10,7) NULL,
  horaires     TEXT NULL,                  -- JSON : {"1":{"o":"09:00","f":"19:00"}, …, "7":null}
  horaires_note VARCHAR(255) NULL,         -- ex. "Fermé les jours fériés"
  description  TEXT NULL,
  retrait      TINYINT(1) NOT NULL DEFAULT 1, -- retrait des commandes possible ici
  actif        TINYINT(1) NOT NULL DEFAULT 1,
  ordre        INT NOT NULL DEFAULT 0,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME NULL ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS boutique_photos (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  boutique_id  INT UNSIGNED NOT NULL,
  fichier      VARCHAR(255) NOT NULL,
  miniature    VARCHAR(255) NOT NULL,
  ordre        INT NOT NULL DEFAULT 0,
  FOREIGN KEY (boutique_id) REFERENCES boutiques(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS menu_liens (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  libelle        VARCHAR(60) NOT NULL,
  type           ENUM('accueil','catalogue','nouveautes','promos','boutiques','page','categorie','url') NOT NULL,
  cible          VARCHAR(255) NULL,        -- slug de page, id de catégorie ou adresse
  nouvel_onglet  TINYINT(1) NOT NULL DEFAULT 0,
  surligne       TINYINT(1) NOT NULL DEFAULT 0, -- affiché en couleur (ex. Promos)
  actif          TINYINT(1) NOT NULL DEFAULT 1,
  ordre          INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO menu_liens (libelle, type, cible, surligne, ordre)
SELECT * FROM (SELECT 'Accueil' a, 'accueil' b, NULL c, 0 d, 10 e UNION ALL
               SELECT 'Catalogue', 'catalogue', NULL, 0, 20 UNION ALL
               SELECT 'Promos', 'promos', NULL, 1, 30 UNION ALL
               SELECT 'Notre boutique', 'boutiques', NULL, 0, 40 UNION ALL
               SELECT 'À propos', 'page', 'a-propos', 0, 50) t
WHERE NOT EXISTS (SELECT 1 FROM menu_liens);

-- Retrait : boutique choisie par le client
ALTER TABLE commandes ADD COLUMN boutique_id INT UNSIGNED NULL AFTER zone_id;
ALTER TABLE commandes ADD CONSTRAINT fk_commandes_boutique FOREIGN KEY (boutique_id) REFERENCES boutiques(id) ON DELETE SET NULL;

-- Première boutique créée à partir des coordonnées déjà saisies
INSERT INTO boutiques (nom, adresse, ville, telephone, horaires, ordre)
SELECT 'Boutique principale', NULLIF((SELECT valeur FROM parametres WHERE cle = 'adresse'), ''), 'Douala',
       NULLIF((SELECT valeur FROM parametres WHERE cle = 'telephone'), ''),
       '{"1":{"o":"09:00","f":"19:00"},"2":{"o":"09:00","f":"19:00"},"3":{"o":"09:00","f":"19:00"},"4":{"o":"09:00","f":"19:00"},"5":{"o":"09:00","f":"19:00"},"6":{"o":"09:00","f":"19:00"},"7":null}', 10
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM boutiques);

-- Textes du site modifiables
INSERT IGNORE INTO parametres (cle, valeur, type, groupe, libelle) VALUES
('accueil_hero_titre',  'Mode, élégance et style', 'texte', 'textes', 'Accueil sans bannière : titre'),
('accueil_hero_texte',  'Choisissez vos articles, envoyez votre panier sur WhatsApp, nous nous occupons du reste.', 'texte_long', 'textes', 'Accueil sans bannière : texte'),
('catalogue_intro',     'Retrouvez tous nos univers : vêtements, chaussures et accessoires.', 'texte_long', 'textes', 'Texte d''introduction de la page Catalogue'),
('boutique_intro',      'Venez découvrir nos articles, essayer et repartir avec vos coups de cœur.', 'texte_long', 'textes', 'Texte d''introduction de la page Notre boutique'),
('reassurance_1_titre', 'Commande sur WhatsApp', 'texte', 'textes', 'Engagement 1 : titre'),
('reassurance_1_texte', 'Votre panier est envoyé en un clic', 'texte', 'textes', 'Engagement 1 : texte'),
('reassurance_2_titre', 'Livraison à Douala', 'texte', 'textes', 'Engagement 2 : titre'),
('reassurance_2_texte', 'Expédition dans tout le Cameroun', 'texte', 'textes', 'Engagement 2 : texte'),
('reassurance_3_titre', 'Paiement simple', 'texte', 'textes', 'Engagement 3 : titre'),
('reassurance_3_texte', 'Espèces, MTN MoMo ou Orange Money', 'texte', 'textes', 'Engagement 3 : texte'),
('reassurance_4_titre', 'Retrait en boutique', 'texte', 'textes', 'Engagement 4 : titre'),
('reassurance_4_texte', 'Venez essayer et payer sur place', 'texte', 'textes', 'Engagement 4 : texte'),
('footer_texte',        'Mode, chaussures et accessoires. Commande sur WhatsApp, livraison à Douala et expédition au Cameroun.', 'texte_long', 'textes', 'Texte de présentation du pied de page');

UPDATE parametres SET libelle = 'Adresse (utilisée si aucun point de vente n''est renseigné)' WHERE cle = 'adresse';
UPDATE parametres SET libelle = 'Horaires (utilisés si aucun point de vente n''est renseigné)' WHERE cle = 'horaires';
