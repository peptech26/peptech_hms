<?php
require_once __DIR__ . '/includes/auth.php';
require_login();
$PAGE_TITLE = 'Reservations';
$pdo = db();

/* ============ ACTIONS ============ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        // New guest inline or existing
        $guestId = (int)($_POST['guest_id'] ?? 0);
        if ($guestId === 0 && !empty($_POST['new_first'])) {
            $g = $pdo->prepare("INSERT INTO guests (first_name,last_name,email,phone,country) VALUES (?,?,?,?,?)");
            $g->execute([
                trim($_POST['new_first']), trim($_POST['new_last'] ?? ''),
                trim($_POST['new_email'] ?? ''), trim($_POST['new_phone'] ?? ''),
                trim($_POST['new_country'] ?? ''),
            ]);
            $guestId = (int)$pdo->lastInsertId();
        }

        $roomTypeId = (int)$_POST['room_type_id'];
        $checkIn    = $_POST['check_in'];
        $checkOut   = $_POST['check_out'];
        $rate       = (float)$_POST['nightly_rate'];

        if ($guestId && $roomTypeId && $checkIn && $checkOut && $checkOut > $checkIn) {
            $code = next_reservation_code();
            $stmt = $pdo->prepare("
                INSERT INTO reservations
                  (code,guest_id,room_type_id,check_in,check_out,adults,children,nightly_rate,source,special_requests,status)
                VALUES (?,?,?,?,?,?,?,?,?,?, 'confirmed')");
            $stmt->execute([
                $code, $guestId, $roomTypeId, $checkIn, $checkOut,
                (int)($_POST['adults'] ?? 1), (int)($_POST['children'] ?? 0),
                $rate, $_POST['source'] ?? 'direct', trim($_POST['special_requests'] ?? ''),
            ]);
            flash("Reservation {$code} created.");
        } else {
            flash('Please complete all required fields with valid dates.', 'error');
        }
    }

    if ($action === 'assign_room') {
        $resId  = (int)$_POST['reservation_id'];
        $roomId = (int)$_POST['room_id'];
        $pdo->prepare("UPDATE reservations SET room_id=? WHERE id=?")->execute([$roomId, $resId]);
        flash('Room assigned.');
    }

    if ($action === 'checkin') {
        $resId = (int)$_POST['reservation_id'];
        $res = $pdo->query("SELECT * FROM reservations WHERE id=".$resId)->fetch();
        if ($res && $res['room_id']) {
            $pdo->prepare("UPDATE reservations SET status='checked_in' WHERE id=?")->execute([$resId]);
            $pdo->prepare("UPDATE rooms SET status='occupied' WHERE id=?")->execute([$res['room_id']]);
            // Post the first night's room charge automatically
            $desc = 'Room charge';
            $pdo->prepare("INSERT INTO folio_charges (reservation_id,description,category,qty,unit_price,amount,posted_by)
                           VALUES (?,?, 'room', 1, ?, ?, ?)")
                ->execute([$resId, $desc, $res['nightly_rate'], $res['nightly_rate'], current_user()['id']]);
            flash('Guest checked in and room charge posted.');
        } else {
            flash('Assign a room before checking in.', 'error');
        }
    }

    if ($action === 'cancel') {
        $resId = (int)$_POST['reservation_id'];
        $pdo->prepare("UPDATE reservations SET status='cancelled' WHERE id=?")->execute([$resId]);
        flash('Reservation cancelled.', 'info');
    }

    header('Location: reservations.php');
    exit;
}

/* Quick check-in link from dashboard opens the modal via ?checkin=ID */
$autoCheckin = (int)($_GET['checkin'] ?? 0);

/* ============ DATA ============ */
$filter = $_GET['status'] ?? 'all';
$where  = $filter === 'all' ? '' : "WHERE r.status = " . $pdo->quote($filter);

$reservations = $pdo->query("
    SELECT r.*, g.first_name, g.last_name, rt.name room_type, rm.room_number
    FROM reservations r
    JOIN guests g ON g.id=r.guest_id
    JOIN room_types rt ON rt.id=r.room_type_id
    LEFT JOIN rooms rm ON rm.id=r.room_id
    $where
    ORDER BY r.check_in DESC, r.id DESC")->fetchAll();

$guests    = $pdo->query("SELECT id,first_name,last_name FROM guests ORDER BY last_name")->fetchAll();
$roomTypes = $pdo->query("SELECT * FROM room_types ORDER BY base_rate")->fetchAll();
$freeRooms = $pdo->query("SELECT id,room_number,room_type_id FROM rooms WHERE status='available' ORDER BY room_number")->fetchAll();

require __DIR__ . '/includes/header.php';
?>

<div class="toolbar">
    <div class="search">
        <input type="text" id="resSearch" placeholder="Search guest, code, room…" oninput="filterTable('resSearch','resTable')">
    </div>
    <form method="get" style="display:flex;gap:8px">
        <select name="status" onchange="this.form.submit()">
            <?php foreach (['all','confirmed','checked_in','checked_out','cancelled','no_show'] as $st): ?>
                <option value="<?= $st ?>" <?= $filter===$st?'selected':'' ?>><?= e(humanise($st)) ?></option>
            <?php endforeach; ?>
        </select>
    </form>
    <div class="spacer"></div>
    <button class="btn" onclick="openModal('newRes')">+ New reservation</button>
</div>

<div class="card">
    <div class="table-wrap">
        <table class="data" id="resTable">
            <thead>
                <tr>
                    <th>Code</th><th>Guest</th><th>Room type</th><th>Room</th>
                    <th>Check-in</th><th>Check-out</th><th>Nights</th><th>Rate</th>
                    <th>Source</th><th>Status</th><th></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($reservations as $r): ?>
                <tr>
                    <td class="mono t-strong"><?= e($r['code']) ?></td>
                    <td><?= e($r['first_name'].' '.$r['last_name']) ?></td>
                    <td class="t-muted"><?= e($r['room_type']) ?></td>
                    <td><?= $r['room_number'] ? '<span class="tag">'.e($r['room_number']).'</span>' : '<span class="t-muted">—</span>' ?></td>
                    <td class="mono"><?= e($r['check_in']) ?></td>
                    <td class="mono"><?= e($r['check_out']) ?></td>
                    <td><?= nights($r['check_in'],$r['check_out']) ?></td>
                    <td class="mono"><?= money($r['nightly_rate']) ?></td>
                    <td class="t-muted"><?= e(humanise($r['source'])) ?></td>
                    <td><span class="badge <?= status_class($r['status']) ?>"><?= e(humanise($r['status'])) ?></span></td>
                    <td class="right">
                        <?php if ($r['status']==='confirmed'): ?>
                            <div class="btn-row" style="justify-content:flex-end">
                                <?php if (!$r['room_id']): ?>
                                    <button class="btn btn-sm btn-ghost"
                                        onclick='openAssign(<?= (int)$r["id"] ?>, <?= (int)$r["room_type_id"] ?>)'>Assign</button>
                                <?php endif; ?>
                                <button class="btn btn-sm btn-success"
                                    onclick='openCheckin(<?= (int)$r["id"] ?>, <?= $r["room_id"]?"true":"false" ?>)'>Check in</button>
                            </div>
                        <?php elseif ($r['status']==='checked_in'): ?>
                            <a class="btn btn-sm btn-outline" href="billing.php?reservation=<?= (int)$r['id'] ?>">Folio</a>
                        <?php else: ?>
                            <span class="t-muted">—</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php if (!$reservations): ?>
            <div class="empty"><div class="big">▤</div>No reservations match this filter.</div>
        <?php endif; ?>
    </div>
</div>

<!-- ===== New reservation modal ===== -->
<div class="modal-backdrop" id="newRes">
  <div class="modal" style="max-width:720px">
    <div class="modal-head"><h3>New reservation</h3><button class="x" onclick="closeModal('newRes')">×</button></div>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <div class="modal-body">
        <div class="form-grid">
          <div class="field full">
            <label>Guest</label>
            <select name="guest_id" id="guest_id" onchange="toggleNewGuest(this)">
              <option value="0">— New guest —</option>
              <?php foreach ($guests as $g): ?>
                <option value="<?= (int)$g['id'] ?>"><?= e($g['last_name'].', '.$g['first_name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div id="newGuestFields" class="form-grid full" style="grid-column:1/-1">
            <div class="field"><label>First name</label><input name="new_first" placeholder="Jane"></div>
            <div class="field"><label>Last name</label><input name="new_last" placeholder="Doe"></div>
            <div class="field"><label>Email</label><input type="email" name="new_email"></div>
            <div class="field"><label>Phone</label><input name="new_phone"></div>
            <div class="field"><label>Country</label><input name="new_country"></div>
          </div>

          <div class="field">
            <label>Room type</label>
            <select name="room_type_id" id="room_type_id" onchange="setRate(this)" required>
              <?php foreach ($roomTypes as $t): ?>
                <option value="<?= (int)$t['id'] ?>" data-rate="<?= e($t['base_rate']) ?>">
                  <?= e($t['name']) ?> — <?= money($t['base_rate']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label>Source</label>
            <select name="source">
              <?php foreach (['direct','walk_in','booking_com','expedia','airbnb','gds','metasearch'] as $s): ?>
                <option value="<?= $s ?>"><?= e(humanise($s)) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field"><label>Check-in</label><input type="date" id="check_in" name="check_in" value="<?= date('Y-m-d') ?>" onchange="recalcStay()" required></div>
          <div class="field"><label>Check-out</label><input type="date" id="check_out" name="check_out" value="<?= date('Y-m-d', strtotime('+1 day')) ?>" onchange="recalcStay()" required></div>
          <div class="field"><label>Adults</label><input type="number" name="adults" min="1" value="1"></div>
          <div class="field"><label>Children</label><input type="number" name="children" min="0" value="0"></div>
          <div class="field"><label>Nightly rate</label><input type="number" step="0.01" id="nightly_rate" name="nightly_rate" value="<?= e($roomTypes[0]['base_rate'] ?? 0) ?>" onchange="recalcStay()"></div>
          <div class="field"><label>&nbsp;</label><div class="help" id="stay_summary"></div></div>
          <div class="field full"><label>Special requests</label><textarea name="special_requests" placeholder="Late check-in, high floor…"></textarea></div>
        </div>
      </div>
      <div class="modal-foot">
        <button type="button" class="btn btn-ghost" onclick="closeModal('newRes')">Cancel</button>
        <button class="btn">Create reservation</button>
      </div>
    </form>
  </div>
</div>

<!-- ===== Assign room modal ===== -->
<div class="modal-backdrop" id="assignRoom">
  <div class="modal" style="max-width:440px">
    <div class="modal-head"><h3>Assign room</h3><button class="x" onclick="closeModal('assignRoom')">×</button></div>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="assign_room">
      <input type="hidden" name="reservation_id" id="assign_res_id">
      <div class="modal-body">
        <div class="field">
          <label>Available rooms</label>
          <select name="room_id" id="assign_room_select" required></select>
          <div class="help">Only rooms currently marked available are listed.</div>
        </div>
      </div>
      <div class="modal-foot">
        <button type="button" class="btn btn-ghost" onclick="closeModal('assignRoom')">Cancel</button>
        <button class="btn">Assign</button>
      </div>
    </form>
  </div>
</div>

<!-- ===== Check-in modal ===== -->
<div class="modal-backdrop" id="checkinModal">
  <div class="modal" style="max-width:440px">
    <div class="modal-head"><h3>Confirm check-in</h3><button class="x" onclick="closeModal('checkinModal')">×</button></div>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="checkin">
      <input type="hidden" name="reservation_id" id="checkin_res_id">
      <div class="modal-body">
        <p>This will mark the room occupied and post the first night’s room charge to the guest folio.</p>
        <div id="checkin_warn" class="flash flash-error" style="display:none">Assign a room to this reservation first.</div>
      </div>
      <div class="modal-foot">
        <button type="button" class="btn btn-ghost" onclick="closeModal('checkinModal')">Cancel</button>
        <button class="btn btn-success" id="checkin_confirm">Check in</button>
      </div>
    </form>
  </div>
</div>

<script>
// available rooms grouped by type for the assign modal
const FREE_ROOMS = <?= json_encode($freeRooms) ?>;

function toggleNewGuest(sel){
  document.getElementById('newGuestFields').style.display = sel.value === '0' ? '' : 'none';
}
function setRate(sel){
  const rate = sel.options[sel.selectedIndex].dataset.rate;
  document.getElementById('nightly_rate').value = parseFloat(rate).toFixed(2);
  recalcStay();
}
function openAssign(resId, roomTypeId){
  document.getElementById('assign_res_id').value = resId;
  const sel = document.getElementById('assign_room_select');
  sel.innerHTML = '';
  const matches = FREE_ROOMS.filter(r => Number(r.room_type_id) === Number(roomTypeId));
  const list = matches.length ? matches : FREE_ROOMS;
  if(!list.length){ sel.innerHTML = '<option value="">No rooms available</option>'; }
  list.forEach(r => {
    const o = document.createElement('option');
    o.value = r.id; o.textContent = 'Room ' + r.room_number;
    sel.appendChild(o);
  });
  openModal('assignRoom');
}
function openCheckin(resId, hasRoom){
  document.getElementById('checkin_res_id').value = resId;
  document.getElementById('checkin_warn').style.display = hasRoom ? 'none' : '';
  document.getElementById('checkin_confirm').disabled = !hasRoom;
  openModal('checkinModal');
}
// auto-open check-in if arrived via dashboard link
<?php if ($autoCheckin): ?>
window.addEventListener('DOMContentLoaded', () => openCheckin(<?= $autoCheckin ?>, true));
<?php endif; ?>
document.getElementById('newGuestFields').style.display = '';
recalcStay();
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
