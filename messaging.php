<?php
require_once __DIR__ . '/includes/auth.php';
require_role(['admin','manager','front_desk']);
$PAGE_TITLE = 'Messaging';
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'send') {
        $resId = (int)$_POST['reservation_id'];
        $tplId = (int)$_POST['template_id'];
        $res = $pdo->prepare("SELECT r.*, g.first_name, g.email, g.phone, g.id AS gid FROM reservations r JOIN guests g ON g.id=r.guest_id WHERE r.id=?");
        $res->execute([$resId]);
        $res = $res->fetch();
        $tpl = $pdo->query("SELECT * FROM message_templates WHERE id=$tplId")->fetch();
        if ($res && $tpl) {
            $body = strtr($tpl['body'], [
                '{guest}'    => $res['first_name'],
                '{code}'     => $res['code'],
                '{check_in}' => date('d M Y', strtotime($res['check_in'])),
            ]);
            $pdo->prepare("INSERT INTO messages_log (reservation_id,guest_id,channel,subject,body,status)
                           VALUES (?,?,?,?,?, 'sent')")
                ->execute([$resId, $res['gid'], $tpl['channel'], $tpl['name'], $body]);
            flash("Message sent via ".strtoupper($tpl['channel'])." to ".$res['first_name'].".");
        }
    }

    if ($action === 'add_template') {
        $pdo->prepare("INSERT INTO message_templates (name,trigger_event,channel,body) VALUES (?,?,?,?)")
            ->execute([trim($_POST['name']), $_POST['trigger_event'], $_POST['channel'], trim($_POST['body'])]);
        flash('Template created.');
    }
    header('Location: messaging.php');
    exit;
}

$templates = $pdo->query("SELECT * FROM message_templates ORDER BY id")->fetchAll();
$activeRes = $pdo->query("
    SELECT r.id, r.code, g.first_name, g.last_name
    FROM reservations r JOIN guests g ON g.id=r.guest_id
    WHERE r.status IN ('confirmed','checked_in','checked_out')
    ORDER BY r.check_in DESC LIMIT 60")->fetchAll();
$log = $pdo->query("
    SELECT m.*, g.first_name, g.last_name
    FROM messages_log m LEFT JOIN guests g ON g.id=m.guest_id
    ORDER BY m.sent_at DESC LIMIT 20")->fetchAll();

require __DIR__ . '/includes/header.php';
?>

<div class="grid cols-3">
    <!-- Compose -->
    <div class="card">
        <div class="card-head"><h3>Send message</h3></div>
        <div class="card-body">
            <form method="post" class="vstack">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="send">
                <div class="field">
                    <label>Reservation</label>
                    <select name="reservation_id" required>
                        <?php foreach ($activeRes as $r): ?>
                            <option value="<?= (int)$r['id'] ?>"><?= e($r['code'].' · '.$r['first_name'].' '.$r['last_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>Template</label>
                    <select name="template_id" required>
                        <?php foreach ($templates as $t): ?>
                            <option value="<?= (int)$t['id'] ?>"><?= e($t['name'].' ('.strtoupper($t['channel']).')') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button class="btn">✉ Send now</button>
                <p class="help">Merge fields <code>{guest}</code>, <code>{code}</code>, <code>{check_in}</code> are filled automatically.</p>
            </form>
        </div>
    </div>

    <!-- Templates -->
    <div class="card" style="grid-column:span 2">
        <div class="card-head">
            <h3>Templates</h3>
            <button class="btn btn-sm btn-ghost" onclick="openModal('tplModal')">+ New template</button>
        </div>
        <div class="table-wrap">
            <table class="data">
                <thead><tr><th>Name</th><th>Trigger</th><th>Channel</th><th>Preview</th></tr></thead>
                <tbody>
                <?php foreach ($templates as $t): ?>
                    <tr>
                        <td class="t-strong"><?= e($t['name']) ?></td>
                        <td><span class="tag"><?= e(humanise($t['trigger_event'])) ?></span></td>
                        <td><span class="badge info"><?= e(strtoupper($t['channel'])) ?></span></td>
                        <td class="t-muted"><?= e(truncate($t['body'],70)) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="card section-gap">
    <div class="card-head"><h3>Message log</h3><span class="tag">last 20</span></div>
    <div class="table-wrap">
        <table class="data">
            <thead><tr><th>Sent</th><th>Guest</th><th>Channel</th><th>Subject</th><th>Body</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($log as $m): ?>
                <tr>
                    <td class="t-muted mono"><?= e(date('d M H:i', strtotime($m['sent_at']))) ?></td>
                    <td><?= e(trim(($m['first_name']??'').' '.($m['last_name']??'')) ?: '—') ?></td>
                    <td><span class="badge info"><?= e(strtoupper($m['channel'])) ?></span></td>
                    <td><?= e($m['subject']) ?></td>
                    <td class="t-muted"><?= e(truncate($m['body'],60)) ?></td>
                    <td><span class="badge <?= $m['status']==='sent'?'ok':'warn' ?>"><?= e(humanise($m['status'])) ?></span></td>
                </tr>
            <?php endforeach; ?>
            <?php if(!$log): ?><tr><td colspan="6" class="center t-muted">No messages sent yet.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- New template modal -->
<div class="modal-backdrop" id="tplModal">
  <div class="modal">
    <div class="modal-head"><h3>New template</h3><button class="x" onclick="closeModal('tplModal')">×</button></div>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add_template">
      <div class="modal-body form-grid">
        <div class="field full"><label>Name</label><input name="name" required></div>
        <div class="field"><label>Trigger</label>
          <select name="trigger_event">
            <?php foreach (['pre_arrival','check_in','post_stay','custom'] as $t): ?><option value="<?= $t ?>"><?= e(humanise($t)) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="field"><label>Channel</label>
          <select name="channel"><option value="email">Email</option><option value="sms">SMS</option></select>
        </div>
        <div class="field full"><label>Body</label><textarea name="body" required placeholder="Dear {guest}, ..."></textarea></div>
      </div>
      <div class="modal-foot">
        <button type="button" class="btn btn-ghost" onclick="closeModal('tplModal')">Cancel</button>
        <button class="btn">Save template</button>
      </div>
    </form>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
