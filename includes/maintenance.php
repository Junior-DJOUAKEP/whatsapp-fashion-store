<?php
declare(strict_types=1);

/**
 * Tâches automatiques, lancées au plus une fois par jour à l'ouverture de l'espace pro
 * (et par cron/quotidien.php si une tâche cron est configurée dans cPanel).
 */
function run_daily_tasks(bool $force = false): void
{
    $last = setting('derniere_tache_auto');
    if (!$force && $last && strtotime($last) > time() - 86400) return;
    setting_set('derniere_tache_auto', date('Y-m-d H:i:s'));

    try {
        run_migrations();
        purge_corbeille();
        require_once INC_PATH . '/backup.php';
        backup_auto();
        backup_email_mensuel();
        // nettoyage des traces techniques
        q('DELETE FROM tentatives_connexion WHERE created_at < NOW() - INTERVAL 90 DAY');
        q('DELETE FROM reinitialisations_mdp WHERE expire_le < NOW() - INTERVAL 1 DAY');
    } catch (Throwable $e) {
        error_log('Tâches automatiques : ' . $e->getMessage());
    }
}

/** Applique une seule fois chaque fichier de database/migrations/ (ordre alphabétique). */
function run_migrations(): int
{
    $dir = ROOT_PATH . '/database/migrations';
    $files = is_dir($dir) ? (glob($dir . '/*.sql') ?: []) : [];
    if (!$files) return 0;
    sort($files, SORT_STRING);
    // verrou : deux visiteurs simultanés n'appliquent pas deux fois la même mise à jour
    if (!(int)q("SELECT GET_LOCK('shop_migrations', 15)")->fetchColumn()) return 0;
    $count = 0;
    try {
        $done = q('SELECT fichier FROM migrations')->fetchAll(PDO::FETCH_COLUMN);
        foreach ($files as $file) {
            $name = basename($file, '.sql');
            if (in_array($name, $done, true)) continue;
            foreach (split_sql(file_get_contents($file)) as $sql) {
                db()->exec($sql);
            }
            q('INSERT INTO migrations (fichier) VALUES (?)', [$name]);
            error_log("Migration appliquée : $name");
            $count++;
        }
    } finally {
        q("SELECT RELEASE_LOCK('shop_migrations')");
    }
    if ($count) settings(true);
    return $count;
}

/** Vérification légère à chaque page : lance les mises à jour seulement s'il y a de nouveaux fichiers. */
function maybe_run_migrations(): void
{
    $files = glob(ROOT_PATH . '/database/migrations/*.sql') ?: [];
    if (!$files) return;
    try {
        $done = q('SELECT fichier FROM migrations')->fetchAll(PDO::FETCH_COLUMN);
        foreach ($files as $f) if (!in_array(basename($f, '.sql'), $done, true)) { run_migrations(); break; }
    } catch (Throwable $e) {
        error_log('Mise à jour de la base impossible : ' . $e->getMessage());
    }
}

/** Supprime définitivement ce qui est dans la corbeille depuis plus de N jours (photos comprises). */
function purge_corbeille(): array
{
    $jours = max(1, setting_int('corbeille_jours', 30));

    // 1. articles
    $ids = q('SELECT id FROM produits WHERE supprime_le IS NOT NULL AND supprime_le < NOW() - INTERVAL ? DAY', [$jours])
        ->fetchAll(PDO::FETCH_COLUMN);
    if ($ids) delete_produits_definitivement(array_map('intval', $ids), true);

    // 2. catégories (seulement si elles ne contiennent plus aucun article)
    $cats = q('SELECT c.id, c.image FROM categories c
               WHERE c.supprime_le IS NOT NULL AND c.supprime_le < NOW() - INTERVAL ? DAY
                 AND NOT EXISTS (SELECT 1 FROM produits p WHERE p.categorie_id = c.id)
                 AND NOT EXISTS (SELECT 1 FROM categories e WHERE e.parent_id = c.id AND e.supprime_le IS NULL)', [$jours])
        ->fetchAll();
    foreach ($cats as $c) {
        delete_upload($c['image']);
        q('DELETE FROM categories WHERE id = ?', [$c['id']]);
    }
    if ($ids || $cats) {
        q('INSERT INTO journal_activite (action, entite, details, ip) VALUES (?, ?, ?, ?)',
          ['purge_auto', 'corbeille', json_encode(['articles' => count($ids), 'categories' => count($cats)]), 'auto']);
    }
    return ['articles' => count($ids), 'categories' => count($cats)];
}

/** Suppression définitive d'articles + leurs fichiers photo. */
function delete_produits_definitivement(array $ids, bool $auto = false): int
{
    if (!$ids) return 0;
    $in = implode(',', array_fill(0, count($ids), '?'));
    foreach (q("SELECT fichier, miniature FROM produit_images WHERE produit_id IN ($in)", $ids)->fetchAll() as $img) {
        delete_upload($img['fichier']);
        delete_upload($img['miniature']);
    }
    return q("DELETE FROM produits WHERE id IN ($in)", $ids)->rowCount();   // cascade : couleurs, images, tailles
}

/** Efface un fichier uniquement s'il se trouve bien dans uploads/. */
function delete_upload(?string $relPath): void
{
    if (!$relPath) return;
    $base = realpath(ROOT_PATH . '/uploads');
    $file = realpath(ROOT_PATH . '/' . ltrim($relPath, '/'));
    if ($base && $file && str_starts_with($file, $base . DIRECTORY_SEPARATOR) && is_file($file)) {
        @unlink($file);
    }
}
