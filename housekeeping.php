<?php
require_once __DIR__ . '/includes/auth.php';
require_login();
$PAGE_TITLE = 'Housekeeping';
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'set_hk') {
        $pdo->prepare("UPDATE rooms SET housekeeping=? WHERE id=?")
            ->execute([$_POST['housekeeping'], (int)$_POST['room_id']]);
        flash('Housekeeping status updated.');
    }
    header('Location: housekeeping.php');
    exit;
}

$rooms = $pdo->query("
    SELECT rm.*, rt.name AS type_name
    FROM rooms rm JOIN room_types rt ON rt.id=rm.room_type_id
    ORDER BY FIELD(rm.housekeeping,'dirty','in_progress','clean','inspected'), rm.room_number")->fetchAll();

$counts = [];
foreach (['dirty','in_progress','clean','inspected'] as $s) {
    $counts[$s] = (int)$pdo->query("SELECT COUNT(*) c FROM rooms WHERE housekeeping=".$pdo->quote($s))->fetch()['c'];
}

$stages = ['dirty'=>'Dirty','in_progress'=>'In progress','clean'=>'Clean','inspected'=>'Inspected'];

require __DIR__ . '/includes/header.php';
?>

<div class="grid cols-4" style="margin-bottom:22px">
    <div class="kpi amber"><div class="k-ico">✦</div><div class="k-label">Dirty</div><div class="k-value"><?= $counts['dirty'] ?></div></div>
    <div class="kpi violet"><div class="k-ico">◴</div><div class="k-label">In progress</div><div class="k-value"><?= $counts['in_progress'] ?></div></div>
    <div class="kpi green"><div class="k-ico">✓</div><div class="k-label">Clean</div><div class="k-value"><?= $counts['clean'] ?></div></div>
    <div class="kpi"><div class="k-ico">◎</div><div class="k-label">Inspected</div><div class="k-value"><?= $counts['inspected'] ?></div></div>
</div>

<div class="card">
    <div class="card-head">
        <h3>Housekeeping board</h3>
        <div class="search"><input id="hkSearch" placeholder="Find room…" oninput="filterTable('hkSearch','hkTable')"></div>
    </div>
    <div class="table-wrap">
        <table class="data" id="hkTable">
            <thead><tr><th>Room</th><th>Type</th><th>Occupancy</th><th>Stage</th><th>Update stage</th></tr></thead>
            <tbody>
            <?php foreach ($rooms as $r): ?>
                <tr>
                    <td class="t-strong"><?= e($r['room_number']) ?></td>
                    <td class="t-muted"><?= e($r['type_name']) ?></td>
                    <td><span class="badge <?= status_class($r['status']) ?>"><?= e(humanise($r['status'])) ?></span></td>
                    <td><span class="badge <?= status_class($r['housekeeping']) ?>"><?= e(humanise($r['housekeeping'])) ?></span></td>
                    <td>
                        <div class="btn-row">
                            <?php foreach ($stages as $key => $label):
                                if ($key === $r['housekeeping']) continue; ?>
                                <form method="post">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="set_hk">
                                    <input type="hidden" name="room_id" value="<?= (int)$r['id'] ?>">
                                    <input type="hidden" name="housekeeping" value="<?= $key ?>">
                                    <button class="btn btn-sm btn-ghost"><?= e($label) ?></button>
                                </form>
                            <?php endforeach; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
