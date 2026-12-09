-- Paramètres ajoutés après la première version (sans effet s'ils existent déjà)
INSERT IGNORE INTO parametres (cle, valeur, type, groupe, libelle) VALUES
('email_contact',        '',        'texte',      'contact',   'E-mail de contact affiché sur le site (facultatif)'),
('couleur_promo',        '#D0021B', 'couleur',    'general',   'Couleur des prix soldés'),
('accueil_titre_nouveautes', 'Nouveautés', 'texte', 'accueil', 'Titre de la section Nouveautés (accueil)'),
('accueil_titre_promos', 'En solde', 'texte',     'accueil',   'Titre de la section Soldes (accueil)'),
('accueil_titre_selection', 'Notre sélection', 'texte', 'accueil', 'Titre de la section Mis en avant (accueil)'),
('accueil_nb_articles',  '8',       'nombre',     'accueil',   'Nombre d''articles par section sur l''accueil'),
('stock_limite_texte',   'Plus que quelques pièces', 'texte', 'catalogue', 'Texte affiché quand le stock est limité');
