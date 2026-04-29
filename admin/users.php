<?php
/**
 * Khetla — Admin: Users Management
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/lang.php';
require_once __DIR__ . '/../includes/layout.php';

$user    = auth_required(['admin']);
$myTenant = current_tenant();

$filterTenant = isset($_GET['tenant']) ? (int)$_GET['tenant'] : null;

// Handle role update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_role'])) {
    csrf_check();
    $uid  = (int)$_POST['user_id'];
    $role = $_POST['new_role'] ?? '';
    $allowed = ['owner','assistant','supplier','admin'];
    if (in_array($role,$allowed) && $uid !== $user['id']) {
        db()->prepare("UPDATE users SET role=? WHERE id=?")->execute([$role,$uid]);
        flash('success','User role updated.');
    }
    header('Location: /khetla/admin/users.php' . ($filterTenant?'?tenant='.$filterTenant:'')); exit;
}

$sql = "SELECT u.*, t.name as tenant_name FROM users u JOIN tenants t ON t.id=u.tenant_id WHERE 1=1";
$params = [];
if ($filterTenant) { $sql .= " AND u.tenant_id=?"; $params[] = $filterTenant; }
$sql .= " ORDER BY t.name, u.name";
$stmt = db()->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();

$tenants = db()->query("SELECT * FROM tenants ORDER BY name")->fetchAll();

layout_open('User Management', $user, 'admin', get_unread_alerts($myTenant));
?>

<div class="page-header">
  <div>
    <h1>👥 User Management</h1>
    <p class="page-subtitle">Manage user accounts and role assignments across all tenants</p>
  </div>
  <a href="/khetla/admin/index.php" class="btn btn-ghost">← Admin</a>
</div>

<!-- Tenant filter -->
<div style="display:flex;gap:.5rem;margin-bottom:1.25rem;flex-wrap:wrap;">
  <a href="/khetla/admin/users.php" class="btn btn-sm <?= !$filterTenant?'btn-primary':'btn-ghost' ?>">All Tenants</a>
  <?php foreach ($tenants as $t): ?>
  <a href="?tenant=<?= $t['id'] ?>" class="btn btn-sm <?= $filterTenant==$t['id']?'btn-primary':'btn-ghost' ?>">
    <?= e($t['name']) ?>
  </a>
  <?php endforeach; ?>
</div>

<div class="card">
  <div class="table-wrap">
    <table class="data-table">
      <thead><tr><th>Name</th><th>Email</th><th>Phone</th><th>Tenant</th><th>Role</th><th>Joined</th><th>Actions</th></tr></thead>
      <tbody>
        <?php foreach ($users as $u):
          $roleColors = ['owner'=>'accent','assistant'=>'info','supplier'=>'success','admin'=>'danger'];
        ?>
        <tr>
          <td style="font-weight:600;"><?= e($u['name']) ?></td>
          <td style="font-size:.82rem;"><?= e($u['email']) ?></td>
          <td class="text-muted" style="font-size:.82rem;"><?= e($u['phone']??'—') ?></td>
          <td style="font-size:.82rem;"><?= e($u['tenant_name']) ?></td>
          <td><span class="badge badge-<?= $roleColors[$u['role']]??'muted' ?>"><?= ucfirst($u['role']) ?></span></td>
          <td class="text-muted" style="font-size:.78rem;"><?= date_label($u['created_at']) ?></td>
          <td>
            <?php if ($u['id'] !== $user['id']): ?>
            <form method="POST" style="display:flex;gap:.4rem;align-items:center;">
              <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
              <input type="hidden" name="update_role" value="1">
              <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
              <select name="new_role" class="form-control" style="height:30px;font-size:.78rem;padding:.15rem .5rem;">
                <?php foreach (['owner','assistant','supplier','admin'] as $r): ?>
                <option value="<?= $r ?>" <?= $u['role']===$r?'selected':'' ?>><?= ucfirst($r) ?></option>
                <?php endforeach; ?>
              </select>
              <button type="submit" class="btn btn-primary btn-sm">Save</button>
            </form>
            <?php else: ?>
            <span class="text-muted" style="font-size:.78rem;">(you)</span>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php layout_close(); ?>
