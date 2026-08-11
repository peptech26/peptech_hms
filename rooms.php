<?php
require_once __DIR__ . '/includes/auth.php';
require_login();
$PAGE_TITLE = 'Rooms';
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'add_room') {
        try {
            $pdo->prepare("INSERT INTO rooms (room_number,room_type_id,floor,notes) VALUES (?,?,?,?)")
                ->execute([trim($_POST['room_number']), (int)$_POST['room_type_id'], (int)$_POST['floor'], trim($_POST['notes'] ?? '')]);
            flash('Room added.');
        } catch (PDOException $e) {
            flash('Could not add room — the number may already exist.', 'error');
        }
    }
    if ($action === 'set_status') {
        $pdo->prepare("UPDATE rooms SET status=? WHERE id=?")
            ->execute([$_POST['status'], (int)$_POST['room_id']]);
        flash('Room status updated.');
    }
    if ($action === 'add_type') {
        $pdo->prepare("INSERT INTO room_types (name,base_rate,max_occupancy,description) VALUES (?,?,?,?)")
            ->execute([trim($_POST['name']), (float)$_POST['base_rate'], (int)$_POST['max_occupancy'], trim($_POST['description'] ?? '')]);
        flash('Room type created.');
    }
    header('Location: rooms.php');
    exit;
}

$rooms = $pdo->query("
    SELECT rm.*, rt.name AS type_name, rt.base_rate
    FROM rooms rm JOIN room_types rt ON rt.id=rm.room_type_id
    ORDER BY rm.floor, rm.room_number")->fetchAll();
$types = $pdo->query("SELECT rt.*, (SELECT COUNT(*) FROM rooms WHERE room_type_id=rt.id) AS rooms
                      FROM room_types rt ORDER BY base_rate")->fetchAll();

require __DIR__ . '/includes/header.php';
?>

<div class="toolbar">
    <div class="search"><input id="roomSearch" placeholder="Search room, type, floor…" oninput="filterTable('roomSearch','roomTable')"></div>
    <div class="spacer"></div>
    <button class="btn btn-ghost" onclick="openModal('typeModal')">+ Room type</button>
    <button class="btn" onclick="openModal('roomModal')">+ Room</button>
</div>

<div class="grid cols-4" style="margin-bottom:22px">
    <?php foreach ($types as $t): ?>
        <div class="kpi">
            <div class="k-label"><?= e($t['name']) ?></div>
            <div class="k-value" style="font-size:22px"><?= money($t['base_rate']) ?></div>
            <div class="k-sub"><?= (int)$t['rooms'] ?> rooms · sleeps <?= (int)$t['max_occupancy'] ?></div>
        </div>
    <?php endforeach; ?>
</div>

<div class="card">
    <div class="card-head"><h3>Room inventory</h3><span class="tag"><?= count($rooms) ?> rooms</span></div>
    <div class="table-wrap">
        <table class="data" id="roomTable">
            <thead><tr><th>Room</th><th>Type</th><th>Floor</th><th>Rate</th><th>Status</th><th>Housekeeping</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($rooms as $r): ?>
                <tr>
                    <td class="t-strong"><?= e($r['room_number']) ?></td>
                    <td class="t-muted"><?= e($r['type_name']) ?></td>
                    <td><?= (int)$r['floor'] ?></td>
                    <td class="mono"><?= money($r['base_rate']) ?></td>
                    <td><span class="badge <?= status_class($r['status']) ?>"><?= e(humanise($r['status'])) ?></span></td>
                    <td><span class="badge <?= status_class($r['housekeeping']) ?>"><?= e(humanise($r['housekeeping'])) ?></span></td>
                    <td class="right">
                        <form method="post" style="display:inline-flex;gap:6px">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="set_status">
                            <input type="hidden" name="room_id" value="<?= (int)$r['id'] ?>">
                            <select name="status" onchange="this.form.submit()" style="padding:6px 10px;font-size:12.5px">
                                <?php foreach (['available','occupied','out_of_service'] as $st): ?>
                                    <option value="<?= $st ?>" <?= $r['status']===$st?'selected':'' ?>><?= e(humanise($st)) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Add room modal -->
<div class="modal-backdrop" id="roomModal">
  <div class="modal" style="max-width:480px">
    <div class="modal-head"><h3>Add room</h3><button class="x" onclick="closeModal('roomModal')">×</button></div>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add_room">
      <div class="modal-body form-grid">
        <div class="field"><label>Room number</label><input name="room_number" required placeholder="305"></div>
        <div class="field"><label>Floor</label><input type="number" name="floor" value="1" min="0"></div>
        <div class="field full"><label>Room type</label>
          <select name="room_type_id" required>
            <?php foreach ($types as $t): ?><option value="<?= (int)$t['id'] ?>"><?= e($t['name']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="field full"><label>Notes</label><input name="notes" placeholder="Connecting room, accessible…"></div>
      </div>
      <div class="modal-foot">
        <button type="button" class="btn btn-ghost" onclick="closeModal('roomModal')">Cancel</button>
        <button class="btn">Add room</button>
      </div>
    </form>
  </div>
</div>

<!-- Add type modal -->
<div class="modal-backdrop" id="typeModal">
  <div class="modal" style="max-width:480px">
    <div class="modal-head"><h3>New room type</h3><button class="x" onclick="closeModal('typeModal')">×</button></div>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add_type">
      <div class="modal-body form-grid">
        <div class="field full"><label>Name</label><input name="name" required placeholder="Garden Villa"></div>
        <div class="field"><label>Base rate</label><input type="number" step="0.01" name="base_rate" required></div>
        <div class="field"><label>Max occupancy</label><input type="number" name="max_occupancy" value="2" min="1"></div>
        <div class="field full"><label>Description</label><input name="description"></div>
      </div>
      <div class="modal-foot">
        <button type="button" class="btn btn-ghost" onclick="closeModal('typeModal')">Cancel</button>
        <button class="btn">Create type</button>
      </div>
    </form>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
