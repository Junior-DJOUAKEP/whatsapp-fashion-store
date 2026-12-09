<?php
declare(strict_types=1);

// ------------------------------------------------------------------ crédits du développeur
const DEV_NOM = 'Ing. DJOUAKEP DIEKEP Junior';
const DEV_WHATSAPP = '237680032438';
const DEV_WHATSAPP_AFFICHE = '+237 680 03 24 38';

// ------------------------------------------------------------------ affichage
function h($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = ''): string
{
    return rtrim(BASE_URL, '/') . '/' . ltrim($path, '/');
}

function admin_url(string $path = ''): string
{
    return url('espace-pro/' . ltrim($path, '/'));
}

/** URL d'un fichier statique avec version (évite le cache après modification). */
function asset(string $path): string
{
    $file = ROOT_PATH . '/' . ltrim($path, '/');
    $v = is_file($file) ? filemtime($file) : 0;
    return url($path) . ($v ? '?v=' . $v : '');
}

function format_prix(?int $montant): string
{
    return $montant === null ? '—' : number_format($montant, 0, ',', ' ') . ' FCFA';
}

function redirect(string $to): never
{
    header('Location: ' . $to);
    exit;
}

// ------------------------------------------------------------------ messages flash
function flash(string $type, string $message): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
}

function flashes(): array
{
    $f = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $f;
}

// ------------------------------------------------------------------ CSRF
function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . h(csrf_token()) . '">';
}

function csrf_check(): void
{
    $sent = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(419);
        exit('<!doctype html><meta charset="utf-8"><p style="font-family:sans-serif;padding:40px">'
           . 'La page a expiré. <a href="javascript:history.back()">Revenez en arrière</a> et réessayez.</p>');
    }
}

// ------------------------------------------------------------------ paramètres du site
function settings(bool $reload = false): array
{
    static $cache = null;
    if ($cache === null || $reload) {
        $cache = [];
        foreach (q('SELECT cle, valeur FROM parametres')->fetchAll() as $r) {
            $cache[$r['cle']] = $r['valeur'];
        }
    }
    return $cache;
}

function setting(string $key, ?string $default = null): ?string
{
    $s = settings();
    return array_key_exists($key, $s) && $s[$key] !== null && $s[$key] !== '' ? $s[$key] : $default;
}

function setting_int(string $key, int $default): int
{
    $v = setting($key);
    return is_numeric($v) ? (int)$v : $default;
}

/** Écrit un paramètre (crée la clé si elle n'existe pas : usage interne). */
function setting_set(string $key, ?string $value, string $groupe = 'interne', string $libelle = ''): void
{
    q('INSERT INTO parametres (cle, valeur, groupe, libelle) VALUES (?, ?, ?, ?)
       ON DUPLICATE KEY UPDATE valeur = VALUES(valeur)', [$key, $value, $groupe, $libelle ?: $key]);
    settings(true);
}

// ------------------------------------------------------------------ divers
function client_ip(): string
{
    return substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45);
}

function slugify(string $text): string
{
    $text = trim($text);
    if (function_exists('transliterator_transliterate')) {
        $text = transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $text);
    } else {
        $text = strtolower(strtr($text, [
            'à'=>'a','â'=>'a','ä'=>'a','á'=>'a','ç'=>'c','é'=>'e','è'=>'e','ê'=>'e','ë'=>'e','î'=>'i','ï'=>'i','í'=>'i',
            'ô'=>'o','ö'=>'o','ó'=>'o','ù'=>'u','û'=>'u','ü'=>'u','ú'=>'u','ÿ'=>'y','ñ'=>'n','œ'=>'oe','æ'=>'ae',
            'À'=>'a','Â'=>'a','Ç'=>'c','É'=>'e','È'=>'e','Ê'=>'e','Î'=>'i','Ô'=>'o','Ù'=>'u','Û'=>'u',
        ]));
    }
    $text = preg_replace('/[^a-z0-9]+/', '-', $text);
    return trim($text, '-') ?: 'element';
}

/** Trace une action dans le journal d'activité. */
function journal(string $action, string $entite, ?int $entiteId = null, $details = null): void
{
    $admin = current_admin();
    q('INSERT INTO journal_activite (admin_id, action, entite, entite_id, details, ip) VALUES (?, ?, ?, ?, ?, ?)', [
        $admin['id'] ?? null,
        $action,
        $entite,
        $entiteId,
        $details === null ? null : (is_string($details) ? $details : json_encode($details, JSON_UNESCAPED_UNICODE)),
        client_ip(),
    ]);
}

/** Découpe un fichier SQL en requêtes (chaînes '...' et commentaires -- gérés). */
function split_sql(string $sql): array
{
    $out = []; $buf = ''; $inStr = false; $len = strlen($sql);
    for ($i = 0; $i < $len; $i++) {
        $c = $sql[$i];
        if (!$inStr && $c === '-' && ($sql[$i + 1] ?? '') === '-') {
            $nl = strpos($sql, "\n", $i);
            $i = $nl === false ? $len : $nl;
            $buf .= "\n";
            continue;
        }
        if ($inStr && $c === '\\') { $buf .= $c . ($sql[$i + 1] ?? ''); $i++; continue; }   // \' \\ \n…
        if ($c === "'") {
            if ($inStr && ($sql[$i + 1] ?? '') === "'") { $buf .= "''"; $i++; continue; }
            $inStr = !$inStr;
        }
        if ($c === ';' && !$inStr) {
            if (trim($buf) !== '') $out[] = trim($buf);
            $buf = '';
            continue;
        }
        $buf .= $c;
    }
    if (trim($buf) !== '') $out[] = trim($buf);
    return $out;
}

/**
 * Envoi d'e-mail HTML via mail() (fonctionne sur cPanel).
 * En local (APP_ENV ≠ production) le message est écrit dans includes/logs/mails.log.
 */
function send_mail(string $to, string $subject, string $html): bool
{
    $host = parse_url(BASE_URL, PHP_URL_HOST) ?: 'localhost';
    $from = 'no-reply@' . preg_replace('/^www\./', '', $host);
    $name = setting('nom_boutique', 'Boutique');

    if (APP_ENV !== 'production') {
        @mkdir(INC_PATH . '/logs', 0750, true);
        file_put_contents(INC_PATH . '/logs/mails.log',
            "=== " . date('Y-m-d H:i:s') . " → $to\nSujet : $subject\n" . strip_tags(str_replace(['<br>', '</p>'], "\n", $html)) . "\n\n",
            FILE_APPEND | LOCK_EX);
        return true;
    }

    $headers = [
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=UTF-8',
        'From: =?UTF-8?B?' . base64_encode($name) . "?= <$from>",
        'X-Mailer: PHP',
    ];
    return mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $html, implode("\r\n", $headers), '-f' . $from);
}

/**
 * Mise en forme simple des pages (titres ##, listes -, **gras**, [lien](url)).
 * Tout est échappé : aucun HTML saisi n'est exécuté.
 */
function render_simple(?string $txt): string
{
    $txt = trim(str_replace("\r\n", "\n", (string)$txt));
    if ($txt === '') return '';
    $inline = function (string $s): string {
        $s = h($s);
        $s = preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $s);
        return preg_replace_callback('/\[([^\]]+)\]\(((?:https?:\/\/|\/|mailto:|tel:)[^)\s]+)\)/u',
            fn($m) => '<a href="' . $m[2] . '" rel="noopener">' . $m[1] . '</a>', $s);
    };
    $out = '';
    foreach (preg_split('/\n\s*\n/', $txt) as $block) {
        $lines = array_values(array_filter(array_map('rtrim', explode("\n", $block)), fn($l) => $l !== ''));
        if (!$lines) continue;
        if (count($lines) === 1 && preg_match('/^(#{2,3})\s+(.+)$/u', $lines[0], $m)) {
            $tag = strlen($m[1]) === 2 ? 'h2' : 'h3';
            $out .= "<$tag>" . $inline($m[2]) . "</$tag>\n"; continue;
        }
        if (count(array_filter($lines, fn($l) => preg_match('/^\s*[-•*]\s+/u', $l))) === count($lines)) {
            $out .= "<ul>\n";
            foreach ($lines as $l) $out .= '<li>' . $inline(preg_replace('/^\s*[-•*]\s+/u', '', $l)) . "</li>\n";
            $out .= "</ul>\n"; continue;
        }
        $html = [];
        foreach ($lines as $l) {
            if (preg_match('/^(#{2,3})\s+(.+)$/u', $l, $m)) { $out .= ($html ? '<p>' . implode('<br>', $html) . "</p>\n" : ''); $html = []; $t = strlen($m[1]) === 2 ? 'h2' : 'h3'; $out .= "<$t>" . $inline($m[2]) . "</$t>\n"; continue; }
            $html[] = $inline($l);
        }
        if ($html) $out .= '<p>' . implode('<br>', $html) . "</p>\n";
    }
    return $out;
}
