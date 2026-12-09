<?php
/** Icône de l'application (écran d'accueil) générée à partir du logo badge, mise en cache. */
require __DIR__ . '/includes/init.php';

$taille = in_array((int)($_GET['s'] ?? 192), [180, 192, 512], true) ? (int)$_GET['s'] : 192;
$logo = ROOT_PATH . '/' . ltrim((string)setting('logo_badge', ''), '/');
$cache = ROOT_PATH . '/uploads/site/pwa-' . $taille . '-' . substr(md5($logo . (is_file($logo) ? filemtime($logo) : 0)), 0, 8) . '.png';

if (!is_file($cache)) {
    $ok = false;
    if (function_exists('imagecreatetruecolor') && is_file($logo) && ($info = @getimagesize($logo))) {
        $src = match ($info[2]) {
            IMAGETYPE_PNG  => @imagecreatefrompng($logo),
            IMAGETYPE_JPEG => @imagecreatefromjpeg($logo),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($logo) : false,
            default        => false,
        };
        if ($src) {
            $img = imagecreatetruecolor($taille, $taille);
            imagefill($img, 0, 0, imagecolorallocate($img, 0, 0, 0));
            $zone = (int)round($taille * 0.82);               // marge de sécurité (icônes rondes Android)
            $r = min($zone / imagesx($src), $zone / imagesy($src));
            $w = (int)round(imagesx($src) * $r); $h = (int)round(imagesy($src) * $r);
            imagealphablending($img, true);
            imagecopyresampled($img, $src, (int)(($taille - $w) / 2), (int)(($taille - $h) / 2), 0, 0, $w, $h, imagesx($src), imagesy($src));
            foreach (glob(ROOT_PATH . '/uploads/site/pwa-' . $taille . '-*.png') ?: [] as $old) @unlink($old);
            $ok = imagepng($img, $cache, 6);
        }
    }
    if (!$ok) { header('Location: ' . url('assets/img/sans-photo.svg')); exit; }
}
header('Content-Type: image/png');
header('Cache-Control: public, max-age=604800');
readfile($cache);
