-- v3.1 : statuts de commande, stock par taille/couleur, alertes retour en stock,
-- fichier clients, ventes flash, application téléphone (PWA), sauvegarde mensuelle par e-mail.
-- N'efface rien : ajoute seulement des colonnes, des tables et des paramètres.

-- 1. Statuts de commande : Nouvelle → Confirmée → Payée → Livrée / Annulée (« Traitée » devient « Confirmée »)
ALTER TABLE commandes MODIFY statut ENUM('nouvelle','traitee','confirmee','payee','livree','annulee') NOT NULL DEFAULT 'nouvelle';
UPDATE commandes SET statut = 'confirmee' WHERE statut = 'traitee';
ALTER TABLE commandes MODIFY statut ENUM('nouvelle','confirmee','payee','livree','annulee') NOT NULL DEFAULT 'nouvelle';

ALTER TABLE commandes
  ADD COLUMN stock_deduit    TINYINT(1)  NOT NULL DEFAULT 0 AFTER statut,
  ADD COLUMN client_tel_norm VARCHAR(20) NULL AFTER client_telephone,
  ADD INDEX idx_client_tel (client_tel_norm);

ALTER TABLE commande_lignes
  ADD COLUMN produit_couleur_id INT UNSIGNED NULL AFTER produit_id,
  ADD COLUMN taille_id          INT UNSIGNED NULL AFTER produit_couleur_id;

-- 2. Stock réel (facultatif, article par article)
ALTER TABLE produits ADD COLUMN gestion_stock TINYINT(1) NOT NULL DEFAULT 0 AFTER statut_stock;

-- une ligne par combinaison couleur × taille (0 = sans couleur / sans taille)
CREATE TABLE IF NOT EXISTS produit_stocks (
  produit_id   INT UNSIGNED NOT NULL,
  couleur_cle  INT UNSIGNED NOT NULL DEFAULT 0,
  taille_cle   INT UNSIGNED NOT NULL DEFAULT 0,
  quantite     INT NOT NULL DEFAULT 0,
  PRIMARY KEY (produit_id, couleur_cle, taille_cle),
  FOREIGN KEY (produit_id) REFERENCES produits(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. « Prévenez-moi du retour en stock »
CREATE TABLE IF NOT EXISTS alertes_stock (
  id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  produit_id         INT UNSIGNED NOT NULL,
  produit_couleur_id INT UNSIGNED NULL,
  taille_id          INT UNSIGNED NULL,
  couleur            VARCHAR(60) NULL,
  taille             VARCHAR(30) NULL,
  nom                VARCHAR(100) NULL,
  telephone          VARCHAR(20) NOT NULL,
  created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  prevenu_le         DATETIME NULL,
  INDEX idx_produit (produit_id, prevenu_le),
  FOREIGN KEY (produit_id) REFERENCES produits(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Ventes flash : compte à rebours sur une bannière
ALTER TABLE bannieres ADD COLUMN compte_rebours TINYINT(1) NOT NULL DEFAULT 0 AFTER date_fin;

-- 5. Paramètres
INSERT IGNORE INTO parametres (cle, valeur, type, groupe, libelle) VALUES
('stock_seuil_limite',    '2',   'nombre',  'catalogue', 'Stock réel : afficher « stock limité » à partir de combien de pièces restantes'),
('alerte_stock_actif',    '1',   'booleen', 'catalogue', 'Proposer « Prévenez-moi du retour en stock » sur les articles en rupture'),
('flash_heures',          '72',  'nombre',  'catalogue', 'Ventes flash : afficher le compte à rebours quand un solde se termine dans moins de (heures)'),
('telephone_obligatoire', '1',   'booleen', 'commande',  'Numéro WhatsApp du client obligatoire au moment de commander'),
('pwa_actif',             '1',   'booleen', 'appli',     'Proposer d''installer le site comme une application sur le téléphone'),
('pwa_nom_court',         'Élégance', 'texte',  'appli',     'Nom sous l''icône sur l''écran d''accueil (12 caractères max.)'),
('pwa_couleur',           '#111111', 'couleur', 'appli', 'Couleur de la barre du téléphone quand l''application est ouverte'),
('backup_email_actif',    '0',   'booleen', 'sauvegarde', 'Envoyer une sauvegarde par e-mail chaque mois'),
('backup_email_adresse',  '',    'texte',   'sauvegarde', 'Adresse qui reçoit la sauvegarde mensuelle'),
('backup_email_jour',     '1',   'nombre',  'sauvegarde', 'Jour du mois de l''envoi (1 à 28)'),
('backup_email_type',     'complete', 'texte', 'sauvegarde', 'Contenu : complete ou base'),
('backup_email_dernier',  '',    'texte',   'sauvegarde', 'Dernier envoi mensuel (rempli automatiquement)');

-- 6. Nouvelle permission attribuable aux employés
INSERT IGNORE INTO permissions (code, libelle, groupe) VALUES
('clients.voir', 'Voir le fichier clients et l''exporter', 'Commandes');
