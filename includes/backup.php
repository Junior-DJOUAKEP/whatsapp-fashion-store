<?php
declare(strict_types=1);
/**
 * Sauvegardes et restaurations depuis l'espace pro.
 * Les copies sont stockées dans includes/backups/ (inaccessible depuis un navigateur).
 */

const BACKUP_DIR = INC_PATH . '/backups';
const BACKUP_KEEP_AUTO = 7;      // sauvegardes automatiques quotidiennes conservées
const BACKUP_KEEP_SECURITE = 5;  // copies faites avant une restauration

function backup_dir(): string
{
    if (!is_dir(BACKUP_DIR)) @mkdir(BACKUP_DIR, 0750, true);
    if (!is_file(BACKUP_DIR . '/.htaccess')) @file_put_contents(BACKUP_DIR . '/.htaccess', "Require all denied\n");
    return BACKUP_DIR;
}

/** Export SQL complet (structure + données) de la base du site. */
function backup_sql_dump(): string
{
    $pdo = db();
    $out = "-- Sauvegarde " . setting('nom_boutique', '') . " du " . date('d/m/Y H:i') . "\n"
         . "-- Restaurable depuis Espace pro › Sauvegarde, ou dans phpMyAdmin (onglet Importer).\n\n"
         . "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n\n";
    foreach ($pdo->query('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"')->fetchAll(PDO::FETCH_NUM) as [$table]) {
        $create = $pdo->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_NUM)[1];
        $out .= "DROP TABLE IF EXISTS `$table`;\n$create;\n\n";
        $st = $pdo->query("SELECT * FROM `$table`");
        $batch = [];
        while ($row = $st->fetch(PDO::FETCH_NUM)) {
            $batch[] = '(' . implode(',', array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), $row)) . ')';
            if (count($batch) >= 200) { $out .= "INSERT INTO `$table` VALUES\n" . implode(",\n", $batch) . ";\n"; $batch = []; }
        }
        if ($batch) $out .= "INSERT INTO `$table` VALUES\n" . implode(",\n", $batch) . ";\n";
        $out .= "\n";
    }
    return $out . "SET FOREIGN_KEY_CHECKS = 1;\n";
}

/**
 * Crée une sauvegarde sur le serveur.
 * $type : 'base' (sql seul) | 'complete' (sql + photos) ; $origine : manuelle | auto | securite
 * Retourne le nom du fichier créé.
 */
function backup_create(string $type = 'complete', string $origine = 'manuelle'): string
{
    @set_time_limit(300);
    @ini_set('memory_limit', '512M');
    $dir = backup_dir();
    $nom = date('Y-m-d_H-i-s') . "_{$origine}_{$type}";
    $sql = backup_sql_dump();

    if (class_exists('ZipArchive')) {
        $file = "$nom.zip";
        $zip = new ZipArchive();
        if ($zip->open("$dir/$file", ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Impossible de créer la sauvegarde (dossier includes/backups non inscriptible).');
        $zip->addFromString('base.sql', $sql);
        $zip->addFromString('infos.txt', "Sauvegarde " . setting('nom_boutique', '') . "\nDate : " . date('d/m/Y H:i') . "\nType : $type\nOrigine : $origine\n");
        if ($type === 'complete' && is_dir(ROOT_PATH . '/uploads')) {
            $base = ROOT_PATH . '/uploads';
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS)) as $f) {
                if ($f->isFile() && $f->getFilename() !== '.htaccess') {
                    $zip->addFile($f->getPathname(), 'uploads/' . str_replace('\\', '/', substr($f->getPathname(), strlen($base) + 1)));
                }
            }
        }
        $zip->close();
    } else {
        $file = "$nom.sql";
        file_put_contents("$dir/$file", $sql);
    }
    backup_cleanup();
    return $file;
}

/** Liste des sauvegardes présentes sur le serveur (plus récente en premier). */
function backup_list(): array
{
    $out = [];
    foreach (glob(backup_dir() . '/*.{zip,sql}', GLOB_BRACE) ?: [] as $f) {
        $n = basename($f);
        preg_match('/^(\d{4}-\d{2}-\d{2})_(\d{2})-(\d{2})-(\d{2})_(\w+?)_(\w+)\.(zip|sql)$/', $n, $m);
        $out[] = [
            'fichier' => $n,
            'date'    => $m ? strtotime("{$m[1]} {$m[2]}:{$m[3]}:{$m[4]}") : filemtime($f),
            'origine' => $m[5] ?? 'importee',
            'type'    => $m[6] ?? (str_ends_with($n, '.zip') ? 'complete' : 'base'),
            'taille'  => filesize($f),
        ];
    }
    usort($out, fn($a, $b) => $b['date'] <=> $a['date']);
    return $out;
}

/** Chemin sûr d'une sauvegarde à partir de son nom (refuse tout chemin détourné). */
function backup_path(string $name): ?string
{
    if (!preg_match('/^[\w.-]+\.(zip|sql)$/', $name)) return null;
    $p = backup_dir() . '/' . $name;
    return is_file($p) ? $p : null;
}

/** Garde seulement les N dernières sauvegardes automatiques et de sécurité. */
function backup_cleanup(): void
{
    foreach (['auto' => BACKUP_KEEP_AUTO, 'securite' => BACKUP_KEEP_SECURITE] as $orig => $keep) {
        $l = array_values(array_filter(backup_list(), fn($b) => $b['origine'] === $orig));
        foreach (array_slice($l, $keep) as $b) @unlink(backup_dir() . '/' . $b['fichier']);
    }
}

/** Sauvegarde automatique (base seule), lancée une fois par jour par les tâches automatiques. */
function backup_auto(): void
{
    $last = array_values(array_filter(backup_list(), fn($b) => $b['origine'] === 'auto'))[0]['date'] ?? 0;
    if ($last > time() - 20 * 3600) return;
    try { backup_create('base', 'auto'); } catch (Throwable $e) { error_log('Sauvegarde auto : ' . $e->getMessage()); }
}

/** Vérifie qu'un contenu SQL ressemble bien à une sauvegarde de ce site. */
function backup_sql_valide(string $sql): bool
{
    return stripos($sql, 'CREATE TABLE `produits`') !== false
        && stripos($sql, 'CREATE TABLE `admins`') !== false
        && stripos($sql, 'CREATE TABLE `parametres`') !== false;
}

/** Vérifie un fichier de sauvegarde sans rien modifier (lève une exception s'il n'est pas valable). */
function backup_verifier(string $path): void
{
    $isZip = @file_get_contents($path, false, null, 0, 2) === 'PK';
    if ($isZip) {
        if (!class_exists('ZipArchive')) throw new RuntimeException('L\'extension ZIP n\'est pas activée sur ce serveur.');
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) throw new RuntimeException('Fichier .zip illisible ou abîmé.');
        $sql = $zip->getFromName('base.sql');
        if ($sql === false) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $n = $zip->getNameIndex($i);
                if (!str_contains($n, '/') && str_ends_with(strtolower($n), '.sql')) { $sql = $zip->getFromIndex($i); break; }
            }
        }
        $zip->close();
    } else {
        $sql = @file_get_contents($path);
    }
    if (!is_string($sql) || !backup_sql_valide($sql)) throw new RuntimeException('Ce fichier n\'est pas une sauvegarde de ce site (tables du site introuvables).');
}

/**
 * Restaure depuis un fichier .sql ou .zip (sauvegarde de ce site).
 * $avecPhotos : remet aussi le dossier uploads/ contenu dans le zip.
 * Retourne un résumé ['requetes' => n, 'photos' => n].
 */
function backup_restore(string $path, bool $avecPhotos = true): array
{
    @set_time_limit(0);
    @ini_set('memory_limit', '512M');
    $isZip = strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'zip' || @file_get_contents($path, false, null, 0, 2) === 'PK';
    $photos = 0;
    $zip = null;

    if ($isZip) {
        if (!class_exists('ZipArchive')) throw new RuntimeException('L\'extension ZIP n\'est pas activée sur ce serveur.');
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) throw new RuntimeException('Fichier .zip illisible ou abîmé.');
        $sql = $zip->getFromName('base.sql');
        if ($sql === false) {   // ancienne sauvegarde : premier .sql trouvé à la racine
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $n = $zip->getNameIndex($i);
                if (!str_contains($n, '/') && str_ends_with(strtolower($n), '.sql')) { $sql = $zip->getFromIndex($i); break; }
            }
        }
        if ($sql === false || $sql === null) throw new RuntimeException('Ce .zip ne contient pas de sauvegarde de la base.');
    } else {
        $sql = file_get_contents($path);
    }
    if (!backup_sql_valide((string)$sql)) {
        $zip?->close();
        throw new RuntimeException('Ce fichier n\'est pas une sauvegarde de ce site (tables du site introuvables).');
    }

    // 1. base de données
    $requetes = split_sql((string)$sql);
    $pdo = db();
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($requetes as $q) $pdo->exec($q);
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

    // 2. photos (uniquement des images, uniquement dans uploads/)
    if ($zip && $avecPhotos) {
        $ok = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'ico', 'svg'];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $n = str_replace('\\', '/', (string)$zip->getNameIndex($i));
            if (!str_starts_with($n, 'uploads/') || str_ends_with($n, '/') || str_contains($n, '..')) continue;
            if (!in_array(strtolower(pathinfo($n, PATHINFO_EXTENSION)), $ok, true)) continue;
            $dest = ROOT_PATH . '/' . $n;
            if (!is_dir(dirname($dest))) @mkdir(dirname($dest), 0755, true);
            if (@file_put_contents($dest, $zip->getFromIndex($i)) !== false) $photos++;
        }
    }
    $zip?->close();
    settings(true);
    run_migrations();   // une sauvegarde ancienne reçoit les mises à jour de la base
    return ['requetes' => count($requetes), 'photos' => $photos];
}

// ------------------------------------------------------------------ v3.1 : sauvegarde mensuelle par e-mail
const BACKUP_EMAIL_MAX_OCTETS = 20 * 1024 * 1024;   // la plupart des messageries refusent au-delà de 20-25 Mo

/** Envoie un e-mail avec une pièce jointe (fonction mail() de l'hébergement). */
function mail_avec_piece_jointe(string $to, string $subject, string $html, string $path, string $nomFichier): bool
{
    $host = parse_url(BASE_URL, PHP_URL_HOST) ?: 'localhost';
    $from = 'no-reply@' . preg_replace('/^www\./', '', $host);
    $name = setting('nom_boutique', 'Boutique');

    if (APP_ENV !== 'production') {     // sur l'ordinateur (XAMPP) : pas de serveur d'e-mail, on note l'envoi
        @mkdir(INC_PATH . '/logs', 0750, true);
        file_put_contents(INC_PATH . '/logs/mails.log', "=== " . date('Y-m-d H:i:s') . " → $to\nSujet : $subject\nPièce jointe : $nomFichier (" . round(filesize($path) / 1048576, 2) . " Mo)\n"
            . strip_tags(str_replace(['<br>', '</p>'], "\n", $html)) . "\n\n", FILE_APPEND | LOCK_EX);
        return true;
    }
    $b = '=_shop_' . bin2hex(random_bytes(12));
    $headers = [
        'MIME-Version: 1.0',
        'From: =?UTF-8?B?' . base64_encode($name) . "?= <$from>",
        "Content-Type: multipart/mixed; boundary=\"$b\"",
    ];
    $body = "--$b\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html))
          . "--$b\r\nContent-Type: application/octet-stream; name=\"$nomFichier\"\r\nContent-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"$nomFichier\"\r\n\r\n"
          . chunk_split(base64_encode((string)file_get_contents($path))) . "--$b--\r\n";
    return mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, implode("\r\n", $headers), '-f' . $from);
}

/** Crée une sauvegarde et l'envoie à l'adresse configurée. Renvoie [ok, message]. */
function backup_email_envoyer(bool $essai = false): array
{
    $to = trim((string)setting('backup_email_adresse', ''));
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return [false, 'Adresse e-mail de réception invalide.'];
    @set_time_limit(300);
    $type = setting('backup_email_type', 'complete') === 'base' || !class_exists('ZipArchive') ? 'base' : 'complete';
    $note = '';
    $file = backup_create($type, 'mensuelle');
    $path = backup_dir() . '/' . $file;
    if ($type === 'complete' && filesize($path) > BACKUP_EMAIL_MAX_OCTETS) {
        $taille = round(filesize($path) / 1048576);
        @unlink($path);
        $file = backup_create('base', 'mensuelle');
        $path = backup_dir() . '/' . $file;
        $note = "<p><strong>Note :</strong> la sauvegarde complète (avec les photos, $taille Mo) est trop lourde pour un e-mail. Celle-ci contient la base de données (articles, commandes, clients, paramètres). Pour les photos, téléchargez une sauvegarde complète depuis l'espace pro.</p>";
    }
    $shop = setting('nom_boutique', 'Boutique');
    $nom = 'sauvegarde-' . slugify($shop) . '-' . date('Y-m-d') . '.' . pathinfo($file, PATHINFO_EXTENSION);
    $html = '<p>Bonjour,</p><p>Voici la sauvegarde ' . ($essai ? 'd\'essai' : 'mensuelle') . ' du site <strong>' . h($shop) . '</strong> du ' . date('d/m/Y à H:i') . '.</p>' . $note
          . '<p>Gardez cet e-mail : en cas de problème, ce fichier permet de tout remettre en place depuis l\'espace pro (<em>Sauvegarde et restauration › Restaurer depuis un fichier</em>).</p>'
          . '<p style="color:#888;font-size:12px">Envoi automatique — réglable dans l\'espace pro, Sauvegarde et restauration.</p>';
    $ok = mail_avec_piece_jointe($to, 'Sauvegarde ' . ($essai ? '(essai) ' : '') . $shop . ' — ' . date('m/Y'), $html, $path, $nom);
    $taille = round(filesize($path) / 1048576, 1);
    @unlink($path);                    // l'exemplaire est dans la boîte e-mail : on ne l'empile pas sur le serveur
    if (!$ok) return [false, 'L\'hébergement a refusé l\'envoi de l\'e-mail. Vérifiez auprès de votre hébergeur que la fonction mail() est active.'];
    if (!$essai) setting_set('backup_email_dernier', date('Y-m-d H:i:s'));
    journal('sauvegarde', 'email', null, ['destinataire' => $to, 'taille_mo' => $taille, 'essai' => $essai]);
    return [true, "Sauvegarde envoyée à $to ($taille Mo)." . ($note ? ' Base de données seule : la version complète dépasse 20 Mo.' : '')];
}

/** Appelée chaque jour : envoie la sauvegarde du mois si c'est le jour prévu (ou après, si le site n'a pas été ouvert ce jour-là). */
function backup_email_mensuel(): void
{
    if (setting('backup_email_actif') !== '1') return;
    $jour = max(1, min(28, setting_int('backup_email_jour', 1)));
    if ((int)date('j') < $jour) return;
    $dernier = (string)setting('backup_email_dernier', '');
    if ($dernier !== '' && substr($dernier, 0, 7) === date('Y-m')) return;
    [$ok, $msg] = backup_email_envoyer();
    if (!$ok) error_log('Sauvegarde mensuelle par e-mail : ' . $msg);
}
