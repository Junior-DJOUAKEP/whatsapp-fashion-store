-- Page À propos en sections, galerie, lien « Aide » dans le menu, mot de passe provisoire à changer

ALTER TABLE menu_liens MODIFY type ENUM('accueil','catalogue','nouveautes','promos','boutiques','page','categorie','url','aide') NOT NULL;
INSERT INTO menu_liens (libelle, type, ordre)
SELECT 'Aide', 'aide', (SELECT COALESCE(MAX(m.ordre), 0) + 10 FROM menu_liens m) FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM menu_liens WHERE type = 'aide');

ALTER TABLE admins ADD COLUMN doit_changer_mdp TINYINT(1) NOT NULL DEFAULT 0 AFTER actif;

CREATE TABLE IF NOT EXISTS galerie_photos (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  fichier    VARCHAR(255) NOT NULL,
  miniature  VARCHAR(255) NOT NULL,
  legende    VARCHAR(150) NULL,
  ordre      INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO parametres (cle, valeur, type, groupe, libelle) VALUES
('apropos_hero_actif',      '1', 'booleen', 'apropos', 'Bandeau d''ouverture'),
('apropos_hero_titre',      'L''élégance au quotidien, depuis Douala', 'texte', 'apropos', 'Titre'),
('apropos_hero_texte',      'Depuis 5 ans, nous habillons femmes, hommes et enfants avec des pièces choisies avec soin.', 'texte_long', 'apropos', 'Phrase d''accroche'),
('apropos_hero_image',      '', 'image', 'apropos', 'Photo de fond'),

('apropos_histoire_actif',  '1', 'booleen', 'apropos', 'Notre histoire'),
('apropos_histoire_titre',  'Notre histoire', 'texte', 'apropos', 'Titre'),
('apropos_histoire_texte',  'Tout a commencé il y a 5 ans, avec une passion : rendre la mode belle et accessible à Douala.

D''abord quelques pièces soigneusement sélectionnées, puis une boutique, et aujourd''hui des clientes fidèles dans toute la ville et partout au Cameroun.

Chaque article est choisi pour sa qualité, son style et son confort. Notre plus grande fierté : vous voir repartir avec le sourire et la tenue parfaite.', 'texte_long', 'apropos', 'Texte (une ligne vide = nouveau paragraphe)'),
('apropos_histoire_image',  '', 'image', 'apropos', 'Photo'),

('apropos_citation_actif',  '1', 'booleen', 'apropos', 'Citation'),
('apropos_citation_texte',  'Être élégante, ce n''est pas se faire remarquer, c''est se sentir bien dans ce que l''on porte.', 'texte_long', 'apropos', 'Citation'),
('apropos_citation_auteur', 'Maison Élégance', 'texte', 'apropos', 'Signature'),

('apropos_valeurs_actif',   '1', 'booleen', 'apropos', 'Nos valeurs'),
('apropos_valeurs_titre',   'Ce qui nous engage', 'texte', 'apropos', 'Titre'),
('apropos_valeurs',         '[{"icone":"etoile","titre":"Qualité choisie","texte":"Chaque pièce est sélectionnée pour sa finition et son confort."},{"icone":"coeur","titre":"Conseils personnalisés","texte":"Tailles, couleurs, styles : nous vous guidons, en boutique comme sur WhatsApp."},{"icone":"etiquette","titre":"Prix justes","texte":"Le style ne doit pas être un luxe : des prix honnêtes et des soldes régulières."},{"icone":"main","titre":"Proximité","texte":"Livraison à Douala, expédition au Cameroun et une équipe à votre écoute."}]', 'texte_long', 'apropos', 'Valeurs'),

('apropos_chiffres_actif',  '1', 'booleen', 'apropos', 'Quelques chiffres'),
('apropos_chiffres',        '[{"valeur":"5","suffixe":" ans","libelle":"d''expérience"},{"valeur":"","suffixe":"","libelle":"clientes satisfaites"},{"valeur":"","suffixe":"","libelle":"articles en boutique"},{"valeur":"","suffixe":"","libelle":"villes livrées"}]', 'texte_long', 'apropos', 'Chiffres'),

('apropos_galerie_actif',   '1', 'booleen', 'apropos', 'Galerie'),
('apropos_galerie_titre',   'En images', 'texte', 'apropos', 'Titre'),

('apropos_reseaux_actif',   '1', 'booleen', 'apropos', 'Suivez-nous'),
('apropos_reseaux_titre',   'Suivez nos nouveautés', 'texte', 'apropos', 'Titre'),
('apropos_reseaux_texte',   'Arrivages, tenues du jour et promos en avant-première : rejoignez-nous sur les réseaux.', 'texte_long', 'apropos', 'Texte'),

('apropos_cta_actif',       '1', 'booleen', 'apropos', 'Appel final'),
('apropos_cta_titre',       'Venez nous rendre visite', 'texte', 'apropos', 'Titre'),
('apropos_cta_texte',       'Essayez, touchez, laissez-vous conseiller : nous serons ravis de vous accueillir.', 'texte_long', 'apropos', 'Texte');

-- « Comment commander » : les étapes sont désormais illustrées automatiquement ; le texte de départ devient « Bon à savoir »
UPDATE pages SET contenu = '## Bon à savoir

- **Votre taille** : en cas de doute, écrivez-nous sur WhatsApp avant de commander, nous vous conseillons.
- **Plusieurs articles** : ajoutez-les tous au panier, ils partent dans un seul message.
- **Confirmation** : nous vous répondons sur WhatsApp pour confirmer la disponibilité, les frais et l''heure de livraison.
- **Pas de compte à créer** : votre panier et vos favoris restent enregistrés sur votre téléphone.'
WHERE slug = 'comment-commander' AND contenu LIKE '## Commander en 4 étapes%';
UPDATE pages SET titre = 'Livraison et paiement' WHERE slug = 'livraison' AND titre = 'Livraison et expédition';

-- « Livraison et paiement » : zones, tarifs et paiements sont désormais affichés automatiquement ; le texte de départ devient « Bon à savoir »
UPDATE pages SET contenu = '## Bon à savoir

- **Délais** : à Douala, livraison généralement sous 24 à 48 h après confirmation sur WhatsApp. Pour les autres villes, comptez le délai de l''agence de voyage.
- **Frais** : quand ils sont indiqués « à confirmer », nous vous les précisons sur WhatsApp avant tout envoi.
- **Expédition** : le paiement (MTN Mobile Money ou Orange Money) se fait avant le départ du colis ; vous recevez ensuite les références de l''envoi.
- **Retrait en boutique** : gratuit. Pensez à indiquer votre nom pour que nous préparions votre commande.'
WHERE slug = 'livraison' AND contenu LIKE '## Livraison à Douala%';
