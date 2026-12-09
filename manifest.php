<?php
/** Manifeste de l'application web (installation sur l'écran d'accueil). */
require __DIR__ . '/includes/init.php';
header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: public, max-age=3600');
$base = rtrim(parse_url(url(), PHP_URL_PATH) ?: '/', '/') . '/';
$nom = (string)setting('nom_boutique', 'Boutique');
echo json_encode([
    'name'             => $nom,
    'short_name'       => mb_substr((string)(setting('pwa_nom_court') ?: $nom), 0, 12),
    'description'      => (string)(setting('meta_description') ?: $nom),
    'lang'             => 'fr',
    'start_url'        => $base . '?source=appli',
    'scope'            => $base,
    'display'          => 'standalone',
    'orientation'      => 'portrait',
    'background_color' => '#FFFFFF',
    'theme_color'      => (string)(setting('pwa_couleur') ?: '#111111'),
    'icons'            => [
        ['src' => url('pwa-icon.php?s=192'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => url('pwa-icon.php?s=512'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => url('pwa-icon.php?s=512'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
    ],
    'shortcuts'        => [
        ['name' => 'Nouveautés', 'url' => $base . 'catalogue.php?vue=nouveautes'],
        ['name' => 'Promos',     'url' => $base . 'catalogue.php?vue=promos'],
        ['name' => 'Mon panier', 'url' => $base . 'panier.php'],
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
