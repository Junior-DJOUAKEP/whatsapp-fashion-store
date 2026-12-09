<?php
declare(strict_types=1);

/** Connexion PDO unique pour toute la requête. */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        try {
            $pdo = new PDO(
                'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4',
                DB_USER,
                DB_PASS,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]
            );
            $pdo->exec("SET time_zone = '+01:00'");
        } catch (PDOException $e) {
            error_log('Connexion BDD impossible : ' . $e->getMessage());
            http_response_code(500);
            exit('<!doctype html><meta charset="utf-8"><p style="font-family:sans-serif;padding:40px">'
               . 'Le site est momentanément indisponible. Réessayez dans quelques minutes.</p>');
        }
    }
    return $pdo;
}

/** Raccourci : requête préparée + exécution. */
function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}
