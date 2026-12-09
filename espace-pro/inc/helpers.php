<?php
declare(strict_types=1);
require_once ROOT_PATH . '/includes/upload.php';
require_once ROOT_PATH . '/includes/catalogue.php';

/** Slug unique dans une table (ajoute -2, -3… si besoin). */
function unique_slug(string $table, string $text, ?int $excludeId = null): string
{
    $base = mb_substr(slugify($text), 0, 150);
    $slug = $base; $i = 2;
    while (q("SELECT 1 FROM `$table` WHERE slug = ?" . ($excludeId ? ' AND id <> ' . (int)$excludeId : ''), [$slug])->fetchColumn()) {
        $slug = $base . '-' . $i++;
    }
    return $slug;
}

/** Liens de pagination Bootstrap. */
function pagination(int $page, int $pages, array $query = []): string
{
    if ($pages <= 1) return '';
    $link = function (int $p) use ($query) { return '?' . http_build_query(array_merge($query, ['page' => $p])); };
    $html = '<nav aria-label="Pagination"><ul class="pagination flex-wrap mb-0">';
    $html .= '<li class="page-item' . ($page <= 1 ? ' disabled' : '') . '"><a class="page-link" href="' . h($link(max(1, $page - 1))) . '">‹</a></li>';
    for ($p = 1; $p <= $pages; $p++) {
        if ($p > 2 && $p < $pages - 1 && abs($p - $page) > 2) { if ($p === 3 || $p === $pages - 2) $html .= '<li class="page-item disabled"><span class="page-link">…</span></li>'; continue; }
        $html .= '<li class="page-item' . ($p === $page ? ' active' : '') . '"><a class="page-link" href="' . h($link($p)) . '">' . $p . '</a></li>';
    }
    $html .= '<li class="page-item' . ($page >= $pages ? ' disabled' : '') . '"><a class="page-link" href="' . h($link(min($pages, $page + 1))) . '">›</a></li>';
    return $html . '</ul></nav>';
}

/** Garde uniquement un HTML simple et sûr (pages de contenu). */
function sanitize_html(string $html): string
{
    $allowed = ['p','br','strong','b','em','i','u','ul','ol','li','h2','h3','h4','a','blockquote','span','hr','table','thead','tbody','tr','td','th'];
    if (trim($html) === '') return '';
    $doc = new DOMDocument();
    libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8"><div id="r">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();
    $root = $doc->getElementById('r');
    $clean = function (DOMNode $node) use (&$clean, $allowed) {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof DOMElement) {
                $tag = strtolower($child->tagName);
                if (!in_array($tag, $allowed, true)) {
                    if (in_array($tag, ['script','style','iframe','object','embed','form','input'], true)) { $node->removeChild($child); continue; }
                    $clean($child);
                    while ($child->firstChild) $node->insertBefore($child->firstChild, $child);
                    $node->removeChild($child);
                    continue;
                }
                foreach (iterator_to_array($child->attributes) as $attr) {
                    $name = strtolower($attr->name);
                    if ($tag === 'a' && $name === 'href' && preg_match('#^(https?:|mailto:|tel:|/|\#)#i', trim($attr->value))) continue;
                    $child->removeAttribute($attr->name);
                }
                if ($tag === 'a') { $child->setAttribute('rel', 'noopener'); }
                $clean($child);
            } elseif ($child->nodeType === XML_COMMENT_NODE) {
                $node->removeChild($child);
            }
        }
    };
    $clean($root);
    $out = '';
    foreach ($root->childNodes as $c) $out .= $doc->saveHTML($c);
    return trim($out);
}

function checked(bool $c): string { return $c ? ' checked' : ''; }
function selected(bool $c): string { return $c ? ' selected' : ''; }

/** Lit un entier positif ou null depuis un tableau (GET/POST). */
function int_or_null($v): ?int
{
    if ($v === null || $v === '') return null;
    $v = preg_replace('/[^\d]/', '', (string)$v);
    return $v === '' ? null : (int)$v;
}

/** Datetime-local HTML → DATETIME MySQL (ou null). */
function dt_or_null(?string $v): ?string
{
    if (!$v) return null;
    $t = strtotime($v);
    return $t ? date('Y-m-d H:i:s', $t) : null;
}

function dt_input(?string $v): string
{
    return $v ? date('Y-m-d\TH:i', strtotime($v)) : '';
}

// ------------------------------------------------------------------ corbeille (catégories ↔ articles)
/** Envoie une catégorie (et tout ce qu'elle contient) à la corbeille. */
function categorie_vers_corbeille(int $id): void
{
    $now = date('Y-m-d H:i:s');
    $adminId = current_admin()['id'] ?? null;
    $ids = array_merge([$id], q('SELECT id FROM categories WHERE parent_id = ? AND supprime_le IS NULL', [$id])->fetchAll(PDO::FETCH_COLUMN));
    $in = implode(',', array_map('intval', $ids));
    q("UPDATE categories SET supprime_le = ?, supprime_par = ? WHERE id IN ($in) AND supprime_le IS NULL", [$now, $adminId]);
    q("UPDATE produits SET supprime_le = ?, supprime_par = ? WHERE categorie_id IN ($in) AND supprime_le IS NULL", [$now, $adminId]);
}

/** Restaure une catégorie, son univers parent si besoin, et ce qui a été supprimé avec elle. */
function categorie_restaurer(int $id): void
{
    $c = q('SELECT id, parent_id, supprime_le FROM categories WHERE id = ?', [$id])->fetch();
    if (!$c || !$c['supprime_le']) return;
    if ($c['parent_id']) q('UPDATE categories SET supprime_le = NULL, supprime_par = NULL WHERE id = ?', [$c['parent_id']]);
    $ids = array_merge([$id], q('SELECT id FROM categories WHERE parent_id = ? AND supprime_le = ?', [$id, $c['supprime_le']])->fetchAll(PDO::FETCH_COLUMN));
    $in = implode(',', array_map('intval', $ids));
    q("UPDATE categories SET supprime_le = NULL, supprime_par = NULL WHERE id IN ($in)");
    q("UPDATE produits SET supprime_le = NULL, supprime_par = NULL WHERE categorie_id IN ($in) AND supprime_le = ?", [$c['supprime_le']]);
}

/** Restaure un article (et sa catégorie si elle est à la corbeille). */
function produit_restaurer(int $id): void
{
    $cat = q('SELECT c.id, c.supprime_le, c.parent_id FROM produits p JOIN categories c ON c.id = p.categorie_id WHERE p.id = ?', [$id])->fetch();
    if ($cat) {
        if ($cat['supprime_le']) q('UPDATE categories SET supprime_le = NULL, supprime_par = NULL WHERE id = ?', [$cat['id']]);
        if ($cat['parent_id']) q('UPDATE categories SET supprime_le = NULL, supprime_par = NULL WHERE id = ? AND supprime_le IS NOT NULL', [$cat['parent_id']]);
    }
    q('UPDATE produits SET supprime_le = NULL, supprime_par = NULL WHERE id = ?', [$id]);
}

/** Suppression définitive d'une catégorie : ses articles et sous-catégories partent avec. */
function categorie_supprimer_definitivement(int $id): void
{
    $ids = array_merge(q('SELECT id FROM categories WHERE parent_id = ?', [$id])->fetchAll(PDO::FETCH_COLUMN), [$id]);
    foreach ($ids as $cid) {
        $pids = q('SELECT id FROM produits WHERE categorie_id = ?', [$cid])->fetchAll(PDO::FETCH_COLUMN);
        delete_produits_definitivement(array_map('intval', $pids));
        $img = q('SELECT image FROM categories WHERE id = ?', [$cid])->fetchColumn();
        delete_upload($img ?: null);
        q('DELETE FROM categories WHERE id = ?', [$cid]);
    }
}

/** Les articles ne peuvent être rangés que dans une catégorie de 2e niveau, ou un univers sans sous-catégorie. */
function categories_pour_articles(): array
{
    $rows = q("SELECT c.id, c.nom, c.parent_id, cp.nom AS parent_nom,
                 (SELECT COUNT(*) FROM categories e WHERE e.parent_id = c.id AND e.supprime_le IS NULL) AS nb_enfants
               FROM categories c LEFT JOIN categories cp ON cp.id = c.parent_id
               WHERE c.supprime_le IS NULL ORDER BY COALESCE(cp.ordre, c.ordre), COALESCE(cp.nom, c.nom), c.parent_id IS NOT NULL, c.ordre, c.nom")->fetchAll();
    $out = [];
    foreach ($rows as $r) {
        if ($r['parent_id'] === null && $r['nb_enfants'] > 0) continue;
        $out[] = ['id' => (int)$r['id'], 'label' => $r['parent_nom'] ? $r['parent_nom'] . ' › ' . $r['nom'] : $r['nom']];
    }
    return $out;
}
