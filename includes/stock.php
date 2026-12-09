<?php
/**
 * Stock réel par couleur × taille (v3.1).
 * Un article sans « gestion du stock » garde le fonctionnement manuel (En stock / Stock limité / Rupture).
 */
declare(strict_types=1);

const STATUTS_COMMANDE = [
    'nouvelle'  => ['Nouvelle', 'warning'],
    'confirmee' => ['Confirmée', 'primary'],
    'payee'     => ['Payée', 'info'],
    'livree'    => ['Livrée', 'success'],
    'annulee'   => ['Annulée', 'secondary'],
];
/** Statuts qui « consomment » le stock. */
const STATUTS_STOCK_DEDUIT = ['confirmee', 'payee', 'livree'];
/** Statuts comptés dans le chiffre d'affaires. */
const STATUTS_CA = ['payee', 'livree'];

function stock_cle(?int $pcid, ?int $tid): string { return (int)$pcid . '-' . (int)$tid; }

/** Quantités d'un article : ['pcid-tid' => qte]. */
function stock_map(int $pid): array
{
    try {
        $m = [];
        foreach (q('SELECT couleur_cle, taille_cle, quantite FROM produit_stocks WHERE produit_id = ?', [$pid]) as $r) {
            $m[$r['couleur_cle'] . '-' . $r['taille_cle']] = (int)$r['quantite'];
        }
        return $m;
    } catch (PDOException $e) { return []; }
}

/** Quantité disponible pour une combinaison ; null = stock non suivi pour cet article. */
function stock_dispo(int $pid, ?int $pcid, ?int $tid): ?int
{
    try { $g = q('SELECT gestion_stock FROM produits WHERE id = ?', [$pid])->fetchColumn(); }
    catch (PDOException $e) { return null; }
    if (!$g) return null;
    $v = q('SELECT quantite FROM produit_stocks WHERE produit_id = ? AND couleur_cle = ? AND taille_cle = ?', [$pid, (int)$pcid, (int)$tid])->fetchColumn();
    return $v === false ? 0 : max(0, (int)$v);
}

/** Met à jour « En stock / Stock limité / Rupture » d'après les quantités. Renvoie l'ancien et le nouveau statut. */
function stock_recalculer(int $pid): array
{
    $p = q('SELECT gestion_stock, statut_stock FROM produits WHERE id = ?', [$pid])->fetch();
    if (!$p || !$p['gestion_stock']) return [$p['statut_stock'] ?? null, $p['statut_stock'] ?? null];
    $total = (int)q('SELECT COALESCE(SUM(GREATEST(quantite,0)),0) FROM produit_stocks WHERE produit_id = ?', [$pid])->fetchColumn();
    $seuil = setting_int('stock_seuil_limite', 2);
    $statut = $total <= 0 ? 'rupture' : ($total <= $seuil ? 'stock_limite' : 'en_stock');
    if ($statut !== $p['statut_stock']) q('UPDATE produits SET statut_stock = ? WHERE id = ?', [$statut, $pid]);
    return [$p['statut_stock'], $statut];
}

/** Retire (-1) ou remet (+1) en stock les articles d'une commande. */
function stock_appliquer_commande(int $cid, int $signe): void
{
    $lignes = q('SELECT l.produit_id, l.produit_couleur_id, l.taille_id, l.quantite FROM commande_lignes l
                 JOIN produits p ON p.id = l.produit_id WHERE l.commande_id = ? AND p.gestion_stock = 1', [$cid])->fetchAll();
    $pids = [];
    foreach ($lignes as $l) {
        $q = (int)$l['quantite'] * ($signe < 0 ? -1 : 1);
        q('INSERT INTO produit_stocks (produit_id, couleur_cle, taille_cle, quantite) VALUES (?,?,?,GREATEST(?,0))
           ON DUPLICATE KEY UPDATE quantite = GREATEST(quantite + ?, 0)',
          [$l['produit_id'], (int)$l['produit_couleur_id'], (int)$l['taille_id'], $q, $q]);
        $pids[(int)$l['produit_id']] = true;
    }
    foreach (array_keys($pids) as $pid) stock_recalculer($pid);
}

/** Change le statut d'une commande et ajuste le stock en conséquence. */
function commande_changer_statut(array $c, string $statut): void
{
    $deduit = (int)$c['stock_deduit'];
    $doitDeduire = in_array($statut, STATUTS_STOCK_DEDUIT, true);
    if ($doitDeduire && !$deduit) { stock_appliquer_commande((int)$c['id'], -1); $deduit = 1; }
    elseif (!$doitDeduire && $deduit) { stock_appliquer_commande((int)$c['id'], +1); $deduit = 0; }
    q('UPDATE commandes SET statut = ?, stock_deduit = ? WHERE id = ?', [$statut, $deduit, $c['id']]);
}

/** Numéro de téléphone normalisé (237XXXXXXXXX) ; '' si invalide. */
function tel_normaliser(?string $t): string
{
    $n = preg_replace('/\D/', '', (string)$t);
    if (str_starts_with($n, '00')) $n = substr($n, 2);
    if (strlen($n) === 9) $n = '237' . $n;
    return (strlen($n) >= 11 && strlen($n) <= 15) ? $n : '';
}

/** Affichage : 237699001122 → +237 699 00 11 22 */
function tel_affiche(?string $n): string
{
    $n = (string)$n;
    if (preg_match('/^237(\d)(\d{2})(\d{2})(\d{2})(\d{2})$/', $n, $m)) return "+237 {$m[1]}{$m[2]} {$m[3]} {$m[4]} {$m[5]}";
    return $n !== '' ? '+' . $n : '';
}

/** L'article (et la taille / couleur demandée) d'une alerte « retour en stock » est-il disponible ? */
function alerte_disponible(array $a): bool
{
    $p = q('SELECT statut_stock, gestion_stock FROM produits WHERE id = ?', [$a['produit_id']])->fetch();
    if (!$p || $p['statut_stock'] === 'rupture') return false;
    if (!$p['gestion_stock'] || (!$a['produit_couleur_id'] && !$a['taille_id'])) return true;
    return (int)q('SELECT COALESCE(SUM(quantite),0) FROM produit_stocks WHERE produit_id = ? AND (? = 0 OR couleur_cle = ?) AND (? = 0 OR taille_cle = ?)',
                  [$a['produit_id'], (int)$a['produit_couleur_id'], (int)$a['produit_couleur_id'], (int)$a['taille_id'], (int)$a['taille_id']])->fetchColumn() > 0;
}

/** Nombre d'alertes en attente dont l'article est revenu. */
function alertes_a_prevenir(): int
{
    try {
        $n = 0;
        foreach (q('SELECT a.produit_id, a.produit_couleur_id, a.taille_id FROM alertes_stock a JOIN produits p ON p.id = a.produit_id
                    WHERE a.prevenu_le IS NULL AND p.supprime_le IS NULL AND p.statut_stock <> \'rupture\'')->fetchAll() as $a) {
            if (alerte_disponible($a)) $n++;
        }
        return $n;
    } catch (PDOException $e) { return 0; }
}
