<?php
require_once __DIR__ . '/includes/auth.php';
require_role(['admin','manager']);
$PAGE_TITLE = 'Channel Manager';
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'sync_all') {
        $pdo->query("UPDATE channels SET last_sync=NOW() WHERE connected=1");
        flash('Rates & availability pushed to all connected channels.');
    }
    if ($action === 'toggle_channel') {
        $pdo->prepare("UPDATE channels SET connected = 1-connected WHERE id=?")->execute([(int)$_POST['channel_id']]);
        flash('Channel connection toggled.', 'info');
    }
    if ($action === 'update_inventory') {
        $pdo->prepare("UPDATE channel_inventory SET rate=?, allotment=?, stop_sell=? WHERE id=?")
            ->execute([(float)$_POST['rate'], (int)$_POST['allotment'], isset($_POST['stop_sell'])?1:0, (int)$_POST['inv_id']]);
        flash('Channel inventory updated and queued for sync.');
    }
    header('Location: channels.php');
    exit;
}

$channels = $pdo->query("SELECT * FROM channels ORDER BY FIELD(kind,'direct','ota','gds','metasearch'), name")->fetchAll();
$inventory = $pdo->query("
    SELECT ci.*, c.name channel_name, c.kind, rt.name room_type
    FROM channel_inventory ci
    JOIN channels c ON c.id=ci.channel_id
    JOIN room_types rt ON rt.id=ci.room_type_id
    ORDER BY c.name, rt.base_rate")->fetchAll();

$connectedCount = (int)$pdo->query("SELECT COUNT(*) c FROM channels WHERE connected=1")->fetch()['c'];

require __DIR__ . '/includes/header.php';
?>

<div class="toolbar">
    <span class="pill"><?= $connectedCount ?> channels connected</span>
    <div class="spacer"></div>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="sync_all">
        <button class="btn">⇄ Sync all now</button>
    </form>
</div>

<div class="grid cols-3" style="margin-bottom:22px">
    <?php foreach ($channels as $c): ?>
        <div class="card">
            <div class="card-body">
                <div class="hstack" style="justify-content:space-between">
                    <div>
                        <div class="t-strong" style="font-size:15px"><?= e($c['name']) ?></div>
                        <div class="t-muted" style="font-size:12.5px"><?= e(strtoupper($c['kind'])) ?> · <?= e($c['commission']) ?>% commission</div>
                    </div>
                    <span class="badge <?= $c['connected']?'ok':'muted' ?>"><?= $c['connected']?'Connected':'Off' ?></span>
                </div>
                <hr class="sep">
                <div class="hstack" style="justify-content:space-between">
                    <span class="t-muted" style="font-size:12.5px">Last sync:
                        <span class="last-sync"><?= $c['last_sync'] ? e(date('d M H:i', strtotime($c['last_sync']))) : 'never' ?></span>
                    </span>
                    <div class="btn-row">
                        <button class="btn btn-sm btn-ghost" onclick="syncChannel(this)">Sync</button>
                        <form method="post">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="toggle_channel">
                            <input type="hidden" name="channel_id" value="<?= (int)$c['id'] ?>">
                            <button class="btn btn-sm btn-ghost"><?= $c['connected']?'Disable':'Enable' ?></button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="card">
    <div class="card-head">
        <h3>Rate & availability grid</h3>
        <span class="tag">edit → auto-queued for sync</span>
    </div>
    <!-- Standalone forms (valid HTML): table inputs associate via the form="" attribute -->
    <?php foreach ($inventory as $i): ?>
        <form method="post" id="inv<?= (int)$i['id'] ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_inventory">
            <input type="hidden" name="inv_id" value="<?= (int)$i['id'] ?>">
        </form>
    <?php endforeach; ?>
    <div class="table-wrap">
        <table class="data">
            <thead><tr><th>Channel</th><th>Room type</th><th>Rate</th><th>Allotment</th><th>Stop-sell</th><th>Updated</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($inventory as $i): $fid = 'inv'.(int)$i['id']; ?>
                <tr>
                    <td class="t-strong"><?= e($i['channel_name']) ?></td>
                    <td class="t-muted"><?= e($i['room_type']) ?></td>
                    <td><input form="<?= $fid ?>" type="number" step="0.01" name="rate" value="<?= e($i['rate']) ?>" style="width:110px"></td>
                    <td><input form="<?= $fid ?>" type="number" name="allotment" value="<?= (int)$i['allotment'] ?>" style="width:80px"></td>
                    <td class="center"><input form="<?= $fid ?>" type="checkbox" name="stop_sell" <?= $i['stop_sell']?'checked':'' ?> style="width:auto"></td>
                    <td class="t-muted mono"><?= e(date('d M H:i', strtotime($i['updated_at']))) ?></td>
                    <td class="right"><button form="<?= $fid ?>" class="btn btn-sm btn-ghost">Save</button></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
