<?php
require_once __DIR__ . '/includes/auth.php';
require_login();
$PAGE_TITLE = 'Guests (CRM)';
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if ($action === 'save_guest') {
        $id = (int)($_POST['id'] ?? 0);
        $data = [
            trim($_POST['first_name']), trim($_POST['last_name']),
            trim($_POST['email'] ?? ''), trim($_POST['phone'] ?? ''),
            trim($_POST['country'] ?? ''), $_POST['loyalty_tier'] ?? 'none',
            isset($_POST['vip']) ? 1 : 0, trim($_POST['preferences'] ?? ''),
        ];
        if ($id) {
            $data[] = $id;
            $pdo->prepare("UPDATE guests SET first_name=?,last_name=?,email=?,phone=?,country=?,loyalty_tier=?,vip=?,preferences=? WHERE id=?")->execute($data);
            flash('Guest profile updated.');
        } else {
            $pdo->prepare("INSERT INTO guests (first_name,last_name,email,phone,country,loyalty_tier,vip,preferences) VALUES (?,?,?,?,?,?,?,?)")->execute($data);
            flash('Guest added to CRM.');
        }
    }
    header('Location: guests.php' . ($id ? "?id=$id" : ''));
    exit;
}

/* Detail view */
$viewId = (int)($_GET['id'] ?? 0);
$viewGuest = null; $history = [];
if ($viewId) {
    $g = $pdo->prepare("SELECT * FROM guests WHERE id=?"); $g->execute([$viewId]);
    $viewGuest = $g->fetch();
    if ($viewGuest) {
        $h = $pdo->prepare("
            SELECT r.*, rt.name room_type, rm.room_number
            FROM reservations r
            JOIN room_types rt ON rt.id=r.room_type_id
            LEFT JOIN rooms rm ON rm.id=r.room_id
            WHERE r.guest_id=? ORDER BY r.check_in DESC");
        $h->execute([$viewId]);
        $history = $h->fetchAll();
    }
}

$guests = $pdo->query("
    SELECT g.*, (SELECT COUNT(*) FROM reservations WHERE guest_id=g.id) AS stays
    FROM guests g ORDER BY g.last_name, g.first_name")->fetchAll();

require __DIR__ . '/includes/header.php';
?>

<?php if ($viewGuest): ?>
    <!-- ===== GUEST PROFILE ===== -->
    <a href="guests.php" class="btn btn-ghost btn-sm" style="margin-bottom:16px">← All guests</a>
    <div class="grid cols-3">
        <div class="card" style="grid-column:span 1">
            <div class="card-body vstack">
                <div class="hstack">
                    <div class="avatar" style="width:56px;height:56px;font-size:22px">
                        <?= e(strtoupper(substr($viewGuest['first_name'],0,1))) ?>
                    </div>
                    <div>
                        <h3><?= e($viewGuest['first_name'].' '.$viewGuest['last_name']) ?>
                            <?php if ($viewGuest['vip']): ?><span class="tag vip">VIP</span><?php endif; ?>
                        </h3>
                        <div class="t-muted"><?= e(humanise($viewGuest['loyalty_tier'])) ?> tier</div>
                    </div>
                </div>
                <hr class="sep">
                <div><span class="t-muted">Email</span><br><?= e($viewGuest['email'] ?: '—') ?></div>
                <div><span class="t-muted">Phone</span><br><?= e($viewGuest['phone'] ?: '—') ?></div>
                <div><span class="t-muted">Country</span><br><?= e($viewGuest['country'] ?: '—') ?></div>
                <div><span class="t-muted">Preferences & requests</span><br><?= e($viewGuest['preferences'] ?: '—') ?></div>
                <button class="btn btn-ghost btn-sm" onclick="editGuest(<?= htmlspecialchars(json_encode($viewGuest), ENT_QUOTES) ?>)">Edit profile</button>
            </div>
        </div>
        <div class="card" style="grid-column:span 2">
            <div class="card-head"><h3>Stay history</h3><span class="tag"><?= count($history) ?> reservations</span></div>
            <div class="table-wrap">
                <table class="data">
                    <thead><tr><th>Code</th><th>Room type</th><th>Room</th><th>Check-in</th><th>Nights</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php foreach ($history as $h): ?>
                        <tr>
                            <td class="mono"><?= e($h['code']) ?></td>
                            <td class="t-muted"><?= e($h['room_type']) ?></td>
                            <td><?= e($h['room_number'] ?? '—') ?></td>
                            <td class="mono"><?= e($h['check_in']) ?></td>
                            <td><?= nights($h['check_in'],$h['check_out']) ?></td>
                            <td><span class="badge <?= status_class($h['status']) ?>"><?= e(humanise($h['status'])) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if(!$history): ?><tr><td colspan="6" class="center t-muted">No stays yet.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php else: ?>
    <!-- ===== GUEST DIRECTORY ===== -->
    <div class="toolbar">
        <div class="search"><input id="gSearch" placeholder="Search name, email, country…" oninput="filterTable('gSearch','gTable')"></div>
        <div class="spacer"></div>
        <button class="btn" onclick="editGuest(null)">+ Add guest</button>
    </div>
    <div class="card">
        <div class="table-wrap">
            <table class="data" id="gTable">
                <thead><tr><th>Name</th><th>Contact</th><th>Country</th><th>Loyalty</th><th>Stays</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($guests as $g): ?>
                    <tr>
                        <td class="t-strong">
                            <?= e($g['first_name'].' '.$g['last_name']) ?>
                            <?php if ($g['vip']): ?><span class="tag vip">VIP</span><?php endif; ?>
                        </td>
                        <td class="t-muted"><?= e($g['email'] ?: $g['phone'] ?: '—') ?></td>
                        <td><?= e($g['country'] ?: '—') ?></td>
                        <td><span class="badge <?= $g['loyalty_tier']==='none'?'muted':'info' ?>"><?= e(humanise($g['loyalty_tier'])) ?></span></td>
                        <td><?= (int)$g['stays'] ?></td>
                        <td class="right"><a class="btn btn-sm btn-ghost" href="guests.php?id=<?= (int)$g['id'] ?>">View</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<!-- Guest form modal -->
<div class="modal-backdrop" id="guestModal">
  <div class="modal" style="max-width:560px">
    <div class="modal-head"><h3 id="guestModalTitle">Add guest</h3><button class="x" onclick="closeModal('guestModal')">×</button></div>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_guest">
      <input type="hidden" name="id" id="g_id" value="">
      <div class="modal-body form-grid">
        <div class="field"><label>First name</label><input name="first_name" id="g_first" required></div>
        <div class="field"><label>Last name</label><input name="last_name" id="g_last" required></div>
        <div class="field"><label>Email</label><input type="email" name="email" id="g_email"></div>
        <div class="field"><label>Phone</label><input name="phone" id="g_phone"></div>
        <div class="field"><label>Country</label><input name="country" id="g_country"></div>
        <div class="field"><label>Loyalty tier</label>
          <select name="loyalty_tier" id="g_tier">
            <?php foreach (['none','silver','gold','platinum'] as $t): ?><option value="<?= $t ?>"><?= e(humanise($t)) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="field full"><label>Preferences / special requests</label><textarea name="preferences" id="g_pref"></textarea></div>
        <div class="field full"><label class="hstack" style="cursor:pointer"><input type="checkbox" name="vip" id="g_vip" style="width:auto"> Mark as VIP</label></div>
      </div>
      <div class="modal-foot">
        <button type="button" class="btn btn-ghost" onclick="closeModal('guestModal')">Cancel</button>
        <button class="btn">Save guest</button>
      </div>
    </form>
  </div>
</div>

<script>
function editGuest(g){
  document.getElementById('guestModalTitle').textContent = g ? 'Edit guest' : 'Add guest';
  document.getElementById('g_id').value      = g ? g.id : '';
  document.getElementById('g_first').value   = g ? g.first_name : '';
  document.getElementById('g_last').value    = g ? g.last_name : '';
  document.getElementById('g_email').value   = g ? (g.email||'') : '';
  document.getElementById('g_phone').value   = g ? (g.phone||'') : '';
  document.getElementById('g_country').value = g ? (g.country||'') : '';
  document.getElementById('g_tier').value    = g ? g.loyalty_tier : 'none';
  document.getElementById('g_pref').value    = g ? (g.preferences||'') : '';
  document.getElementById('g_vip').checked   = g ? (Number(g.vip)===1) : false;
  openModal('guestModal');
}
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
