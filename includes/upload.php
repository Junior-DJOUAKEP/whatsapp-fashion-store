<?php
declare(strict_types=1);

const UPLOAD_MAX_BYTES = 12 * 1024 * 1024;   // 12 Mo par photo

/** Transforme $_FILES['x'] (simple ou multiple, éventuellement imbriqué) en liste plate de fichiers. */
function uploaded_files(?array $f): array
{
    if (!$f || !isset($f['name'])) return [];
    if (!is_array($f['name'])) {
        return ($f['error'] === UPLOAD_ERR_NO_FILE) ? [] : [$f];
    }
    $out = [];
    foreach ($f['name'] as $i => $name) {
        $sub = [
            'name' => $name, 'type' => $f['type'][$i], 'tmp_name' => $f['tmp_name'][$i],
            'error' => $f['error'][$i], 'size' => $f['size'][$i],
        ];
        $out = array_merge($out, uploaded_files($sub));
    }
    return $out;
}

/** Message lisible pour un code d'erreur d'upload PHP. */
function upload_error_message(int $code): string
{
    return match ($code) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'fichier trop lourd pour le serveur',
        UPLOAD_ERR_PARTIAL   => 'envoi interrompu, réessayez',
        UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE => 'le serveur ne peut pas enregistrer le fichier',
        default => 'erreur d\'envoi',
    };
}

/**
 * Enregistre une image redimensionnée (et sa miniature).
 * Options : big (px), thumb (px, 0 = pas de miniature), keep_png (garde PNG transparent, pour les logos).
 * Retourne ['fichier' => ..., 'miniature' => ...] ou une chaîne d'erreur.
 */
function save_image(array $file, string $subdir, array $opt = []): array|string
{
    $big   = $opt['big']   ?? 1400;
    $thumb = $opt['thumb'] ?? 520;
    $keepPng = $opt['keep_png'] ?? false;
    $label = $file['name'] ?? 'image';

    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) return "$label : " . upload_error_message((int)$file['error']);
    if ($file['size'] > UPLOAD_MAX_BYTES) return "$label : photo trop lourde (12 Mo maximum)";
    if (!is_uploaded_file($file['tmp_name']) && empty($opt['local'])) return "$label : envoi invalide";

    $info = @getimagesize($file['tmp_name']);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) {
        return "$label : format non accepté (JPG, PNG, WEBP ou GIF uniquement)";
    }
    @ini_set('memory_limit', '512M');

    $src = match ($info[2]) {
        IMAGETYPE_JPEG => @imagecreatefromjpeg($file['tmp_name']),
        IMAGETYPE_PNG  => @imagecreatefrompng($file['tmp_name']),
        IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($file['tmp_name']) : false,
        IMAGETYPE_GIF  => @imagecreatefromgif($file['tmp_name']),
    };
    if (!$src) return "$label : image illisible";

    // Photos de téléphone : remettre à l'endroit selon l'EXIF
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $exif = @exif_read_data($file['tmp_name']);
        $angle = match ((int)($exif['Orientation'] ?? 1)) { 3 => 180, 6 => -90, 8 => 90, default => 0 };
        if ($angle) { $r = imagerotate($src, $angle, 0); if ($r) { imagedestroy($src); $src = $r; } }
    }

    $png  = $keepPng && $info[2] === IMAGETYPE_PNG;
    $webp = !$png && function_exists('imagewebp');
    $ext  = $png ? 'png' : ($webp ? 'webp' : 'jpg');

    $relDir = 'uploads/' . trim($subdir, '/') . '/' . date('Y/m');
    $absDir = ROOT_PATH . '/' . $relDir;
    if (!is_dir($absDir) && !@mkdir($absDir, 0755, true)) { imagedestroy($src); return 'Dossier uploads non inscriptible'; }

    $name = bin2hex(random_bytes(8));
    $out = ['fichier' => null, 'miniature' => null];
    foreach (['fichier' => $big, 'miniature' => $thumb] as $key => $max) {
        if ($max <= 0) continue;
        $img = resize_image($src, $max, $png);
        $rel = "$relDir/$name" . ($key === 'miniature' ? '-m' : '') . ".$ext";
        $ok = $png ? imagepng($img, ROOT_PATH . "/$rel", 7)
            : ($webp ? imagewebp($img, ROOT_PATH . "/$rel", 82) : imagejpeg($img, ROOT_PATH . "/$rel", 85));
        if ($img !== $src) imagedestroy($img);
        if (!$ok) { imagedestroy($src); return "$label : enregistrement impossible"; }
        $out[$key] = $rel;
    }
    imagedestroy($src);
    $out['miniature'] ??= $out['fichier'];
    return $out;
}

function resize_image(GdImage $src, int $max, bool $alpha): GdImage
{
    $w = imagesx($src); $h = imagesy($src);
    $ratio = min(1, $max / max($w, $h));
    if ($ratio >= 1 && !$alpha) {
        // pas d'agrandissement ; on aplatit quand même la transparence sur blanc
        $dst = imagecreatetruecolor($w, $h);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopy($dst, $src, 0, 0, 0, 0, $w, $h);
        return $dst;
    }
    $nw = max(1, (int)round($w * $ratio)); $nh = max(1, (int)round($h * $ratio));
    $dst = imagecreatetruecolor($nw, $nh);
    if ($alpha) {
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
    } else {
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
    }
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    return $dst;
}

/** Le formulaire a dépassé post_max_size : PHP vide alors $_POST et $_FILES sans prévenir. */
function post_too_large(): bool
{
    return $_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && empty($_FILES)
        && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
}

function upload_limits_text(): string
{
    return 'Taille maximale par envoi sur ce serveur : ' . ini_get('post_max_size') . ' (fichier : ' . ini_get('upload_max_filesize') . ').';
}
