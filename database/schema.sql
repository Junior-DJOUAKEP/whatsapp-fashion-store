-- =====================================================================
--  Maison Élégance — Base de données du site vitrine + espace pro
--  MySQL 5.7+ / MariaDB 10.3+  ·  utf8mb4  ·  InnoDB
-- =====================================================================
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------
-- 1. COMPTES ADMIN ET SÉCURITÉ
-- ---------------------------------------------------------------------
CREATE TABLE admins (
  id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nom                VARCHAR(100) NOT NULL,
  email              VARCHAR(150) NOT NULL UNIQUE,
  mot_de_passe       VARCHAR(255) NOT NULL,              -- password_hash()
  role               ENUM('super_admin','employe') NOT NULL DEFAULT 'employe',
  actif              TINYINT(1) NOT NULL DEFAULT 1,
  derniere_connexion DATETIME NULL,
  created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME NULL ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Droits des employés (le super_admin a tous les droits sans ligne ici)
CREATE TABLE permissions (
  code        VARCHAR(50) PRIMARY KEY,
  libelle     VARCHAR(150) NOT NULL,
  groupe      VARCHAR(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE admin_permissions (
  admin_id    INT UNSIGNED NOT NULL,
  permission  VARCHAR(50) NOT NULL,
  PRIMARY KEY (admin_id, permission),
  FOREIGN KEY (admin_id)   REFERENCES admins(id) ON DELETE CASCADE,
  FOREIGN KEY (permission) REFERENCES permissions(code) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Blocage après X tentatives ratées + historique des connexions
CREATE TABLE tentatives_connexion (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email       VARCHAR(150) NOT NULL,
  ip          VARCHAR(45) NOT NULL,
  reussie     TINYINT(1) NOT NULL DEFAULT 0,
  user_agent  VARCHAR(255) NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_email_date (email, created_at),
  INDEX idx_ip_date (ip, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Mot de passe oublié (le token est stocké haché)
CREATE TABLE reinitialisations_mdp (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  admin_id    INT UNSIGNED NOT NULL,
  token_hash  CHAR(64) NOT NULL,
  expire_le   DATETIME NOT NULL,
  utilise     TINYINT(1) NOT NULL DEFAULT 0,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Journal d'activité : qui a fait quoi, quand
CREATE TABLE journal_activite (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  admin_id    INT UNSIGNED NULL,
  action      VARCHAR(50) NOT NULL,          -- creer, modifier, supprimer, restaurer, purger, connexion...
  entite      VARCHAR(50) NOT NULL,          -- produit, categorie, commande, parametre...
  entite_id   INT UNSIGNED NULL,
  details     TEXT NULL,                     -- JSON : anciennes / nouvelles valeurs
  ip          VARCHAR(45) NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_entite (entite, entite_id),
  INDEX idx_date (created_at),
  FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 2. CATALOGUE
-- ---------------------------------------------------------------------
-- 2 niveaux : univers (parent_id NULL) > catégorie (parent_id = univers)
CREATE TABLE categories (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  parent_id        INT UNSIGNED NULL,
  nom              VARCHAR(100) NOT NULL,
  slug             VARCHAR(120) NOT NULL UNIQUE,
  image            VARCHAR(255) NULL,          -- vignette affichée dans le menu
  description      TEXT NULL,
  ordre            INT NOT NULL DEFAULT 0,
  visible          TINYINT(1) NOT NULL DEFAULT 1,
  meta_titre       VARCHAR(160) NULL,
  meta_description VARCHAR(255) NULL,
  supprime_le      DATETIME NULL,              -- corbeille
  supprime_par     INT UNSIGNED NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_parent (parent_id, ordre),
  INDEX idx_corbeille (supprime_le),
  FOREIGN KEY (parent_id)    REFERENCES categories(id) ON DELETE CASCADE,
  FOREIGN KEY (supprime_par) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bibliothèque de couleurs (pré-remplie, recherche par nom)
CREATE TABLE couleurs (
  id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nom       VARCHAR(60) NOT NULL UNIQUE,
  code_hex  CHAR(7) NOT NULL,                 -- #RRGGBB
  famille   VARCHAR(30) NOT NULL,             -- bleu, rouge... (filtre côté site)
  actif     TINYINT(1) NOT NULL DEFAULT 1,
  INDEX idx_famille (famille)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tailles (
  id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  libelle  VARCHAR(30) NOT NULL,
  type     ENUM('vetement','chaussure','enfant','unique') NOT NULL,
  ordre    INT NOT NULL DEFAULT 0,
  UNIQUE KEY uq_taille (libelle, type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE produits (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  categorie_id     INT UNSIGNED NOT NULL,
  nom              VARCHAR(150) NOT NULL,
  slug             VARCHAR(180) NOT NULL UNIQUE,
  reference        VARCHAR(30) NULL UNIQUE,     -- générée auto (ex. CBK-000123), modifiable
  description      TEXT NULL,                   -- texte de présentation
  details          TEXT NULL,                   -- "Détails produit" : une ligne = une puce
  composition      TEXT NULL,                   -- "Composition et entretien" : une ligne = une puce
  info_taille      VARCHAR(255) NULL,           -- ex. "Le mannequin mesure 1m75 et porte du M"
  prix             INT UNSIGNED NOT NULL,       -- en FCFA (pas de centimes)
  prix_promo       INT UNSIGNED NULL,           -- NULL = pas en solde
  promo_debut      DATETIME NULL,               -- NULL = immédiat
  promo_fin        DATETIME NULL,               -- NULL = sans fin
  statut_stock     ENUM('en_stock','stock_limite','rupture') NOT NULL DEFAULT 'en_stock',
  nouveaute_jours  SMALLINT UNSIGNED NULL,      -- NULL = durée par défaut des paramètres ; 0 = jamais "Nouveau"
  statut           ENUM('brouillon','publie') NOT NULL DEFAULT 'publie',
  publie_le        DATETIME NULL,               -- point de départ du badge Nouveauté
  en_avant         TINYINT(1) NOT NULL DEFAULT 0, -- mis en avant sur l'accueil
  vues             INT UNSIGNED NOT NULL DEFAULT 0,
  clics_whatsapp   INT UNSIGNED NOT NULL DEFAULT 0,
  meta_titre       VARCHAR(160) NULL,
  meta_description VARCHAR(255) NULL,
  cree_par         INT UNSIGNED NULL,
  supprime_le      DATETIME NULL,               -- corbeille
  supprime_par     INT UNSIGNED NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_liste (categorie_id, statut, supprime_le, publie_le),
  INDEX idx_promo (prix_promo, promo_fin),
  INDEX idx_corbeille (supprime_le),
  FULLTEXT KEY ft_recherche (nom, description),
  FOREIGN KEY (categorie_id) REFERENCES categories(id) ON DELETE RESTRICT,
  FOREIGN KEY (cree_par)     REFERENCES admins(id) ON DELETE SET NULL,
  FOREIGN KEY (supprime_par) REFERENCES admins(id) ON DELETE SET NULL,
  CONSTRAINT chk_promo CHECK (prix_promo IS NULL OR prix_promo < prix)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Couleurs disponibles d'un produit (pastilles)
CREATE TABLE produit_couleurs (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  produit_id  INT UNSIGNED NOT NULL,
  couleur_id  INT UNSIGNED NOT NULL,
  ordre       INT NOT NULL DEFAULT 0,
  UNIQUE KEY uq_produit_couleur (produit_id, couleur_id),
  FOREIGN KEY (produit_id) REFERENCES produits(id) ON DELETE CASCADE,
  FOREIGN KEY (couleur_id) REFERENCES couleurs(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Photos : rattachées au produit, et optionnellement à une couleur
CREATE TABLE produit_images (
  id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  produit_id         INT UNSIGNED NOT NULL,
  produit_couleur_id INT UNSIGNED NULL,          -- NULL = photo commune à toutes les couleurs
  fichier            VARCHAR(255) NOT NULL,      -- version grande (ex. 1200px webp)
  miniature          VARCHAR(255) NOT NULL,      -- version liste (ex. 500px webp)
  ordre              INT NOT NULL DEFAULT 0,
  INDEX idx_produit (produit_id, produit_couleur_id, ordre),
  FOREIGN KEY (produit_id)         REFERENCES produits(id) ON DELETE CASCADE,
  FOREIGN KEY (produit_couleur_id) REFERENCES produit_couleurs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE produit_tailles (
  produit_id  INT UNSIGNED NOT NULL,
  taille_id   INT UNSIGNED NOT NULL,
  PRIMARY KEY (produit_id, taille_id),
  FOREIGN KEY (produit_id) REFERENCES produits(id) ON DELETE CASCADE,
  FOREIGN KEY (taille_id)  REFERENCES tailles(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 3. LIVRAISON, PAIEMENT, DEMANDES DE COMMANDE
-- ---------------------------------------------------------------------
CREATE TABLE zones_livraison (
  id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nom               VARCHAR(100) NOT NULL,       -- "Douala", "Autres villes"...
  type              ENUM('livraison','expedition') NOT NULL,
  frais             INT UNSIGNED NULL,           -- FCFA ; NULL = à confirmer sur WhatsApp
  delai             VARCHAR(100) NULL,           -- "24 à 48 h"
  actif             TINYINT(1) NOT NULL DEFAULT 1,
  ordre             INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Règles : quel paiement est proposé pour quel mode de réception
CREATE TABLE modes_paiement (
  id                   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code                 VARCHAR(30) NOT NULL UNIQUE,
  libelle              VARCHAR(100) NOT NULL,
  autorise_retrait     TINYINT(1) NOT NULL DEFAULT 0,
  autorise_livraison   TINYINT(1) NOT NULL DEFAULT 0,
  autorise_expedition  TINYINT(1) NOT NULL DEFAULT 0,
  actif                TINYINT(1) NOT NULL DEFAULT 1,
  ordre                INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Panier enregistré juste avant la redirection WhatsApp
CREATE TABLE commandes (
  id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  reference         VARCHAR(20) NOT NULL UNIQUE,  -- ex. CBK-2611-0042
  client_nom        VARCHAR(100) NULL,
  client_telephone  VARCHAR(30) NULL,
  mode_reception    ENUM('retrait','livraison','expedition') NOT NULL,
  zone_id           INT UNSIGNED NULL,
  ville             VARCHAR(100) NULL,            -- pour l'expédition
  quartier_adresse  VARCHAR(255) NULL,
  mode_paiement_id  INT UNSIGNED NOT NULL,
  sous_total        INT UNSIGNED NOT NULL,
  frais_livraison   INT UNSIGNED NULL,            -- NULL = à confirmer
  total             INT UNSIGNED NOT NULL,
  statut            ENUM('nouvelle','traitee','livree','annulee') NOT NULL DEFAULT 'nouvelle',
  note_admin        TEXT NULL,
  traitee_par       INT UNSIGNED NULL,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_statut_date (statut, created_at),
  FOREIGN KEY (zone_id)          REFERENCES zones_livraison(id) ON DELETE SET NULL,
  FOREIGN KEY (mode_paiement_id) REFERENCES modes_paiement(id) ON DELETE RESTRICT,
  FOREIGN KEY (traitee_par)      REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Les lignes gardent une copie du nom et du prix : l'historique reste juste
-- même si l'article est modifié ou supprimé ensuite
CREATE TABLE commande_lignes (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  commande_id    INT UNSIGNED NOT NULL,
  produit_id     INT UNSIGNED NULL,
  nom_produit    VARCHAR(150) NOT NULL,
  couleur        VARCHAR(60) NULL,
  taille         VARCHAR(30) NULL,
  quantite       SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  prix_unitaire  INT UNSIGNED NOT NULL,
  FOREIGN KEY (commande_id) REFERENCES commandes(id) ON DELETE CASCADE,
  FOREIGN KEY (produit_id)  REFERENCES produits(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 4. CONTENU DU SITE ET PARAMÈTRES
-- ---------------------------------------------------------------------
CREATE TABLE bannieres (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  titre         VARCHAR(150) NULL,
  sous_titre    VARCHAR(255) NULL,
  bouton_texte  VARCHAR(50) NULL,
  lien          VARCHAR(255) NULL,
  image         VARCHAR(255) NOT NULL,
  image_mobile  VARCHAR(255) NULL,
  date_debut    DATETIME NULL,
  date_fin      DATETIME NULL,
  actif         TINYINT(1) NOT NULL DEFAULT 1,
  ordre         INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pages (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug             VARCHAR(100) NOT NULL UNIQUE,
  titre            VARCHAR(150) NOT NULL,
  contenu          MEDIUMTEXT NULL,             -- HTML de l'éditeur (Summernote), nettoyé
  meta_titre       VARCHAR(160) NULL,
  meta_description VARCHAR(255) NULL,
  actif            TINYINT(1) NOT NULL DEFAULT 1,
  updated_at       DATETIME NULL ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE recherches_populaires (
  id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  libelle  VARCHAR(80) NOT NULL,
  terme    VARCHAR(80) NOT NULL,
  ordre    INT NOT NULL DEFAULT 0,
  actif    TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Paramètres clé / valeur, tous modifiables depuis l'espace pro
CREATE TABLE parametres (
  cle         VARCHAR(60) PRIMARY KEY,
  valeur      TEXT NULL,
  type        ENUM('texte','nombre','booleen','couleur','image','texte_long') NOT NULL DEFAULT 'texte',
  groupe      VARCHAR(30) NOT NULL,
  libelle     VARCHAR(150) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Suivi des mises à jour de la base (appliquées automatiquement)
CREATE TABLE migrations (
  fichier     VARCHAR(150) PRIMARY KEY,
  appliquee_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- =====================================================================
--  DONNÉES INITIALES
-- =====================================================================
INSERT INTO permissions (code, libelle, groupe) VALUES
('produits.voir',        'Voir les articles',                       'Catalogue'),
('produits.gerer',       'Ajouter / modifier les articles',         'Catalogue'),
('produits.supprimer',   'Envoyer des articles à la corbeille',     'Catalogue'),
('categories.gerer',     'Gérer les catégories',                    'Catalogue'),
('commandes.voir',       'Voir les demandes de commande',           'Commandes'),
('commandes.traiter',    'Changer le statut des commandes',         'Commandes'),
('bannieres.gerer',      'Gérer les bannières de l''accueil',       'Contenu'),
('pages.gerer',          'Modifier les pages et recherches populaires', 'Contenu'),
('corbeille.restaurer',  'Restaurer depuis la corbeille',           'Corbeille'),
('statistiques.voir',    'Voir le tableau de bord',                 'Suivi');
-- Réservé au super_admin (pas de permission attribuable) :
-- comptes employés, paramètres du site, livraison/paiement, suppression définitive,
-- sauvegarde, journal d'activité, mode maintenance.

INSERT INTO parametres (cle, valeur, type, groupe, libelle) VALUES
('nom_boutique',          'Maison Élégance',  'texte',      'general',   'Nom de la boutique'),
('logo_clair',            'uploads/site/elegance-logo-fond-clair.png',  'image', 'general', 'Logo pour fond clair'),
('logo_sombre',           'uploads/site/elegance-logo-fond-sombre.png', 'image', 'general', 'Logo pour fond sombre'),
('logo_badge',            'uploads/site/elegance-logo-badge.png',       'image', 'general', 'Logo badge rond'),
('favicon',               'uploads/site/favicon.ico',               'image', 'general', 'Favicon'),
('couleur_principale',    '#B8860B',          'couleur',    'general',   'Couleur principale du site'),
('whatsapp_numero',       '',                 'texte',      'contact',   'Numéro WhatsApp (format 2376XXXXXXXX)'),
('telephone',             '',                 'texte',      'contact',   'Téléphone affiché'),
('adresse',               '',                 'texte_long', 'contact',   'Adresse de la boutique'),
('horaires',              '',                 'texte_long', 'contact',   'Horaires d''ouverture'),
('lien_facebook',         '',                 'texte',      'reseaux',   'Lien Facebook'),
('lien_instagram',        '',                 'texte',      'reseaux',   'Lien Instagram'),
('lien_tiktok',           '',                 'texte',      'reseaux',   'Lien TikTok'),
('lien_chaine_whatsapp',  '',                 'texte',      'reseaux',   'Lien de la chaîne WhatsApp'),
('bandeau_actif',         '1',                'booleen',    'bandeau',   'Afficher le bandeau d''annonce'),
('bandeau_texte',         'Livraison partout à Douala · Expédition dans les autres villes', 'texte', 'bandeau', 'Texte du bandeau'),
('bandeau_couleur',       '#111111',          'couleur',    'bandeau',   'Couleur du bandeau'),
('nouveaute_jours',       '7',                'nombre',     'catalogue', 'Durée par défaut du badge Nouveauté (jours)'),
('articles_par_page',     '24',               'nombre',     'catalogue', 'Articles par page'),
('corbeille_jours',       '30',               'nombre',     'securite',  'Suppression automatique de la corbeille après (jours)'),
('tentatives_max',        '5',                'nombre',     'securite',  'Tentatives de connexion avant blocage'),
('blocage_minutes',       '15',               'nombre',     'securite',  'Durée du blocage (minutes)'),
('texte_livraison',       'Livraison payante partout à Douala. Expédition payante vers les autres villes du Cameroun.', 'texte_long', 'livraison', 'Texte livraison (fiche produit et panier)'),
('message_whatsapp_intro','Bonjour, je souhaite commander :', 'texte_long', 'commande', 'Début du message WhatsApp'),
('maintenance',           '0',                'booleen',    'general',   'Mode maintenance'),
('meta_description',      'Vêtements, chaussures et accessoires. Commande sur WhatsApp, livraison à Douala et expédition au Cameroun.', 'texte_long', 'seo', 'Description Google par défaut');

INSERT INTO zones_livraison (nom, type, frais, delai, ordre) VALUES
('Douala',                         'livraison',  NULL, NULL, 1),
('Autres villes (expédition)',     'expedition', NULL, NULL, 2);

INSERT INTO modes_paiement (code, libelle, autorise_retrait, autorise_livraison, autorise_expedition, ordre) VALUES
('boutique',      'Je paie en boutique',                         1, 0, 0, 1),
('cash_livraison','Espèces à la livraison',                      0, 1, 0, 2),
('mtn_momo',      'MTN Mobile Money',                            0, 1, 1, 3),
('orange_money',  'Orange Money',                                0, 1, 1, 4);

INSERT INTO pages (slug, titre, contenu) VALUES
('a-propos',          'À propos',            NULL),
('livraison',         'Livraison et expédition', NULL),
('comment-commander', 'Comment commander ?', NULL);

INSERT INTO tailles (libelle, type, ordre) VALUES
('XS','vetement',1),('S','vetement',2),('M','vetement',3),('L','vetement',4),('XL','vetement',5),('XXL','vetement',6),('3XL','vetement',7),('4XL','vetement',8),
('35','chaussure',1),('36','chaussure',2),('37','chaussure',3),('38','chaussure',4),('39','chaussure',5),('40','chaussure',6),('41','chaussure',7),('42','chaussure',8),('43','chaussure',9),('44','chaussure',10),('45','chaussure',11),('46','chaussure',12),
('0-3 mois','enfant',1),('3-6 mois','enfant',2),('6-12 mois','enfant',3),('1 an','enfant',4),('2 ans','enfant',5),('3 ans','enfant',6),('4 ans','enfant',7),('6 ans','enfant',8),('8 ans','enfant',9),('10 ans','enfant',10),('12 ans','enfant',11),('14 ans','enfant',12),
('Taille unique','unique',1);

INSERT INTO couleurs (nom, code_hex, famille) VALUES
('Noir','#000000','noir'),('Noir charbon','#1C1C1C','noir'),
('Blanc','#FFFFFF','blanc'),('Blanc cassé','#F5F3EE','blanc'),('Ivoire','#FFFFF0','blanc'),('Écru','#EFE6D2','blanc'),('Crème','#FFF8DC','blanc'),
('Gris clair','#D3D3D3','gris'),('Gris','#9E9E9E','gris'),('Gris chiné','#B5B5B0','gris'),('Gris anthracite','#3A3A3A','gris'),('Argent','#C0C0C0','gris'),
('Beige','#D8C3A5','beige'),('Sable','#C2B280','beige'),('Nude','#E3BC9A','beige'),('Taupe','#8B7D6B','beige'),('Camel','#C19A6B','beige'),('Kaki clair','#C3B091','beige'),
('Marron','#6F4E37','marron'),('Chocolat','#4E2A14','marron'),('Cognac','#9A463D','marron'),('Caramel','#AF6E4D','marron'),('Moka','#7B5B45','marron'),('Rouille','#B7410E','marron'),
('Rouge','#D32F2F','rouge'),('Rouge vif','#FF1A1A','rouge'),('Bordeaux','#6D071A','rouge'),('Lie-de-vin','#722F37','rouge'),('Cerise','#B5121B','rouge'),('Brique','#A23C26','rouge'),('Corail','#FF7F50','rouge'),
('Rose','#F48FB1','rose'),('Rose pâle','#F8D7DA','rose'),('Rose poudré','#E8C4C4','rose'),('Vieux rose','#C08081','rose'),('Fuchsia','#E91E8C','rose'),('Framboise','#C72C48','rose'),('Saumon','#FA8072','rose'),
('Orange','#FF8C00','orange'),('Pêche','#FFCBA4','orange'),('Abricot','#FBCEB1','orange'),('Terracotta','#C65D3B','orange'),('Moutarde','#D4A017','jaune'),
('Jaune','#FFD600','jaune'),('Jaune pâle','#FFF3B0','jaune'),('Citron','#F7E018','jaune'),('Or','#D4AF37','jaune'),('Doré','#C9A227','jaune'),
('Vert','#2E7D32','vert'),('Vert clair','#A5D6A7','vert'),('Vert menthe','#98E4C9','vert'),('Vert sauge','#9CAF88','vert'),('Vert olive','#708238','vert'),('Kaki','#6B6B3A','vert'),('Vert bouteille','#0B4D2C','vert'),('Vert émeraude','#009B77','vert'),('Vert pomme','#8DB600','vert'),('Turquoise','#30D5C8','vert'),
('Bleu','#1E63D6','bleu'),('Bleu ciel','#87CEEB','bleu'),('Bleu clair','#ADD8E6','bleu'),('Bleu roi','#1F3FBF','bleu'),('Bleu marine','#0B1F3A','bleu'),('Bleu nuit','#141B4D','bleu'),('Bleu jean','#5B7FA6','bleu'),('Bleu canard','#00687A','bleu'),('Bleu pétrole','#1D4E5F','bleu'),('Bleu électrique','#2C75FF','bleu'),('Indigo','#3F2A87','bleu'),
('Violet','#7B1FA2','violet'),('Lilas','#C8A2C8','violet'),('Lavande','#B9A9DE','violet'),('Mauve','#B784A7','violet'),('Prune','#5E2750','violet'),('Aubergine','#3B0A45','violet'),
('Multicolore','#999999','multi'),('Imprimé fleuri','#E7A1B0','multi'),('Imprimé wax','#E0912F','multi'),('Léopard','#C8A165','multi'),('Rayé','#555555','multi'),('Carreaux','#8C6D62','multi');

-- Compte super admin : le mot de passe est défini à l'installation (install.php)
-- via password_hash(), jamais en clair dans ce fichier.

-- =====================================================================
--  RÈGLES CALCULÉES (rappel pour le code PHP)
-- =====================================================================
-- Badge Nouveauté :
--   p.statut = 'publie' AND p.supprime_le IS NULL
--   AND p.publie_le >= NOW() - INTERVAL COALESCE(p.nouveaute_jours, <nouveaute_jours>) DAY
-- Solde actif :
--   p.prix_promo IS NOT NULL
--   AND (p.promo_debut IS NULL OR p.promo_debut <= NOW())
--   AND (p.promo_fin   IS NULL OR p.promo_fin   >= NOW())
-- Pourcentage affiché : ROUND((prix - prix_promo) / prix * 100)
-- Corbeille : purge des lignes où supprime_le < NOW() - INTERVAL <corbeille_jours> DAY
--   (lancée à l'ouverture de l'espace pro + tâche cron cPanel quotidienne en secours),
--   avec suppression des fichiers images correspondants.
