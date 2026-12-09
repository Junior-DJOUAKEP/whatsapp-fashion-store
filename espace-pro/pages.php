<?php
require __DIR__ . '/inc/boot.php';
require_permission('pages.gerer');

$proteges = ['a-propos', 'livraison', 'comment-commander'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    $pg = q('SELECT * FROM pages WHERE id = ?', [$id])->fetch();
    if ($pg && ($_POST['action'] ?? '') === 'actif') q('UPDATE pages SET actif = 1 - actif WHERE id = ?', [$id]);
    if ($pg && ($_POST['action'] ?? '') === 'supprimer' && !in_array($pg['slug'], $proteges, true)) {
        q('DELETE FROM pages WHERE id = ?', [$id]);
        journal('supprimer', 'page', $id, ['titre' => $pg['titre']]);
        flash('success', 'Page supprimée.');
    }
    redirect(admin_url('pages.php'));
}
$rows = q('SELECT id, slug, titre, actif, updated_at, CHAR_LENGTH(COALESCE(contenu, "")) AS taille FROM pages ORDER BY id')->fetchAll();

$pageTitle = 'Pages du site';
require __DIR__ . '/inc/layout-top.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <p class="text-secondary mb-0">Pages d'information reliées depuis le pied de page du site.</p>
  <a href="<?= h(admin_url('page-edit.php')) ?>" class="btn btn-dark"><?= icon('plus', 16) ?> Nouvelle page</a>
</div>
<div class="panel p-0"><div class="table-responsive">
  <table class="table align-middle mb-0">
    <thead><tr><th>Page</th><th class="d-none d-md-table-cell">Dernière modification</th><th>État</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><span class="fw-semibold"><?= h($r['titre']) ?></span><?php if ($r['slug'] === 'a-propos'): ?> <span class="badge text-bg-light border">page en sections</span><?php elseif (!$r['taille']): ?> <span class="badge text-bg-warning">vide</span><?php endif; ?>
          <?php if (in_array($r['slug'], ['livraison', 'comment-commander'], true)): ?><div class="small text-secondary">Les blocs illustrés (étapes, tarifs, paiements, boutiques) sont automatiques ; votre texte s'affiche en dessous.</div><?php endif; ?>
          <div class="small"><a href="<?= h(url('page.php?p=' . $r['slug'])) ?>" target="_blank" rel="noopener">page.php?p=<?= h($r['slug']) ?></a></div></td>
        <td class="d-none d-md-table-cell small"><?= $r['updated_at'] ? h(date('d/m/Y H:i', strtotime($r['updated_at']))) : '—' ?></td>
        <td><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $r['id'] ?>"><button name="action" value="actif" class="btn btn-sm <?= $r['actif'] ? 'btn-outline-success' : 'btn-outline-secondary' ?>"><?= $r['actif'] ? 'En ligne' : 'Masquée' ?></button></form></td>
        <td class="text-end"><div class="d-inline-flex gap-1">
          <a class="btn btn-sm btn-outline-dark" href="<?= h(admin_url($r['slug'] === 'a-propos' ? 'apropos.php' : 'page-edit.php?id=' . $r['id'])) ?>"><?= icon('edit', 16) ?> Modifier</a>
          <?php if (!in_array($r['slug'], $proteges, true)): ?>
            <form method="post" data-confirm="Supprimer la page « <?= h($r['titre']) ?> » ?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $r['id'] ?>"><button name="action" value="supprimer" class="btn btn-sm btn-outline-danger" aria-label="Supprimer"><?= icon('trash', 16) ?></button></form>
          <?php endif; ?>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div></div>
<?php require __DIR__ . '/inc/layout-bottom.php';
