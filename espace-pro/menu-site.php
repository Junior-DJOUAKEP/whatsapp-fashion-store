<?php
require __DIR__ . '/inc/boot.php';
require_super_admin();

$types = [
    'accueil'    => 'Page d\'accueil',
    'catalogue'  => 'Catalogue (avec le grand menu de toutes les catégories)',
    'nouveautes' => 'Nouveautés',
    'promos'     => 'Promos / soldes',
    'boutiques'  => 'Notre boutique (localisation)',
    'page'       => 'Une page (À propos, Livraison…)',
    'categorie'  => 'Une catégorie précise',
    'aide'       => 'Aide (menu : Comment commander, Livraison, WhatsApp)',
    'url'        => 'Une autre adresse (lien externe)',
];
$pages = q('SELECT slug, titre FROM pages ORDER BY titre')->fetchAll();
$cats = q('SELECT c.id, c.nom, cp.nom AS parent FROM categories c LEFT JOIN categories cp ON cp.id = c.parent_id WHERE c.supprime_le IS NULL ORDER BY COALESCE(cp.ordre, c.ordre), c.parent_id IS NOT NULL, c.ordre')->fetchAll();

$cibleDepuis = function (string $type, array $src): ?string {
    return match ($type) {
        'page' => trim((string)($src['cible_page'] ?? '')) ?: null,
        'categorie' => ((int)($src['cible_categorie'] ?? 0)) ?: null,
        'url' => trim((string)($src['cible_url'] ?? '')) ?: null,
        default => null,
    };
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    if ($action === 'ajouter' || $action === 'modifier') {
        $type = isset($types[$_POST['type'] ?? '']) ? $_POST['type'] : 'url';
        $lib = mb_substr(trim((string)($_POST['libelle'] ?? '')), 0, 60);
        $cible = $cibleDepuis($type, $_POST);
        $err = null;
        if ($lib === '') $err = 'Le texte du lien est obligatoire.';
        elseif (in_array($type, ['page', 'categorie', 'url'], true) && !$cible) $err = 'Choisissez la destination du lien.';
        elseif ($type === 'url' && !preg_match('#^(https?://|/)#', (string)$cible)) $err = 'L\'adresse doit commencer par https://';
        if ($err) flash('danger', $err);
        else {
            $vals = [$lib, $type, $cible, isset($_POST['nouvel_onglet']) ? 1 : 0, isset($_POST['surligne']) ? 1 : 0];
            if ($action === 'modifier') q('UPDATE menu_liens SET libelle=?, type=?, cible=?, nouvel_onglet=?, surligne=? WHERE id=?', [...$vals, $id]);
            else q('INSERT INTO menu_liens (libelle, type, cible, nouvel_onglet, surligne, ordre) VALUES (?,?,?,?,?,?)', [...$vals, (int)q('SELECT COALESCE(MAX(ordre),0)+10 FROM menu_liens')->fetchColumn()]);
            journal($action === 'modifier' ? 'modifier' : 'creer', 'menu', $id ?: null, ['libelle' => $lib]);
            flash('success', 'Menu mis à jour : il est déjà visible sur le site.');
        }
    } elseif ($action === 'actif') {
        q('UPDATE menu_liens SET actif = 1 - actif WHERE id = ?', [$id]);
    } elseif ($action === 'supprimer') {
        q('DELETE FROM menu_liens WHERE id = ?', [$id]);
        flash('success', 'Lien supprimé du menu.');
    } elseif ($action === 'monter' || $action === 'descendre') {
        $all = array_map('intval', q('SELECT id FROM menu_liens ORDER BY ordre, id')->fetchAll(PDO::FETCH_COLUMN));
        $i = array_search($id, $all, true); $j = $action === 'monter' ? $i - 1 : $i + 1;
        if ($i !== false && isset($all[$j])) [$all[$i], $all[$j]] = [$all[$j], $all[$i]];
        foreach ($all as $k => $mid) q('UPDATE menu_liens SET ordre = ? WHERE id = ?', [($k + 1) * 10, $mid]);
    }
    redirect(admin_url('menu-site.php'));
}

$rows = q('SELECT * FROM menu_liens ORDER BY ordre, id')->fetchAll();
$edit = isset($_GET['id']) ? q('SELECT * FROM menu_liens WHERE id = ?', [(int)$_GET['id']])->fetch() : null;
$pageTitle = 'Menu du site';
require __DIR__ . '/inc/layout-top.php';

$cibleTexte = function (array $l) use ($types, $pages, $cats): string {
    if ($l['type'] === 'page') { foreach ($pages as $p) if ($p['slug'] === $l['cible']) return 'Page « ' . $p['titre'] . ' »'; return 'Page introuvable'; }
    if ($l['type'] === 'categorie') { foreach ($cats as $c) if ((int)$c['id'] === (int)$l['cible']) return 'Catégorie « ' . ($c['parent'] ? $c['parent'] . ' › ' : '') . $c['nom'] . ' »'; return 'Catégorie introuvable'; }
    if ($l['type'] === 'url') return (string)$l['cible'];
    return $types[$l['type']];
};
?>
<p class="text-secondary">Les liens de la barre de navigation du site, dans l'ordre affiché. Sur téléphone, ils apparaissent dans le menu ☰.</p>
<div class="row g-4">
  <div class="col-lg-7">
    <div class="panel p-0"><div class="table-responsive">
      <table class="table align-middle mb-0">
        <thead><tr><th>Lien</th><th>Destination</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $i => $l): ?>
          <tr class="<?= $l['actif'] ? '' : 'opacity-50' ?>">
            <td class="fw-semibold<?= $l['surligne'] ? ' text-danger' : '' ?>"><?= h($l['libelle']) ?></td>
            <td class="small text-secondary"><?= h($cibleTexte($l)) ?></td>
            <td class="text-end"><div class="d-inline-flex gap-1">
              <form method="post" class="d-inline-flex gap-1"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $l['id'] ?>">
                <button name="action" value="monter" class="btn btn-sm btn-light" <?= $i === 0 ? 'disabled' : '' ?> aria-label="Monter"><?= icon('up', 16) ?></button>
                <button name="action" value="descendre" class="btn btn-sm btn-light" <?= $i === count($rows) - 1 ? 'disabled' : '' ?> aria-label="Descendre"><?= icon('down', 16) ?></button>
                <button name="action" value="actif" class="btn btn-sm btn-outline-secondary"><?= $l['actif'] ? 'Masquer' : 'Afficher' ?></button>
              </form>
              <a class="btn btn-sm btn-outline-dark" href="?id=<?= $l['id'] ?>" aria-label="Modifier"><?= icon('edit', 16) ?></a>
              <form method="post" data-confirm="Supprimer le lien « <?= h($l['libelle']) ?> » ?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $l['id'] ?>"><button name="action" value="supprimer" class="btn btn-sm btn-outline-danger" aria-label="Supprimer"><?= icon('trash', 16) ?></button></form>
            </div></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div></div>
  </div>
  <div class="col-lg-5">
    <form method="post" class="panel" id="menuForm">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="<?= $edit ? 'modifier' : 'ajouter' ?>"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
      <h2 class="panel-title"><?= $edit ? 'Modifier le lien' : 'Ajouter un lien' ?></h2>
      <div class="mb-3"><label class="form-label" for="libelle">Texte affiché</label><input class="form-control" id="libelle" name="libelle" maxlength="60" required value="<?= h($edit['libelle'] ?? '') ?>" placeholder="ex. Fêtes de fin d'année"></div>
      <div class="mb-3"><label class="form-label" for="type">Mène vers</label>
        <select class="form-select" id="type" name="type"><?php foreach ($types as $k => $l): ?><option value="<?= $k ?>"<?= selected(($edit['type'] ?? 'page') === $k) ?>><?= h($l) ?></option><?php endforeach; ?></select></div>
      <div class="mb-3" data-for="page"><label class="form-label" for="cible_page">Page</label>
        <select class="form-select" id="cible_page" name="cible_page"><?php foreach ($pages as $p): ?><option value="<?= h($p['slug']) ?>"<?= selected(($edit['cible'] ?? '') === $p['slug']) ?>><?= h($p['titre']) ?></option><?php endforeach; ?></select></div>
      <div class="mb-3" data-for="categorie"><label class="form-label" for="cible_categorie">Catégorie</label>
        <select class="form-select" id="cible_categorie" name="cible_categorie"><?php foreach ($cats as $c): ?><option value="<?= $c['id'] ?>"<?= selected((int)($edit['cible'] ?? 0) === (int)$c['id']) ?>><?= h($c['parent'] ? '— ' . $c['nom'] . ' (' . $c['parent'] . ')' : $c['nom']) ?></option><?php endforeach; ?></select></div>
      <div class="mb-3" data-for="url"><label class="form-label" for="cible_url">Adresse</label><input class="form-control" id="cible_url" name="cible_url" value="<?= h(($edit['type'] ?? '') === 'url' ? $edit['cible'] : '') ?>" placeholder="https://…">
        <div class="form-check mt-2"><input class="form-check-input" type="checkbox" id="nouvel_onglet" name="nouvel_onglet" value="1"<?= checked((bool)($edit['nouvel_onglet'] ?? 0)) ?>><label class="form-check-label" for="nouvel_onglet">Ouvrir dans un nouvel onglet</label></div></div>
      <div class="form-check mb-3"><input class="form-check-input" type="checkbox" id="surligne" name="surligne" value="1"<?= checked((bool)($edit['surligne'] ?? 0)) ?>><label class="form-check-label" for="surligne">Mettre en couleur (ex. Promos)</label></div>
      <button class="btn btn-dark"><?= $edit ? 'Enregistrer' : 'Ajouter au menu' ?></button>
      <?php if ($edit): ?><a class="btn btn-light" href="<?= h(admin_url('menu-site.php')) ?>">Annuler</a><?php endif; ?>
    </form>
  </div>
</div>
<script>
(function () {
  var t = document.getElementById('type');
  var sync = function () { document.querySelectorAll('#menuForm [data-for]').forEach(function (b) { b.hidden = b.getAttribute('data-for') !== t.value; }); };
  t.addEventListener('change', sync); sync();
})();
</script>
<?php require __DIR__ . '/inc/layout-bottom.php';
