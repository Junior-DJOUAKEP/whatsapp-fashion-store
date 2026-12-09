<?php
/** Fichier clients : regroupé automatiquement à partir des commandes (par numéro WhatsApp). */
require __DIR__ . '/inc/boot.php';
require_permission('clients.voir');

// numéros des anciennes commandes pas encore normalisés
foreach (q("SELECT id, client_telephone FROM commandes WHERE client_tel_norm IS NULL AND client_telephone IS NOT NULL AND client_telephone <> '' LIMIT 1000")->fetchAll() as $r) {
    $n = tel_normaliser($r['client_telephone']);
    q('UPDATE commandes SET client_tel_norm = ? WHERE id = ?', [$n !== '' ? $n : '0', $r['id']]);
}

$segments = [
    ''         => 'Tous',
    'fideles'  => 'Fidèles (2 commandes et +)',
    'nouveaux' => 'Nouveaux (30 derniers jours)',
    'inactifs' => 'Sans commande depuis 3 mois',
];
$tris = ['recent' => 'Dernière commande', 'depense' => 'Montant payé', 'nb' => 'Nombre de commandes', 'nom' => 'Nom'];
$f = [
    'q'   => trim((string)($_GET['q'] ?? '')),
    'seg' => isset($segments[$_GET['seg'] ?? '']) ? (string)($_GET['seg'] ?? '') : '',
    'tri' => isset($tris[$_GET['tri'] ?? '']) ? (string)$_GET['tri'] : 'recent',
];

$caIn = "'" . implode("','", STATUTS_CA) . "'";
$base = "SELECT c.client_tel_norm AS tel,
                SUBSTRING_INDEX(GROUP_CONCAT(COALESCE(NULLIF(c.client_nom,''),'—') ORDER BY c.id DESC SEPARATOR '\x1F'), '\x1F', 1) AS nom,
                SUBSTRING_INDEX(GROUP_CONCAT(COALESCE(c.quartier_adresse, c.ville, '') ORDER BY c.id DESC SEPARATOR '\x1F'), '\x1F', 1) AS lieu,
                COUNT(*) AS nb, SUM(c.statut <> 'annulee') AS nb_valides,
                SUM(IF(c.statut IN ($caIn), c.total, 0)) AS depense,
                MIN(c.created_at) AS premiere, MAX(c.created_at) AS derniere
         FROM commandes c WHERE c.client_tel_norm IS NOT NULL AND c.client_tel_norm <> '0' GROUP BY c.client_tel_norm";
$having = []; $params = [];
if ($f['q'] !== '') {
    $chiffres = preg_replace('/\D/', '', $f['q']);
    $having[] = '(nom LIKE ?' . ($chiffres !== '' ? ' OR tel LIKE ?' : '') . ')';
    $params[] = '%' . $f['q'] . '%';
    if ($chiffres !== '') $params[] = '%' . $chiffres . '%';
}
if ($f['seg'] === 'fideles')  $having[] = 'nb_valides >= 2';
if ($f['seg'] === 'nouveaux') $having[] = 'premiere >= NOW() - INTERVAL 30 DAY';
if ($f['seg'] === 'inactifs') $having[] = 'derniere < NOW() - INTERVAL 90 DAY';
$sql = "SELECT * FROM ($base) t" . ($having ? ' WHERE ' . implode(' AND ', $having) : '');
$order = ['recent' => 'derniere DESC', 'depense' => 'depense DESC, nb DESC', 'nb' => 'nb_valides DESC, derniere DESC', 'nom' => 'nom ASC'][$f['tri']];

$statutClient = function (array $c): string {
    if (strtotime($c['premiere']) >= strtotime('-30 days')) return 'Nouveau';
    if (strtotime($c['derniere']) < strtotime('-90 days')) return 'Inactif';
    return (int)$c['nb_valides'] >= 2 ? 'Fidèle' : 'Client';
};

// ------------------------------------------------------------------ exports (filtre en cours)
$export = (string)($_GET['export'] ?? '');
if ($export === 'xlsx' || $export === 'vcf') {
    $tous = q("$sql ORDER BY $order", $params)->fetchAll();
    journal('exporter', 'clients', null, ['format' => $export, 'nombre' => count($tous)]);
    $nomFichier = 'clients-' . slugify(setting('nom_boutique', 'boutique')) . '-' . date('Y-m-d');
    if ($export === 'xlsx') {
        require_once INC_PATH . '/xlsx.php';
        $lignes = array_map(fn($c) => [
            $c['nom'], tel_affiche($c['tel']), $c['tel'], (int)$c['nb_valides'], (int)$c['depense'],
            date('d/m/Y', strtotime($c['premiere'])), date('d/m/Y', strtotime($c['derniere'])), $c['lieu'], $statutClient($c),
        ], $tous);
        xlsx_telecharger($nomFichier . '.xlsx', 'Clients',
            ['Nom', 'WhatsApp', 'Numéro (chiffres)', 'Commandes', 'Montant payé (FCFA)', 'Première commande', 'Dernière commande', 'Quartier / ville', 'Type'], $lignes);
    }
    // contacts pour le téléphone (.vcf) : à importer pour créer une liste de diffusion WhatsApp
    $boutique = setting('nom_boutique', '');
    $vcf = '';
    foreach ($tous as $c) {
        $n = str_replace([';', ',', "\n"], ' ', $c['nom'] !== '—' ? $c['nom'] : 'Client ' . substr($c['tel'], -4));
        $vcf .= "BEGIN:VCARD\r\nVERSION:3.0\r\nFN:$n\r\nN:$n;;;;\r\nTEL;TYPE=CELL:+{$c['tel']}\r\nNOTE:Client " . str_replace([';', ','], ' ', $boutique) . "\r\nEND:VCARD\r\n";
    }
    header('Content-Type: text/vcard; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $nomFichier . '.vcf"');
    echo $vcf;
    exit;
}

$total = (int)q("SELECT COUNT(*) FROM ($sql) x", $params)->fetchColumn();
$parPage = 40;
$pages = max(1, (int)ceil($total / $parPage));
$page = max(1, min((int)($_GET['page'] ?? 1), $pages));
$rows = q("$sql ORDER BY $order LIMIT $parPage OFFSET " . (($page - 1) * $parPage), $params)->fetchAll();
$stats = q("SELECT COUNT(*) n, SUM(nb_valides >= 2) fideles, SUM(premiere >= NOW() - INTERVAL 30 DAY) nouveaux FROM ($base) s")->fetch();
$qs = http_build_query(array_filter(['q' => $f['q'], 'seg' => $f['seg'], 'tri' => $f['tri']]));

$pageTitle = 'Fichier clients';
require __DIR__ . '/inc/layout-top.php';
?>
<p class="text-secondary">Vos clients sont ajoutés automatiquement à chaque commande, regroupés par numéro WhatsApp. Aucune saisie à faire.</p>

<div class="row g-3 mb-4">
  <div class="col-4"><div class="stat-card"><p class="stat-label">Clients</p><p class="stat-value"><?= (int)$stats['n'] ?></p></div></div>
  <div class="col-4"><div class="stat-card"><p class="stat-label">Fidèles</p><p class="stat-value"><?= (int)$stats['fideles'] ?></p><p class="stat-sub">2 commandes et +</p></div></div>
  <div class="col-4"><div class="stat-card"><p class="stat-label">Nouveaux</p><p class="stat-value"><?= (int)$stats['nouveaux'] ?></p><p class="stat-sub">30 derniers jours</p></div></div>
</div>

<ul class="nav nav-pills gap-2 mb-3 flex-wrap">
  <?php foreach ($segments as $k => $l): ?>
    <li class="nav-item"><a class="nav-link<?= $f['seg'] === $k ? ' active' : '' ?>" href="?<?= h(http_build_query(array_filter(['seg' => $k, 'tri' => $f['tri']]))) ?>"><?= h($l) ?></a></li>
  <?php endforeach; ?>
</ul>

<form class="panel mb-3 row g-2 align-items-end" method="get">
  <input type="hidden" name="seg" value="<?= h($f['seg']) ?>">
  <div class="col-12 col-md-6"><label class="form-label small" for="q">Rechercher</label><input class="form-control" id="q" name="q" value="<?= h($f['q']) ?>" placeholder="Nom ou numéro"></div>
  <div class="col-8 col-md-4"><label class="form-label small" for="tri">Trier par</label>
    <select class="form-select" id="tri" name="tri"><?php foreach ($tris as $k => $l): ?><option value="<?= $k ?>"<?= selected($f['tri'] === $k) ?>><?= $l ?></option><?php endforeach; ?></select></div>
  <div class="col-4 col-md-2 d-grid"><button class="btn btn-dark">OK</button></div>
</form>

<div class="d-flex flex-wrap gap-2 mb-3">
  <a class="btn btn-success" href="?<?= h($qs . ($qs ? '&' : '') . 'export=xlsx') ?>"><?= icon('sheet', 16) ?> Exporter en Excel (<?= $total ?>)</a>
  <a class="btn btn-outline-dark" href="?<?= h($qs . ($qs ? '&' : '') . 'export=vcf') ?>"><?= icon('download', 16) ?> Contacts pour le téléphone (.vcf)</a>
</div>
<details class="panel mb-3 small">
  <summary class="fw-semibold">Envoyer une promo à tous vos clients sur WhatsApp (liste de diffusion)</summary>
  <ol class="mt-2 mb-0">
    <li>Filtrez les clients voulus (ex. « Fidèles »), puis cliquez <strong>Contacts pour le téléphone (.vcf)</strong>.</li>
    <li>Ouvrez le fichier sur le téléphone de la boutique : les contacts s'enregistrent d'un coup.</li>
    <li>Dans WhatsApp Business : <strong>⋮ › Nouvelle diffusion</strong>, cochez les clients, écrivez votre message.</li>
    <li>Seuls les clients qui ont aussi enregistré le numéro de la boutique reçoivent la diffusion : invitez-les à le faire.</li>
  </ol>
</details>

<?php if (!$rows): ?>
  <div class="panel text-center py-5 text-secondary">Aucun client <?= $f['q'] !== '' || $f['seg'] ? 'pour ce filtre' : 'pour l\'instant : ils apparaîtront dès les premières commandes' ?>.</div>
<?php else: ?>
  <div class="panel p-0"><div class="table-responsive">
    <table class="table align-middle mb-0">
      <thead><tr><th>Client</th><th class="text-center">Commandes</th><th class="text-end">Payé</th><th class="d-none d-md-table-cell">Dernière commande</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $c): $type = $statutClient($c); ?>
        <tr>
          <td><span class="fw-semibold"><?= h($c['nom']) ?></span> <span class="client-tag"><?= h($type) ?></span>
            <div class="small text-secondary"><?= h(tel_affiche($c['tel'])) ?><?= $c['lieu'] ? ' · ' . h(mb_strimwidth($c['lieu'], 0, 40, '…')) : '' ?></div></td>
          <td class="text-center"><?= (int)$c['nb_valides'] ?><?= (int)$c['nb'] > (int)$c['nb_valides'] ? '<div class="small text-secondary">+' . ((int)$c['nb'] - (int)$c['nb_valides']) . ' annulée(s)</div>' : '' ?></td>
          <td class="text-end text-nowrap"><?= format_prix((int)$c['depense']) ?></td>
          <td class="d-none d-md-table-cell small"><?= h(date('d/m/Y', strtotime($c['derniere']))) ?></td>
          <td class="text-end text-nowrap">
            <a class="btn btn-sm btn-success" target="_blank" rel="noopener" href="<?= h(whatsapp_link('Bonjour ' . ($c['nom'] !== '—' ? $c['nom'] : '') . ', ', $c['tel'])) ?>" title="Écrire sur WhatsApp"><?= icon('whatsapp', 14) ?></a>
            <a class="btn btn-sm btn-outline-dark" href="<?= h(admin_url('commandes.php?q=' . urlencode($c['tel']))) ?>">Commandes</a>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div></div>
  <div class="mt-3"><?= pagination($page, $pages, array_filter($f)) ?></div>
<?php endif; ?>
<?php require __DIR__ . '/inc/layout-bottom.php';
