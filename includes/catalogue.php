<?php
declare(strict_types=1);
require_once __DIR__ . '/stock.php';
/**
 * Règles du catalogue partagées par le site public et l'espace pro :
 * visibilité, solde, nouveauté, recherche d'articles, panier, favoris.
 */

// ------------------------------------------------------------------ expressions SQL
/** Solde en cours (alias produit : p). */
const SQL_PROMO = "(p.prix_promo IS NOT NULL AND p.prix_promo < p.prix AND (p.promo_debut IS NULL OR p.promo_debut <= NOW()) AND (p.promo_fin IS NULL OR p.promo_fin >= NOW()))";

/** Article visible sur le site (alias p, c = catégorie, cp = univers parent). */
const SQL_VISIBLE = "p.statut = 'publie' AND p.supprime_le IS NULL
    AND c.supprime_le IS NULL AND c.visible = 1
    AND (cp.id IS NULL OR (cp.supprime_le IS NULL AND cp.visible = 1))";

const SQL_FROM = "FROM produits p
    JOIN categories c ON c.id = p.categorie_id
    LEFT JOIN categories cp ON cp.id = c.parent_id";

/** Badge Nouveauté actif (durée par article, sinon durée par défaut ; 0 = jamais). */
function sql_nouveau(): string
{
    $d = max(0, setting_int('nouveaute_jours', 7));
    return "(p.publie_le IS NOT NULL AND COALESCE(p.nouveaute_jours, $d) > 0
             AND p.publie_le >= NOW() - INTERVAL COALESCE(p.nouveaute_jours, $d) DAY)";
}

function sql_prix_final(): string
{
    return "IF(" . SQL_PROMO . ", p.prix_promo, p.prix)";
}

// ------------------------------------------------------------------ catégories / menu
/** Arbre du menu : univers visibles avec leurs catégories visibles (mis en cache pour la requête). */
function nav_tree(): array
{
    static $tree = null;
    if ($tree !== null) return $tree;
    $rows = q("SELECT id, parent_id, nom, slug, image FROM categories
               WHERE supprime_le IS NULL AND visible = 1 ORDER BY ordre, nom")->fetchAll();
    $roots = [];
    foreach ($rows as $r) if ($r['parent_id'] === null) $roots[$r['id']] = $r + ['enfants' => []];
    foreach ($rows as $r) if ($r['parent_id'] !== null && isset($roots[$r['parent_id']])) $roots[$r['parent_id']]['enfants'][] = $r;
    return $tree = array_values($roots);
}

function categorie_url(array $c): string { return url('categorie.php?c=' . rawurlencode($c['slug'])); }
function produit_url(array $p): string   { return url('produit.php?a=' . rawurlencode($p['slug'])); }

function img_url(?string $path): string
{
    return $path ? url($path) : url('assets/img/sans-photo.svg');
}

// ------------------------------------------------------------------ recherche d'articles
/**
 * Liste paginée d'articles visibles.
 * Filtres : categories (ids), q, promo, nouveau, en_avant, couleurs (ids), tailles (ids),
 *           prix_min, prix_max, exclure (id), ids (liste précise).
 * Tri : nouveautes | prix_asc | prix_desc | remise | populaires
 */
function produits_liste(array $f = [], string $tri = 'nouveautes', int $page = 1, int $parPage = 24): array
{
    [$where, $params] = produits_where($f);
    $prix = sql_prix_final();

    $total = (int)q("SELECT COUNT(*) " . SQL_FROM . " WHERE $where", $params)->fetchColumn();

    $order = match ($tri) {
        'prix_asc'   => "$prix ASC, p.id DESC",
        'prix_desc'  => "$prix DESC, p.id DESC",
        'remise'     => SQL_PROMO . " DESC, (p.prix - COALESCE(p.prix_promo, p.prix)) / p.prix DESC, p.id DESC",
        'populaires' => "p.vues DESC, p.id DESC",
        'ids'        => !empty($f['ids']) ? 'FIELD(p.id,' . implode(',', array_map('intval', $f['ids'])) . ')' : 'p.id DESC',
        default      => "COALESCE(p.publie_le, p.created_at) DESC, p.id DESC",
    };
    $parPage = max(1, $parPage);
    $page = max(1, min($page, (int)ceil(max(1, $total) / $parPage)));
    $offset = ($page - 1) * $parPage;

    $items = q("SELECT p.id, p.nom, p.slug, p.prix, p.prix_promo, p.promo_fin, p.statut_stock, p.categorie_id,
                       " . SQL_PROMO . " AS en_promo, " . sql_nouveau() . " AS nouveau, $prix AS prix_final
                " . SQL_FROM . " WHERE $where ORDER BY $order LIMIT $parPage OFFSET $offset", $params)->fetchAll();

    return [
        'items' => produits_enrichir($items),
        'total' => $total,
        'page'  => $page,
        'pages' => (int)ceil($total / $parPage),
    ];
}

function produits_where(array $f): array
{
    $w = [SQL_VISIBLE]; $p = [];
    if (!empty($f['categories'])) {
        $ids = array_map('intval', $f['categories']);
        $w[] = 'p.categorie_id IN (' . implode(',', $ids) . ')';
    }
    if (!empty($f['ids']))      $w[] = 'p.id IN (' . implode(',', array_map('intval', $f['ids'])) . ')';
    if (!empty($f['exclure']))  { $w[] = 'p.id <> ?'; $p[] = (int)$f['exclure']; }
    if (!empty($f['promo']))    $w[] = SQL_PROMO;
    if (!empty($f['nouveau']))  $w[] = sql_nouveau();
    if (!empty($f['en_avant'])) $w[] = 'p.en_avant = 1';
    if (isset($f['q']) && trim($f['q']) !== '') {
        foreach (preg_split('/\s+/', trim($f['q'])) as $mot) {
            if (mb_strlen($mot) < 2) continue;
            $w[] = '(p.nom LIKE ? OR p.description LIKE ? OR p.reference LIKE ? OR c.nom LIKE ? OR cp.nom LIKE ?)';
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $mot) . '%';
            array_push($p, $like, $like, $like, $like, $like);
        }
    }
    if (!empty($f['couleurs'])) {
        $w[] = 'EXISTS (SELECT 1 FROM produit_couleurs x WHERE x.produit_id = p.id AND x.couleur_id IN ('
             . implode(',', array_map('intval', $f['couleurs'])) . '))';
    }
    if (!empty($f['tailles'])) {
        $w[] = 'EXISTS (SELECT 1 FROM produit_tailles y WHERE y.produit_id = p.id AND y.taille_id IN ('
             . implode(',', array_map('intval', $f['tailles'])) . '))';
    }
    if (!empty($f['prix_min'])) { $w[] = sql_prix_final() . ' >= ?'; $p[] = (int)$f['prix_min']; }
    if (!empty($f['prix_max'])) { $w[] = sql_prix_final() . ' <= ?'; $p[] = (int)$f['prix_max']; }
    return [implode(' AND ', $w), $p];
}

/** Ajoute photo principale + couleurs (pastilles) à une liste d'articles. */
function produits_enrichir(array $items): array
{
    if (!$items) return [];
    $ids = array_column($items, 'id');
    $in = implode(',', array_map('intval', $ids));

    $couleurs = [];
    foreach (q("SELECT pc.produit_id, pc.id AS pcid, co.nom, co.code_hex,
                  (SELECT i.miniature FROM produit_images i WHERE i.produit_couleur_id = pc.id ORDER BY i.ordre, i.id LIMIT 1) AS img
                FROM produit_couleurs pc JOIN couleurs co ON co.id = pc.couleur_id
                WHERE pc.produit_id IN ($in) ORDER BY pc.ordre, pc.id")->fetchAll() as $r) {
        $couleurs[$r['produit_id']][] = $r;
    }
    $images = [];
    foreach (q("SELECT produit_id, miniature FROM produit_images WHERE produit_id IN ($in) ORDER BY (produit_couleur_id IS NOT NULL), ordre, id")->fetchAll() as $r) {
        $images[$r['produit_id']] ??= $r['miniature'];
    }
    foreach ($items as &$it) {
        $it['couleurs'] = $couleurs[$it['id']] ?? [];
        $first = $it['couleurs'][0]['img'] ?? null;
        $it['image'] = $first ?: ($images[$it['id']] ?? null);
        $it['remise'] = $it['en_promo'] ? (int)round(($it['prix'] - $it['prix_promo']) / $it['prix'] * 100) : 0;
    }
    return $items;
}

/** Couleurs et tailles réellement disponibles dans un ensemble d'articles (pour les filtres). */
function facettes(array $f): array
{
    unset($f['couleurs'], $f['tailles'], $f['prix_min'], $f['prix_max']);
    [$where, $params] = produits_where($f);
    $ids = q("SELECT p.id " . SQL_FROM . " WHERE $where LIMIT 5000", $params)->fetchAll(PDO::FETCH_COLUMN);
    if (!$ids) return ['couleurs' => [], 'tailles' => []];
    $in = implode(',', array_map('intval', $ids));
    return [
        'couleurs' => q("SELECT co.id, co.nom, co.code_hex, COUNT(DISTINCT pc.produit_id) n FROM produit_couleurs pc
                         JOIN couleurs co ON co.id = pc.couleur_id WHERE pc.produit_id IN ($in)
                         GROUP BY co.id ORDER BY co.famille, co.nom")->fetchAll(),
        'tailles'  => q("SELECT t.id, t.libelle, COUNT(DISTINCT pt.produit_id) n FROM produit_tailles pt
                         JOIN tailles t ON t.id = pt.taille_id WHERE pt.produit_id IN ($in)
                         GROUP BY t.id ORDER BY FIELD(t.type,'vetement','chaussure','enfant','unique'), t.ordre")->fetchAll(),
    ];
}

/** Article complet pour la fiche produit (null si introuvable ou invisible). */
function produit_detail(string $slug): ?array
{
    $p = q("SELECT p.*, c.nom AS cat_nom, c.slug AS cat_slug, cp.nom AS univ_nom, cp.slug AS univ_slug,
                   " . SQL_PROMO . " AS en_promo, " . sql_nouveau() . " AS nouveau
            " . SQL_FROM . " WHERE p.slug = ? AND " . SQL_VISIBLE, [$slug])->fetch();
    if (!$p) return null;

    $p['couleurs'] = q("SELECT pc.id AS pcid, co.id AS couleur_id, co.nom, co.code_hex FROM produit_couleurs pc
                        JOIN couleurs co ON co.id = pc.couleur_id WHERE pc.produit_id = ? ORDER BY pc.ordre, pc.id", [$p['id']])->fetchAll();
    $imgs = q("SELECT produit_couleur_id, fichier, miniature FROM produit_images WHERE produit_id = ? ORDER BY ordre, id", [$p['id']])->fetchAll();
    $p['images_communes'] = array_values(array_filter($imgs, fn($i) => $i['produit_couleur_id'] === null));
    foreach ($p['couleurs'] as &$c) {
        $c['images'] = array_values(array_filter($imgs, fn($i) => (int)$i['produit_couleur_id'] === (int)$c['pcid']));
    }
    unset($c);
    $p['tailles'] = q("SELECT t.id, t.libelle FROM produit_tailles pt JOIN tailles t ON t.id = pt.taille_id
                       WHERE pt.produit_id = ? ORDER BY FIELD(t.type,'vetement','chaussure','enfant','unique'), t.ordre", [$p['id']])->fetchAll();
    $p['prix_final'] = $p['en_promo'] ? (int)$p['prix_promo'] : (int)$p['prix'];
    $p['remise'] = $p['en_promo'] ? (int)round(($p['prix'] - $p['prix_promo']) / $p['prix'] * 100) : 0;
    $p['stocks'] = !empty($p['gestion_stock']) ? stock_map((int)$p['id']) : null;
    return $p;
}

/** Lignes non vides d'un champ « une ligne = une puce ». */
function lignes(?string $txt): array
{
    return array_values(array_filter(array_map('trim', preg_split('/\R/', (string)$txt))));
}

// ------------------------------------------------------------------ favoris (cookie, sans compte)
function favoris_ids(): array
{
    $raw = $_COOKIE['shop_favoris'] ?? '';
    $ids = array_filter(array_map('intval', explode('.', $raw)));
    return array_slice(array_values(array_unique($ids)), 0, 100);
}

// ------------------------------------------------------------------ panier (session)
/** Clé d'une ligne : article + couleur + taille. */
function panier_cle(int $pid, ?int $pcid, ?int $tid): string
{
    return $pid . '-' . ($pcid ?? 0) . '-' . ($tid ?? 0);
}

/** Ajoute au panier après vérification. Retourne null si OK, sinon un message d'erreur. */
function panier_ajouter(int $pid, ?int $pcid, ?int $tid, int $qte): ?string
{
    $p = q("SELECT p.id, p.statut_stock " . SQL_FROM . " WHERE p.id = ? AND " . SQL_VISIBLE, [$pid])->fetch();
    if (!$p) return 'Cet article n\'est plus disponible.';
    if ($p['statut_stock'] === 'rupture') return 'Cet article est en rupture de stock.';

    $aCouleurs = (int)q('SELECT COUNT(*) FROM produit_couleurs WHERE produit_id = ?', [$pid])->fetchColumn();
    if ($aCouleurs) {
        if (!$pcid || !q('SELECT 1 FROM produit_couleurs WHERE id = ? AND produit_id = ?', [$pcid, $pid])->fetchColumn()) return 'Choisissez une couleur.';
    } else { $pcid = null; }

    $aTailles = (int)q('SELECT COUNT(*) FROM produit_tailles WHERE produit_id = ?', [$pid])->fetchColumn();
    if ($aTailles) {
        if (!$tid || !q('SELECT 1 FROM produit_tailles WHERE taille_id = ? AND produit_id = ?', [$tid, $pid])->fetchColumn()) return 'Choisissez une taille.';
    } else { $tid = null; }

    $cle = panier_cle($pid, $pcid, $tid);
    $voulu = min(20, max(1, ($_SESSION['panier'][$cle] ?? 0) + $qte));
    $dispo = stock_dispo($pid, $pcid, $tid);
    if ($dispo !== null) {
        if ($dispo <= 0) return 'Cette taille / couleur est épuisée.';
        if ($voulu > $dispo) {
            $_SESSION['panier'][$cle] = $dispo;
            return 'Il ne reste que ' . $dispo . ' pièce' . ($dispo > 1 ? 's' : '') . ' : votre panier a été ajusté.';
        }
    }
    $_SESSION['panier'][$cle] = $voulu;
    return null;
}

function panier_modifier(string $cle, int $qte): void
{
    if (!isset($_SESSION['panier'][$cle])) return;
    if ($qte <= 0) unset($_SESSION['panier'][$cle]);
    else $_SESSION['panier'][$cle] = min(20, $qte);
}

function panier_vider(): void { $_SESSION['panier'] = []; }

function panier_nombre(): int { return array_sum($_SESSION['panier'] ?? []); }

/** Contenu du panier relu en base (prix actuels ; lignes devenues invalides retirées). */
function panier_lignes(): array
{
    $lignes = [];
    foreach ($_SESSION['panier'] ?? [] as $cle => $qte) {
        [$pid, $pcid, $tid] = array_map('intval', explode('-', $cle) + [0, 0, 0]);
        $p = q("SELECT p.id, p.nom, p.slug, p.prix, p.prix_promo, p.statut_stock, " . SQL_PROMO . " AS en_promo
                " . SQL_FROM . " WHERE p.id = ? AND " . SQL_VISIBLE, [$pid])->fetch();
        if (!$p || $p['statut_stock'] === 'rupture') { unset($_SESSION['panier'][$cle]); continue; }

        $couleur = $pcid ? q('SELECT co.nom FROM produit_couleurs pc JOIN couleurs co ON co.id = pc.couleur_id WHERE pc.id = ? AND pc.produit_id = ?', [$pcid, $pid])->fetchColumn() : null;
        $taille  = $tid ? q('SELECT t.libelle FROM produit_tailles pt JOIN tailles t ON t.id = pt.taille_id WHERE pt.taille_id = ? AND pt.produit_id = ?', [$tid, $pid])->fetchColumn() : null;
        if (($pcid && !$couleur) || ($tid && !$taille)) { unset($_SESSION['panier'][$cle]); continue; }

        $dispo = stock_dispo($pid, $pcid ?: null, $tid ?: null);
        if ($dispo !== null) {
            if ($dispo <= 0) { unset($_SESSION['panier'][$cle]); continue; }
            if ($qte > $dispo) { $qte = $dispo; $_SESSION['panier'][$cle] = $dispo; }
        }
        $img = q('SELECT miniature FROM produit_images WHERE produit_id = ? ORDER BY (produit_couleur_id = ?) DESC, (produit_couleur_id IS NULL) DESC, ordre, id LIMIT 1', [$pid, $pcid ?: 0])->fetchColumn();
        $prix = $p['en_promo'] ? (int)$p['prix_promo'] : (int)$p['prix'];
        $lignes[] = [
            'cle' => $cle, 'produit_id' => $pid, 'pcid' => $pcid ?: null, 'tid' => $tid ?: null, 'dispo' => $dispo,
            'nom' => $p['nom'], 'slug' => $p['slug'],
            'couleur' => $couleur ?: null, 'taille' => $taille ?: null, 'image' => $img ?: null,
            'qte' => (int)$qte, 'prix' => $prix, 'prix_barre' => $p['en_promo'] ? (int)$p['prix'] : null,
            'total' => $prix * (int)$qte,
        ];
    }
    return $lignes;
}

// ------------------------------------------------------------------ livraison / paiement
function zones_actives(): array
{
    return q('SELECT * FROM zones_livraison WHERE actif = 1 ORDER BY ordre, id')->fetchAll();
}

function modes_paiement_actifs(): array
{
    return q('SELECT * FROM modes_paiement WHERE actif = 1 ORDER BY ordre, id')->fetchAll();
}

/** Lien wa.me avec message prérempli. */
/** Numéro WhatsApp nettoyé (chiffres seulement, indicatif 237 ajouté si on a saisi 9 chiffres). */
function whatsapp_numero(?string $num = null): string
{
    $n = preg_replace('/\D/', '', (string)($num ?? setting('whatsapp_numero', '')));
    if (str_starts_with($n, '00')) $n = substr($n, 2);
    if (strlen($n) === 9) $n = '237' . $n;
    return $n;
}

/**
 * Liens WhatsApp. $via : 'wa' (wa.me, idéal sur téléphone), 'web' (WhatsApp Web dans le navigateur),
 * 'app' (application installée sur l'ordinateur).
 */
function whatsapp_link(string $message = '', ?string $num = null, string $via = 'wa'): string
{
    $n = whatsapp_numero($num);
    $t = $message !== '' ? rawurlencode($message) : '';
    if ($via === 'web') return 'https://web.whatsapp.com/send?phone=' . $n . ($t !== '' ? '&text=' . $t : '');
    if ($via === 'app') return 'whatsapp://send?phone=' . $n . ($t !== '' ? '&text=' . $t : '');
    return 'https://wa.me/' . $n . ($t !== '' ? '?text=' . $t : '');
}

// ------------------------------------------------------------------ affichage des noms
/** « FEMME » saisi tout en majuscules s'affiche « Femme » (le reste est gardé tel quel). */
function nom_affiche(string $nom): string
{
    $t = trim($nom);
    if (mb_strlen($t) > 3 && $t === mb_strtoupper($t) && preg_match('/\p{L}/u', $t)) {
        $t = mb_strtolower($t);
        return mb_strtoupper(mb_substr($t, 0, 1)) . mb_substr($t, 1);
    }
    return $t;
}

// ------------------------------------------------------------------ menu du site
function menu_liens(): array
{
    static $l = null;
    if ($l === null) {
        try { $l = q('SELECT * FROM menu_liens WHERE actif = 1 ORDER BY ordre, id')->fetchAll(); }
        catch (PDOException $e) { $l = []; }
        if (!$l) $l = [
            ['libelle' => 'Accueil', 'type' => 'accueil', 'cible' => null, 'nouvel_onglet' => 0, 'surligne' => 0],
            ['libelle' => 'Catalogue', 'type' => 'catalogue', 'cible' => null, 'nouvel_onglet' => 0, 'surligne' => 0],
            ['libelle' => 'Promos', 'type' => 'promos', 'cible' => null, 'nouvel_onglet' => 0, 'surligne' => 1],
        ];
    }
    return $l;
}

function menu_lien_url(array $l): string
{
    return match ($l['type']) {
        'accueil'    => url(),
        'catalogue'  => url('catalogue.php'),
        'nouveautes' => url('catalogue.php?vue=nouveautes'),
        'promos'     => url('catalogue.php?vue=promos'),
        'boutiques'  => url('boutique.php'),
        'aide'       => url('page.php?p=comment-commander'),
        'page'       => url('page.php?p=' . rawurlencode((string)$l['cible'])),
        'categorie'  => ($slug = q('SELECT slug FROM categories WHERE id = ?', [(int)$l['cible']])->fetchColumn()) ? url('categorie.php?c=' . rawurlencode($slug)) : url('catalogue.php'),
        default      => (string)$l['cible'],
    };
}

/** Le lien correspond-il à la page affichée ? */
function menu_lien_actif(array $l): bool
{
    $s = basename($_SERVER['SCRIPT_NAME']);
    $vue = $_GET['vue'] ?? '';
    return match ($l['type']) {
        'accueil'    => $s === 'index.php',
        'catalogue'  => ($s === 'catalogue.php' && !in_array($vue, ['promos', 'nouveautes'], true)) || in_array($s, ['categorie.php', 'produit.php'], true),
        'nouveautes' => $s === 'catalogue.php' && $vue === 'nouveautes',
        'promos'     => $s === 'catalogue.php' && $vue === 'promos',
        'boutiques'  => $s === 'boutique.php',
        'aide'       => $s === 'page.php' && in_array($_GET['p'] ?? '', ['comment-commander', 'livraison'], true),
        'page'       => $s === 'page.php' && ($_GET['p'] ?? '') === $l['cible'],
        default      => false,
    };
}

// ------------------------------------------------------------------ points de vente
const JOURS = [1 => 'Lundi', 2 => 'Mardi', 3 => 'Mercredi', 4 => 'Jeudi', 5 => 'Vendredi', 6 => 'Samedi', 7 => 'Dimanche'];

function boutiques_actives(bool $retraitSeulement = false): array
{
    static $cache = null;
    if ($cache === null) {
        try { $cache = q('SELECT * FROM boutiques WHERE actif = 1 ORDER BY ordre, id')->fetchAll(); }
        catch (PDOException $e) { $cache = []; }
    }
    return $retraitSeulement ? array_values(array_filter($cache, fn($b) => (int)$b['retrait'] === 1)) : $cache;
}

function boutique_horaires(?array $b): array
{
    $h = $b ? json_decode((string)$b['horaires'], true) : null;
    $out = [];
    foreach (JOURS as $n => $j) {
        $d = is_array($h) ? ($h[$n] ?? $h[(string)$n] ?? null) : null;
        $out[$n] = (is_array($d) && !empty($d['o']) && !empty($d['f'])) ? ['o' => $d['o'], 'f' => $d['f']] : null;
    }
    return $out;
}

/** Ouvert maintenant ? Retourne ['ouvert' => bool, 'texte' => '…'] ou null si aucun horaire. */
function boutique_statut(array $b): ?array
{
    $h = boutique_horaires($b);
    if (!array_filter($h)) return null;
    $jour = (int)date('N'); $now = date('H:i');
    $hfmt = fn(string $t) => (int)substr($t, 0, 2) . ' h' . (substr($t, 3, 2) !== '00' ? ' ' . substr($t, 3, 2) : '');
    if ($h[$jour] && $now >= $h[$jour]['o'] && $now < $h[$jour]['f']) {
        return ['ouvert' => true, 'texte' => 'Ouvert · ferme à ' . $hfmt($h[$jour]['f'])];
    }
    if ($h[$jour] && $now < $h[$jour]['o']) return ['ouvert' => false, 'texte' => 'Fermé · ouvre à ' . $hfmt($h[$jour]['o'])];
    for ($i = 1; $i <= 7; $i++) {
        $j = ($jour + $i - 1) % 7 + 1;
        if ($h[$j]) return ['ouvert' => false, 'texte' => 'Fermé · ouvre ' . ($i === 1 ? 'demain' : mb_strtolower(JOURS[$j])) . ' à ' . $hfmt($h[$j]['o'])];
    }
    return ['ouvert' => false, 'texte' => 'Fermé'];
}

function horaire_texte(?array $d): string
{
    if (!$d) return 'Fermé';
    $f = fn(string $t) => (int)substr($t, 0, 2) . ' h' . (substr($t, 3, 2) !== '00' ? ' ' . substr($t, 3, 2) : '');
    return $f($d['o']) . ' – ' . $f($d['f']);
}

function boutique_a_gps(array $b): bool
{
    return $b['latitude'] !== null && $b['longitude'] !== null && $b['latitude'] !== '' && $b['longitude'] !== '';
}

/** Carte Google Maps intégrée à partir des coordonnées GPS (aucune fiche Google ni clé nécessaire). */
function carte_url(array $b): string
{
    return 'https://maps.google.com/maps?q=' . rawurlencode((float)$b['latitude'] . ',' . (float)$b['longitude']) . '&z=17&hl=fr&output=embed';
}

function itineraire_url(array $b): string
{
    return 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode((float)$b['latitude'] . ',' . (float)$b['longitude']);
}

function boutique_photos(int $id): array
{
    return q('SELECT * FROM boutique_photos WHERE boutique_id = ? ORDER BY ordre, id', [$id])->fetchAll();
}

/** Adresse lisible : « Akwa, Douala » sans répéter la ville si elle est déjà dans l'adresse. */
function boutique_adresse(array $b): string
{
    $a = trim((string)$b['adresse']); $v = trim((string)$b['ville']);
    if ($v !== '' && $a !== '' && mb_stripos($a, $v) !== false) return $a;
    return implode(', ', array_filter([$a, $v]));
}

// ------------------------------------------------------------------ pictogrammes (valeurs, étapes)
const PICTOS = [
    'etoile'    => ['Étoile', '<path d="m12 3 2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z"/>'],
    'coeur'     => ['Cœur', '<path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z"/>'],
    'etiquette' => ['Étiquette prix', '<path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><circle cx="7.5" cy="7.5" r="1.5"/>'],
    'main'      => ['Poignée de main', '<path d="M11 17l2 2a1.5 1.5 0 0 0 2-2"/><path d="m14 14 2.5 2.5a1.5 1.5 0 0 0 2-2L15 11"/><path d="M3 11l4-4 4 3 3-3 7 7-3 3"/><path d="M7 7 3 11l7 7"/>'],
    'camion'    => ['Livraison', '<path d="M3 6h11v10H3zM14 9h4l3 3v4h-7"/><circle cx="7" cy="18" r="2"/><circle cx="17" cy="18" r="2"/>'],
    'diamant'   => ['Diamant', '<path d="M6 3h12l4 6-10 12L2 9z"/><path d="M2 9h20M12 21 8 9l4-6 4 6z"/>'],
    'sourire'   => ['Sourire', '<circle cx="12" cy="12" r="9"/><path d="M8 14s1.5 2 4 2 4-2 4-2"/><path d="M9 9h.01M15 9h.01"/>'],
    'cintre'    => ['Cintre', '<path d="M12 7a2 2 0 1 1 2-2"/><path d="M12 7v2l9 7H3l9-7"/>'],
    'cadeau'    => ['Cadeau', '<rect x="3" y="8" width="18" height="13" rx="1"/><path d="M12 8v13M3 12h18M12 8S10 3 7.5 4.5 9 8 12 8zm0 0s2-5 4.5-3.5S15 8 12 8z"/>'],
    'horloge'   => ['Horloge', '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>'],
    'whatsapp'  => ['WhatsApp', '<path d="M3 21l1.65-3.8a9 9 0 1 1 3.4 2.9L3 21"/>'],
    'panier'    => ['Panier', '<path d="M5 8h14l-1.2 12H6.2z"/><path d="M9 8a3 3 0 0 1 6 0"/>'],
    'boutique'  => ['Boutique', '<path d="M4 21V9l8-6 8 6v12h-5v-6H9v6z"/>'],
    'carte'     => ['Paiement', '<rect x="3" y="6" width="18" height="12" rx="2"/><path d="M3 10h18"/>'],
];

function picto(string $k, int $size = 26): string
{
    $p = PICTOS[$k][1] ?? PICTOS['etoile'][1];
    return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
}

/** Lit un paramètre JSON (liste) en tableau. */
function setting_json(string $key): array
{
    $v = json_decode((string)setting($key, '[]'), true);
    return is_array($v) ? $v : [];
}
