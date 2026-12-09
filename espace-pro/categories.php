<?php
require __DIR__ . '/inc/boot.php';
require_permission('categories.gerer');

/** Renumérote 10, 20, 30… les catégories d'un même niveau. */
function renumeroter(?int $parentId): void
{
    $ids = q('SELECT id FROM categories WHERE ' . ($parentId ? 'parent_id = ' . (int)$parentId : 'parent_id IS NULL') . ' AND supprime_le IS NULL ORDER BY ordre, nom')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($ids as $i => $id) q('UPDATE categories SET ordre = ? WHERE id = ?', [($i + 1) * 10, $id]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    $cat = q('SELECT * FROM categories WHERE id = ? AND supprime_le IS NULL', [$id])->fetch();
    if ($cat) {
        switch ($_POST['action'] ?? '') {
            case 'visible':
                q('UPDATE categories SET visible = 1 - visible WHERE id = ?', [$id]);
                journal('modifier', 'categorie', $id, ['visible' => $cat['visible'] ? 0 : 1]);
                flash('success', '« ' . $cat['nom'] . ' » est maintenant ' . ($cat['visible'] ? 'masquée' : 'visible') . ' sur le site.');
                break;
            case 'monter':
            case 'descendre':
                $pid = $cat['parent_id'] ? (int)$cat['parent_id'] : null;
                renumeroter($pid);
                $cur = (int)q('SELECT ordre FROM categories WHERE id = ?', [$id])->fetchColumn();
                $op = $_POST['action'] === 'monter' ? '<' : '>';
                $dir = $_POST['action'] === 'monter' ? 'DESC' : 'ASC';
                $voisin = q('SELECT id, ordre FROM categories WHERE ' . ($pid ? 'parent_id = ' . $pid : 'parent_id IS NULL')
                            . " AND supprime_le IS NULL AND ordre $op ? ORDER BY ordre $dir LIMIT 1", [$cur])->fetch();
                if ($voisin) {
                    q('UPDATE categories SET ordre = ? WHERE id = ?', [$voisin['ordre'], $id]);
                    q('UPDATE categories SET ordre = ? WHERE id = ?', [$cur, $voisin['id']]);
                }
                break;
            case 'corbeille':
                categorie_vers_corbeille($id);
                journal('supprimer', 'categorie', $id, ['nom' => $cat['nom']]);
                flash('success', '« ' . $cat['nom'] . ' » a été placée dans la corbeille avec son contenu. Vous pouvez la restaurer pendant ' . setting_int('corbeille_jours', 30) . ' jours.');
                break;
        }
    }
    redirect(admin_url('categories.php'));
}

$rows = q("SELECT c.*,
             (SELECT COUNT(*) FROM produits p WHERE p.categorie_id = c.id AND p.supprime_le IS NULL) AS nb_articles
           FROM categories c WHERE c.supprime_le IS NULL ORDER BY c.ordre, c.nom")->fetchAll();
$univers = array_filter($rows, fn($r) => $r['parent_id'] === null);
$enfants = [];
foreach ($rows as $r) if ($r['parent_id'] !== null) $enfants[$r['parent_id']][] = $r;

$pageTitle = 'Catégories';
require __DIR__ . '/inc/layout-top.php';

$actions = function (array $c, bool $first, bool $last, bool $isRoot) { ?>
  <div class="d-flex flex-wrap gap-1 justify-content-end">
    <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $c['id'] ?>">
      <button name="action" value="monter" class="btn btn-sm btn-light" <?= $first ? 'disabled' : '' ?> aria-label="Monter"><?= icon('up', 16) ?></button>
      <button name="action" value="descendre" class="btn btn-sm btn-light" <?= $last ? 'disabled' : '' ?> aria-label="Descendre"><?= icon('down', 16) ?></button>
      <button name="action" value="visible" class="btn btn-sm <?= $c['visible'] ? 'btn-outline-success' : 'btn-outline-secondary' ?>"><?= $c['visible'] ? 'Visible' : 'Masquée' ?></button>
    </form>
    <?php if ($isRoot): ?><a class="btn btn-sm btn-outline-dark" href="<?= h(admin_url('categorie-edit.php?parent=' . $c['id'])) ?>"><?= icon('plus', 16) ?> Sous-catégorie</a><?php endif; ?>
    <a class="btn btn-sm btn-outline-dark" href="<?= h(admin_url('categorie-edit.php?id=' . $c['id'])) ?>"><?= icon('edit', 16) ?> Modifier</a>
    <form method="post" class="d-inline" data-confirm="Mettre « <?= h($c['nom']) ?> » à la corbeille ? Ses sous-catégories et ses articles y partiront aussi (restaurables).">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= $c['id'] ?>">
      <button name="action" value="corbeille" class="btn btn-sm btn-outline-danger" aria-label="Mettre à la corbeille"><?= icon('trash', 16) ?></button>
    </form>
  </div>
<?php };
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <p class="text-secondary mb-0">Univers (Femme, Homme…) et leurs catégories (Robes, Chemises…). L'ordre ici est l'ordre du menu du site.</p>
  <a href="<?= h(admin_url('categorie-edit.php')) ?>" class="btn btn-dark"><?= icon('plus', 16) ?> Nouvel univers</a>
</div>

<?php if (!$univers): ?>
  <div class="panel text-center py-5">
    <p class="mb-3">Aucune catégorie pour l'instant.</p>
    <a href="<?= h(admin_url('categorie-edit.php')) ?>" class="btn btn-dark">Créer le premier univers (ex. Femme)</a>
  </div>
<?php else: $u = array_values($univers); foreach ($u as $i => $root): $kids = $enfants[$root['id']] ?? []; ?>
  <section class="panel mb-3">
    <div class="d-flex flex-wrap align-items-center gap-3">
      <img src="<?= h(img_url($root['image'])) ?>" alt="" class="cat-thumb">
      <div class="me-auto">
        <h2 class="h5 mb-0"><?= h($root['nom']) ?> <?php if (!$root['visible']): ?><span class="badge text-bg-secondary">Masqué</span><?php endif; ?></h2>
        <p class="small text-secondary mb-0"><?= count($kids) ?> catégorie(s)<?= $root['nb_articles'] ? ' · ' . $root['nb_articles'] . ' article(s) directement dedans' : '' ?></p>
      </div>
      <?php $actions($root, $i === 0, $i === count($u) - 1, true); ?>
    </div>
    <?php if ($kids): ?>
      <ul class="list-unstyled mb-0 mt-3 cat-children">
        <?php foreach ($kids as $j => $k): ?>
          <li class="d-flex flex-wrap align-items-center gap-3 py-2">
            <img src="<?= h(img_url($k['image'])) ?>" alt="" class="cat-thumb sm">
            <div class="me-auto">
              <span class="fw-semibold"><?= h($k['nom']) ?></span>
              <?php if (!$k['visible']): ?><span class="badge text-bg-secondary">Masquée</span><?php endif; ?>
              <span class="small text-secondary d-block"><?= (int)$k['nb_articles'] ?> article(s)</span>
            </div>
            <?php $actions($k, $j === 0, $j === count($kids) - 1, false); ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>
<?php endforeach; endif; ?>
<?php require __DIR__ . '/inc/layout-bottom.php';
