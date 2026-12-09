<?php
/**
 * Menu de l'espace pro.
 * perm : permission requise (null = tout admin connecté, 'super' = super admin uniquement)
 */
return [
    ['titre' => 'Général', 'items' => [
        ['label' => 'Tableau de bord', 'href' => 'index.php', 'icon' => 'grid', 'perm' => null, 'pret' => true],
    ]],
    ['titre' => 'Catalogue', 'items' => [
        ['label' => 'Articles',    'href' => 'articles.php',   'icon' => 'tag',    'perm' => 'produits.voir',       'pret' => true, 'also' => ['article-edit.php']],
        ['label' => 'Catégories',  'href' => 'categories.php', 'icon' => 'folder', 'perm' => 'categories.gerer',    'pret' => true, 'also' => ['categorie-edit.php']],
        ['label' => 'Corbeille',   'href' => 'corbeille.php',  'icon' => 'trash',  'perm' => 'corbeille.restaurer', 'pret' => true],
    ]],
    ['titre' => 'Ventes', 'items' => [
        ['label' => 'Demandes de commande', 'href' => 'commandes.php', 'icon' => 'bag', 'perm' => 'commandes.voir', 'pret' => true, 'also' => ['commande.php']],
        ['label' => 'Fichier clients', 'href' => 'clients.php', 'icon' => 'users', 'perm' => 'clients.voir', 'pret' => true, 'also' => ['client.php']],
        ['label' => 'Alertes retour en stock', 'href' => 'alertes-stock.php', 'icon' => 'bell', 'perm' => 'produits.gerer', 'pret' => true],
    ]],
    ['titre' => 'Site', 'items' => [
        ['label' => 'Bannières',  'href' => 'bannieres.php',  'icon' => 'image', 'perm' => 'bannieres.gerer', 'pret' => true, 'also' => ['banniere-edit.php']],
        ['label' => 'Pages',      'href' => 'pages.php',      'icon' => 'file',  'perm' => 'pages.gerer',     'pret' => true, 'also' => ['page-edit.php', 'apropos.php']],
        ['label' => 'Recherches populaires', 'href' => 'recherches.php', 'icon' => 'search', 'perm' => 'pages.gerer', 'pret' => true],
        ['label' => 'Menu du site', 'href' => 'menu-site.php', 'icon' => 'list', 'perm' => 'super', 'pret' => true],
        ['label' => 'Points de vente', 'href' => 'boutiques.php', 'icon' => 'pin', 'perm' => 'super', 'pret' => true, 'also' => ['boutique-edit.php']],
        ['label' => 'Livraison et paiement', 'href' => 'livraison.php', 'icon' => 'truck', 'perm' => 'super', 'pret' => true],
        ['label' => 'Couleurs',   'href' => 'couleurs.php',   'icon' => 'palette', 'perm' => 'super', 'pret' => true],
        ['label' => 'Paramètres', 'href' => 'parametres.php', 'icon' => 'gear',  'perm' => 'super', 'pret' => true],
    ]],
    ['titre' => 'Administration', 'items' => [
        ['label' => 'Comptes employés',    'href' => 'comptes.php',    'icon' => 'users',   'perm' => 'super', 'pret' => true, 'also' => ['compte-edit.php']],
        ['label' => 'Journal d\'activité', 'href' => 'journal.php',    'icon' => 'list',    'perm' => 'super', 'pret' => true],
        ['label' => 'Sauvegarde et restauration', 'href' => 'sauvegarde.php', 'icon' => 'download','perm' => 'super', 'pret' => true],
    ]],
];
