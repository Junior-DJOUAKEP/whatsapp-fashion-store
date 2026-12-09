<?php
require __DIR__ . '/inc/boot.php';
require_super_admin();
require_once INC_PATH . '/backup.php';

$zipOk = class_exists('ZipArchive');
$errors = [];
if (post_too_large()) $errors[] = 'Le fichier envoyé est trop lourd pour le serveur. ' . upload_limits_text() . ' Astuce : utilisez plutôt une sauvegarde déjà présente sur le serveur (liste ci-dessous).';

/** Vérifie le mot de passe de l'administratrice avant une action sensible. */
function confirm_password(): bool
{
    $hash = q('SELECT mot_de_passe FROM admins WHERE id = ?', [current_admin()['id']])->fetchColumn();
    return password_verify((string)($_POST['mot_de_passe'] ?? ''), (string)$hash);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$errors) {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');
    @set_time_limit(300);
    $tmpUpload = null;

    try {
        // --- télécharger tout de suite
        if ($action === 'telecharger_sql' || $action === 'telecharger_complete') {
            $type = $action === 'telecharger_complete' && $zipOk ? 'complete' : 'base';
            $file = backup_create($type, 'manuelle');
            journal('sauvegarde', 'base', null, ['type' => $type, 'fichier' => $file]);
            $path = backup_path($file);
            header('Content-Type: ' . (str_ends_with($file, '.zip') ? 'application/zip' : 'application/sql'));
            header('Content-Disposition: attachment; filename="sauvegarde-' . slugify(setting('nom_boutique', 'site')) . '-' . $file . '"');
            header('Content-Length: ' . filesize($path));
            readfile($path);
            exit;
        }
        // --- garder une copie sur le serveur
        if ($action === 'creer') {
            $file = backup_create(($_POST['type'] ?? '') === 'base' || !$zipOk ? 'base' : 'complete', 'manuelle');
            journal('sauvegarde', 'base', null, ['fichier' => $file]);
            flash('success', 'Sauvegarde enregistrée sur le serveur.');
            redirect(admin_url('sauvegarde.php'));
        }
        // --- télécharger une copie existante
        if ($action === 'download' && ($path = backup_path((string)($_POST['fichier'] ?? '')))) {
            header('Content-Type: ' . (str_ends_with($path, '.zip') ? 'application/zip' : 'application/sql'));
            header('Content-Disposition: attachment; filename="sauvegarde-' . slugify(setting('nom_boutique', 'site')) . '-' . basename($path) . '"');
            header('Content-Length: ' . filesize($path));
            readfile($path);
            exit;
        }
        // --- supprimer une copie
        if ($action === 'supprimer' && ($path = backup_path((string)($_POST['fichier'] ?? '')))) {
            @unlink($path);
            flash('success', 'Sauvegarde supprimée.');
            redirect(admin_url('sauvegarde.php'));
        }
        // --- sauvegarde mensuelle par e-mail : réglages / essai
        if ($action === 'email_reglages' || $action === 'email_essai') {
            $adr = trim((string)($_POST['backup_email_adresse'] ?? ''));
            if ($adr !== '' && !filter_var($adr, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Adresse e-mail invalide.');
            $actif = !empty($_POST['backup_email_actif']) ? '1' : '0';
            if ($actif === '1' && $adr === '') throw new RuntimeException('Indiquez l\'adresse qui recevra la sauvegarde.');
            q("UPDATE parametres SET valeur = ? WHERE cle = 'backup_email_actif'", [$actif]);
            q("UPDATE parametres SET valeur = ? WHERE cle = 'backup_email_adresse'", [$adr]);
            q("UPDATE parametres SET valeur = ? WHERE cle = 'backup_email_jour'", [(string)max(1, min(28, (int)($_POST['backup_email_jour'] ?? 1)))]);
            q("UPDATE parametres SET valeur = ? WHERE cle = 'backup_email_type'", [($_POST['backup_email_type'] ?? '') === 'base' ? 'base' : 'complete']);
            settings(true);
            journal('modifier', 'parametres', null, ['sauvegarde_email' => $actif, 'adresse' => $adr]);
            if ($action === 'email_essai') {
                [$ok, $msg] = backup_email_envoyer(true);
                if (!$ok) throw new RuntimeException($msg);
                flash('success', $msg . (APP_ENV !== 'production' ? ' (Mode essai sur ordinateur : l\'envoi est seulement noté dans includes/logs/mails.log ; il partira vraiment une fois le site en ligne.)' : ' Vérifiez votre boîte de réception (et les spams).'));
            } else {
                flash('success', $actif === '1' ? 'Sauvegarde mensuelle activée.' : 'Réglages enregistrés (envoi mensuel désactivé).');
            }
            redirect(admin_url('sauvegarde.php#email'));
        }
        // --- restaurer (copie du serveur ou fichier envoyé)
        if ($action === 'restaurer_serveur' || $action === 'restaurer_fichier') {
            if (!confirm_password()) throw new RuntimeException('Mot de passe incorrect : restauration annulée.');
            if ($action === 'restaurer_serveur') {
                $path = backup_path((string)($_POST['fichier'] ?? ''));
                if (!$path) throw new RuntimeException('Sauvegarde introuvable.');
            } else {
                $f = uploaded_files($_FILES['fichier'] ?? null)[0] ?? null;
                if (!$f) throw new RuntimeException('Choisissez le fichier de sauvegarde (.zip ou .sql).');
                if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Envoi du fichier impossible : ' . upload_error_message((int)$f['error']) . '. ' . upload_limits_text());
                $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
                if (!in_array($ext, ['zip', 'sql'], true)) throw new RuntimeException('Format refusé : seuls les fichiers .zip et .sql de sauvegarde sont acceptés.');
                $tmpUpload = backup_dir() . '/' . date('Y-m-d_H-i-s') . '_importee_' . ($ext === 'zip' ? 'complete' : 'base') . '.' . $ext;
                if (!move_uploaded_file($f['tmp_name'], $tmpUpload)) throw new RuntimeException('Impossible d\'enregistrer le fichier envoyé.');
                $path = $tmpUpload;
            }
            backup_verifier($path);   // rien n'est touché si le fichier n'est pas valable
            $avecPhotos = !empty($_POST['avec_photos']);
            $qui = current_admin();
            // filet de sécurité : copie de l'état actuel juste avant
            $securite = backup_create($zipOk && $avecPhotos ? 'complete' : 'base', 'securite');
            $res = backup_restore($path, $avecPhotos);

            // le journal et les comptes viennent d'être remplacés par ceux de la sauvegarde
            q('INSERT INTO journal_activite (admin_id, action, entite, details, ip) VALUES (NULL, ?, ?, ?, ?)',
              ['restaurer', 'base', json_encode(['fichier' => basename($path), 'par' => $qui['nom'] ?? '', 'photos' => $res['photos'], 'copie_securite' => $securite], JSON_UNESCAPED_UNICODE), client_ip()]);
            admin_logout();
            flash('success', 'Restauration terminée (' . $res['photos'] . ' photo(s) remise(s)). Une copie de l\'état précédent a été gardée sur le serveur. Reconnectez-vous avec un compte de la sauvegarde.');
            redirect(admin_url('connexion.php'));
        }
    } catch (Throwable $e) {
        if ($tmpUpload && is_file($tmpUpload)) @unlink($tmpUpload);   // fichier refusé : on ne le garde pas
        error_log('Sauvegarde/restauration : ' . $e->getMessage());
        $errors[] = $e instanceof RuntimeException ? $e->getMessage() : 'Erreur pendant l\'opération : ' . $e->getMessage();
    }
}

$liste = backup_list();
$origines = ['mensuelle' => ['Envoi e-mail', 'success'], 'manuelle' => ['Manuelle', 'dark'], 'auto' => ['Automatique', 'secondary'], 'securite' => ['Avant restauration', 'warning'], 'importee' => ['Fichier importé', 'info']];
$taille = fn(int $o) => $o > 1048576 ? number_format($o / 1048576, 1, ',', ' ') . ' Mo' : max(1, (int)round($o / 1024)) . ' Ko';
$nbPhotos = 0; $poids = 0;
if (is_dir(ROOT_PATH . '/uploads')) foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(ROOT_PATH . '/uploads', FilesystemIterator::SKIP_DOTS)) as $f) if ($f->isFile()) { $nbPhotos++; $poids += $f->getSize(); }

$pageTitle = 'Sauvegarde et restauration';
require __DIR__ . '/inc/layout-top.php';
foreach ($errors as $e): ?><div class="alert alert-danger"><?= h($e) ?></div><?php endforeach; ?>

<div class="row g-4">
  <div class="col-xl-6">
    <section class="panel h-100">
      <h2 class="panel-title">1. Sauvegarder</h2>
      <p class="small text-secondary">Conseillé : une fois par semaine, en gardant le fichier sur un ordinateur ou une clé USB. Photos actuelles : <?= $nbPhotos ?> fichier(s), <?= $taille($poids) ?>.</p>
      <form method="post" class="d-grid gap-2 mb-3">
        <?= csrf_field() ?>
        <?php if ($zipOk): ?><button class="btn btn-dark" name="action" value="telecharger_complete"><?= icon('download', 16) ?> Télécharger une sauvegarde complète (base + photos)</button><?php endif; ?>
        <button class="btn btn-outline-dark" name="action" value="telecharger_sql"><?= icon('download', 16) ?> Télécharger la base seule</button>
      </form>
      <form method="post" class="d-flex flex-wrap gap-2 align-items-center">
        <?= csrf_field() ?><input type="hidden" name="action" value="creer">
        <select class="form-select w-auto" name="type" aria-label="Type de sauvegarde"><?php if ($zipOk): ?><option value="complete">Complète</option><?php endif; ?><option value="base">Base seule</option></select>
        <button class="btn btn-light border">Garder une copie sur le serveur</button>
      </form>
      <p class="small text-secondary mt-3 mb-0">Le site fait aussi <strong>une sauvegarde automatique de la base chaque jour</strong> (les <?= BACKUP_KEEP_AUTO ?> dernières sont gardées), et une copie de sécurité avant chaque restauration.</p>
      <?php if (!$zipOk): ?><p class="small text-warning mt-2 mb-0">L'extension ZIP n'est pas activée : les photos ne sont pas incluses. Sauvegardez le dossier uploads/ via le Gestionnaire de fichiers de cPanel.</p><?php endif; ?>
    </section>
  </div>

  <div class="col-xl-6">
    <section class="panel h-100">
      <h2 class="panel-title">2. Restaurer depuis un fichier</h2>
      <div class="alert alert-warning small"><strong>Attention :</strong> la restauration <strong>remplace tout le contenu actuel</strong> (articles, catégories, commandes, comptes, réglages) par celui de la sauvegarde. Une copie de l'état actuel est faite automatiquement juste avant.</div>
      <form method="post" enctype="multipart/form-data" data-confirm="Remplacer TOUT le contenu actuel du site par cette sauvegarde ?">
        <?= csrf_field() ?><input type="hidden" name="action" value="restaurer_fichier">
        <label class="form-label" for="fichier">Fichier de sauvegarde (.zip ou .sql)</label>
        <input class="form-control mb-2" type="file" id="fichier" name="fichier" accept=".zip,.sql" required>
        <div class="form-check mb-3"><input class="form-check-input" type="checkbox" id="ap1" name="avec_photos" value="1" checked><label class="form-check-label" for="ap1">Remettre aussi les photos (si le fichier est une sauvegarde complète)</label></div>
        <label class="form-label" for="mdp1">Votre mot de passe, pour confirmer</label>
        <input class="form-control mb-3" type="password" id="mdp1" name="mot_de_passe" autocomplete="current-password" required>
        <button class="btn btn-danger"><?= icon('restore', 16) ?> Restaurer ce fichier</button>
        <p class="small text-secondary mt-2 mb-0"><?= h(upload_limits_text()) ?></p>
      </form>
    </section>
  </div>

  <div class="col-12">
    <section class="panel" id="email">
      <h2 class="panel-title"><?= icon('mail', 18) ?> Sauvegarde mensuelle par e-mail</h2>
      <p class="small text-secondary">Chaque mois, le site vous envoie une sauvegarde en pièce jointe. Ainsi, même si l'hébergement a un problème, une copie est en sécurité dans votre boîte e-mail.</p>
      <?php $dernier = setting('backup_email_dernier'); ?>
      <form method="post" class="row g-3 align-items-end" style="max-width:900px">
        <?= csrf_field() ?>
        <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="bea" name="backup_email_actif" value="1"<?= checked(setting('backup_email_actif') === '1') ?>><label class="form-check-label fw-semibold" for="bea">Envoyer automatiquement chaque mois</label></div></div>
        <div class="col-md-5"><label class="form-label" for="bead">Adresse de réception</label><input class="form-control" type="email" id="bead" name="backup_email_adresse" value="<?= h(setting('backup_email_adresse') ?: setting('email_contact', '')) ?>" placeholder="ex. boutique@gmail.com"></div>
        <div class="col-6 col-md-2"><label class="form-label" for="bej">Jour du mois</label><input class="form-control" type="number" min="1" max="28" id="bej" name="backup_email_jour" value="<?= setting_int('backup_email_jour', 1) ?>"></div>
        <div class="col-6 col-md-5"><label class="form-label" for="bet">Contenu</label>
          <select class="form-select" id="bet" name="backup_email_type">
            <option value="complete"<?= selected(setting('backup_email_type', 'complete') !== 'base') ?>>Complète (base + photos) — base seule si plus de 20 Mo</option>
            <option value="base"<?= selected(setting('backup_email_type') === 'base') ?>>Base de données seule (fichier léger)</option>
          </select></div>
        <div class="col-12 d-flex flex-wrap gap-2">
          <button class="btn btn-dark" name="action" value="email_reglages">Enregistrer</button>
          <button class="btn btn-outline-dark" name="action" value="email_essai">Enregistrer et envoyer un essai maintenant</button>
        </div>
      </form>
      <p class="small text-secondary mt-3 mb-0">Dernier envoi mensuel : <strong><?= $dernier ? h(date('d/m/Y à H:i', strtotime($dernier))) : 'aucun pour l\'instant' ?></strong>.
        L'envoi part le jour choisi, à la première ouverture de l'espace pro (ou par la tâche automatique quotidienne si elle est réglée dans cPanel). Photos actuelles : <?= $taille($poids) ?><?= $poids > BACKUP_EMAIL_MAX_OCTETS ? ' : trop lourd pour un e-mail, la base seule sera envoyée' : '' ?>.</p>
    </section>
  </div>

  <div class="col-12">
    <section class="panel">
      <h2 class="panel-title">3. Sauvegardes enregistrées sur le serveur</h2>
      <?php if (!$liste): ?>
        <p class="text-secondary mb-0">Aucune pour l'instant. La première sauvegarde automatique sera faite à la prochaine ouverture du tableau de bord.</p>
      <?php else: ?>
      <div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Date</th><th>Origine</th><th>Contenu</th><th class="text-end">Taille</th><th class="text-end">Actions</th></tr></thead>
        <tbody>
        <?php foreach ($liste as $b): [$ol, $oc] = $origines[$b['origine']] ?? [$b['origine'], 'light']; ?>
          <tr>
            <td class="text-nowrap"><?= h(date('d/m/Y à H:i', $b['date'])) ?></td>
            <td><span class="badge text-bg-<?= $oc ?>"><?= h($ol) ?></span></td>
            <td class="small"><?= $b['type'] === 'complete' ? 'Base + photos' : 'Base seule' ?></td>
            <td class="text-end small text-nowrap"><?= $taille($b['taille']) ?></td>
            <td class="text-end">
              <div class="d-inline-flex flex-wrap gap-1 justify-content-end">
                <form method="post"><?= csrf_field() ?><input type="hidden" name="fichier" value="<?= h($b['fichier']) ?>"><button class="btn btn-sm btn-light border" name="action" value="download" aria-label="Télécharger"><?= icon('download', 16) ?></button></form>
                <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#restoreModal" data-fichier="<?= h($b['fichier']) ?>" data-label="<?= h(date('d/m/Y à H:i', $b['date'])) ?>" data-complete="<?= $b['type'] === 'complete' ? 1 : 0 ?>"><?= icon('restore', 16) ?> Restaurer</button>
                <form method="post" data-confirm="Supprimer cette sauvegarde du serveur ?"><?= csrf_field() ?><input type="hidden" name="fichier" value="<?= h($b['fichier']) ?>"><button class="btn btn-sm btn-light border" name="action" value="supprimer" aria-label="Supprimer"><?= icon('trash', 16) ?></button></form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <?php endif; ?>
    </section>
  </div>
</div>

<div class="modal fade" id="restoreModal" tabindex="-1" aria-labelledby="restoreTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" class="modal-content" data-confirm="Remplacer TOUT le contenu actuel du site par cette sauvegarde ?">
      <?= csrf_field() ?><input type="hidden" name="action" value="restaurer_serveur"><input type="hidden" name="fichier" id="rFichier">
      <div class="modal-header"><h2 class="modal-title h5" id="restoreTitle">Restaurer la sauvegarde du <span id="rLabel"></span></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button></div>
      <div class="modal-body">
        <div class="alert alert-warning small mb-3">Tout le contenu actuel sera remplacé par celui de cette sauvegarde. Une copie de sécurité de l'état actuel est faite juste avant.</div>
        <div class="form-check mb-3" id="rPhotosWrap"><input class="form-check-input" type="checkbox" id="rPhotos" name="avec_photos" value="1" checked><label class="form-check-label" for="rPhotos">Remettre aussi les photos</label></div>
        <label class="form-label" for="mdp2">Votre mot de passe, pour confirmer</label>
        <input class="form-control" type="password" id="mdp2" name="mot_de_passe" autocomplete="current-password" required>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Annuler</button><button class="btn btn-danger">Restaurer</button></div>
    </form>
  </div>
</div>
<?php
$extraScripts = '<script>
document.getElementById("restoreModal").addEventListener("show.bs.modal", function (e) {
  var b = e.relatedTarget;
  document.getElementById("rFichier").value = b.getAttribute("data-fichier");
  document.getElementById("rLabel").textContent = b.getAttribute("data-label");
  var c = b.getAttribute("data-complete") === "1";
  document.getElementById("rPhotosWrap").hidden = !c; document.getElementById("rPhotos").checked = c;
  setTimeout(function () { document.getElementById("mdp2").focus(); }, 300);
});
</script>';
require __DIR__ . '/inc/layout-bottom.php';
