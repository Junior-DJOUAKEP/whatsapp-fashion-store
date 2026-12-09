<?php
require __DIR__ . '/inc/boot.php';
require_permission('bannieres.gerer');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    $b = q('SELECT * FROM bannieres WHERE id = ?', [$id])->fetch();
    if ($b) {
        switch ($_POST['action'] ?? '') {
            case 'actif': q('UPDATE bannieres SET actif = 1 - actif WHERE id = ?', [$id]); break;
            case 'monter':
            case 'descendre':
                $all = q('SELECT id FROM bannieres ORDER BY ordre, id')->fetchAll(PDO::FETCH_COLUMN);
                $i = array_search($id, array_map('intval', $all), true);
                $j = $_POST['action'] === 'monter' ? $i - 1 : $i + 1;
                if ($i !== false && isset($all[$j])) { [$all[$i], $all[$j]] = [$all[$j], $all[$i]]; }
                foreach ($all as $k => $bid) q('UPDATE bannieres SET ordre = ? WHERE id = ?', [$k * 10, $bid]);
                break;
            case 'supprimer':
                delete_upload($b['image']); delete_upload($b['image_mobile']);
                q('DELETE FROM bannieres WHERE id = ?', [$id]);
                journal('supprimer', 'banniere', $id, ['titre' => $b['titre']]);
                flash('success', 'Bannière supprimée.');
                break;
        }
    }
    redirect(admin_url('bannieres.php'));
}

$rows = q('SELECT * FROM bannieres ORDER BY ordre, id')->fetchAll();
$etat = function (array $b): array {
    if (!$b['actif']) return ['Désactivée', 'secondary'];
    if ($b['date_debut'] && strtotime($b['date_debut']) > time()) return ['Programmée', 'info'];
    if ($b['date_fin'] && strtotime($b['date_fin']) < time()) return ['Terminée', 'secondary'];
    return ['En ligne', 'success'];
};

$pageTitle = 'Bannières de l\'accueil';
require __DIR__ . '/inc/layout-top.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <p class="text-secondary mb-0">Le grand carrousel en haut de l'accueil. Programmez une date de fin : la bannière disparaît toute seule.</p>
  <a href="<?= h(admin_url('banniere-edit.php')) ?>" class="btn btn-dark"><?= icon('plus', 16) ?> Nouvelle bannière</a>
</div>
<?php if (!$rows): ?>
  <div class="panel text-center py-5 text-secondary">Aucune bannière. Sans bannière, l'accueil affiche un bandeau de présentation avec le logo.</div>
<?php else: foreach ($rows as $i => $b): [$el, $ec] = $etat($b); ?>
  <section class="panel mb-3">
    <div class="row g-3 align-items-center">
      <div class="col-md-4"><img src="<?= h(url($b['image'])) ?>" alt="" class="w-100 rounded-3" style="aspect-ratio:16/6;object-fit:cover"></div>
      <div class="col-md-4">
        <span class="badge text-bg-<?= $ec ?> mb-1"><?= $el ?></span>
        <p class="fw-semibold mb-1"><?= h($b['titre'] ?: '(sans titre)') ?></p>
        <p class="small text-secondary mb-0"><?= $b['date_debut'] ? 'Du ' . h(date('d/m/Y H:i', strtotime($b['date_debut']))) . ' ' : '' ?><?= $b['date_fin'] ? 'jusqu\'au ' . h(date('d/m/Y H:i', strtotime($b['date_fin']))) : 'Sans date de fin' ?></p>
      </div>
      <div class="col-md-4 d-flex flex-wrap gap-1 justify-content-md-end">
        <form method="post" class="d-inline-flex gap-1"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $b['id'] ?>">
          <button name="action" value="monter" class="btn btn-sm btn-light" <?= $i === 0 ? 'disabled' : '' ?> aria-label="Monter"><?= icon('up', 16) ?></button>
          <button name="action" value="descendre" class="btn btn-sm btn-light" <?= $i === count($rows) - 1 ? 'disabled' : '' ?> aria-label="Descendre"><?= icon('down', 16) ?></button>
          <button name="action" value="actif" class="btn btn-sm btn-outline-secondary"><?= $b['actif'] ? 'Désactiver' : 'Activer' ?></button>
        </form>
        <a class="btn btn-sm btn-outline-dark" href="<?= h(admin_url('banniere-edit.php?id=' . $b['id'])) ?>"><?= icon('edit', 16) ?> Modifier</a>
        <form method="post" data-confirm="Supprimer définitivement cette bannière ?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $b['id'] ?>">
          <button name="action" value="supprimer" class="btn btn-sm btn-outline-danger" aria-label="Supprimer"><?= icon('trash', 16) ?></button></form>
      </div>
    </div>
  </section>
<?php endforeach; endif; ?>
<?php require __DIR__ . '/inc/layout-bottom.php';
