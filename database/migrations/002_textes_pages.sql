-- Textes de départ des pages (uniquement si elles sont encore vides)
UPDATE pages SET contenu = '## Bienvenue chez nous

Nous sommes une boutique de mode basée à Douala : vêtements pour femme, homme et enfant, chaussures et accessoires.

Notre promesse : des pièces choisies avec soin, des conseils personnalisés et une commande simple, directement sur WhatsApp.

## Nous rendre visite

Retrouvez notre adresse et nos horaires en bas de chaque page. Vous pouvez venir essayer et payer sur place.' WHERE slug = 'a-propos' AND (contenu IS NULL OR contenu = '');

UPDATE pages SET contenu = '## Livraison à Douala

Nous livrons partout à Douala, à domicile ou au bureau. La livraison est payante : le montant s''affiche dans votre panier, ou vous est confirmé sur WhatsApp.

Paiement possible en espèces, par MTN Mobile Money ou par Orange Money à la livraison.

## Expédition dans les autres villes

Nous expédions dans tout le Cameroun via les agences de voyage. L''expédition est payante et se règle par MTN Mobile Money ou Orange Money avant l''envoi.

## Retrait en boutique

Vous pouvez aussi passer récupérer votre commande et payer directement en boutique.' WHERE slug = 'livraison' AND (contenu IS NULL OR contenu = '');

UPDATE pages SET contenu = '## Commander en 4 étapes

- **Choisissez** vos articles, la couleur et la taille, puis touchez « Ajouter au panier ».
- **Ouvrez votre panier** et indiquez si vous venez en boutique, souhaitez être livré(e) à Douala ou expédié(e) dans une autre ville.
- **Choisissez le paiement** : en boutique, espèces à la livraison, MTN Mobile Money ou Orange Money.
- **Envoyez sur WhatsApp** : votre commande arrive toute prête chez nous. Nous vous répondons rapidement pour confirmer.

## Une question ?

Écrivez-nous sur WhatsApp : nous vous conseillons sur les tailles, les couleurs et la disponibilité.' WHERE slug = 'comment-commander' AND (contenu IS NULL OR contenu = '');
