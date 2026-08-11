<?php
require_once __DIR__ . '/includes/auth.php';
require_login();
$PAGE_TITLE = 'Calendar';
$pdo = db();

$days  = 14;
$start = $_GET['start'] ?? date('Y-m-d');
$startDt = new DateTime($start);

// Build the list of dates
$dates = [];
for ($i = 0; $i < $days; $i++) {
    $d = (clone $startDt)->modify("+$i day");
    $dates[] = $d->format('Y-m-d');
}
$rangeEnd = (clone $startDt)->modify("+$days day")->format('Y-m-d');

$rooms = $pdo->query("
    SELECT rm.id, rm.room_number, rt.name AS type
    FROM rooms rm JOIN room_types rt ON rt.id=rm.room_type_id
    ORDER BY rm.room_number")->fetchAll();

// Reservations overlapping the visible window
$stmt = $pdo->prepare("
    SELECT r.*, g.first_name, g.last_name
    FROM reservations r JOIN guests g ON g.id=r.guest_id
    WHERE r.room_id IS NOT NULL
      AND r.status IN ('confirmed','checked_in')
      AND r.check_in < ? AND r.check_out > ?");
$stmt->execute([$rangeEnd, $start]);
$byRoom = [];
foreach ($stmt->fetchAll() as $r) {
    $byRoom[$r['room_id']][] = $r;
}

/** Does a reservation cover this date (check_in inclusive, check_out exclusive)? */
function covers(array $res, string $date): bool {
    return $res['check_in'] <= $date && $date < $res['check_out'];
}

$prev = (clone $startDt)->modify("-$days day")->format('Y-m-d');
$next = (clone $startDt)->modify("+$days day")->format('Y-m-d');
$today = date('Y-m-d');

require __DIR__ . '/includes/header.php';
?>

<div class="toolbar">
    <a class="btn btn-ghost btn-sm" href="?start=<?= $prev ?>">← Previous</a>
    <a class="btn btn-ghost btn-sm" href="?start=<?= date('Y-m-d') ?>">Today</a>
    <a class="btn btn-ghost btn-sm" href="?start=<?= $next ?>">Next →</a>
    <span class="pill"><?= $startDt->format('d M Y') ?> — <?= (new DateTime($rangeEnd))->modify('-1 day')->format('d M Y') ?></span>
    <div class="spacer"></div>
    <a class="btn" href="reservations.php">+ New reservation</a>
</div>

<div class="cal">
  <div class="cal-scroll">
    <div class="cal-grid" style="grid-template-columns:150px repeat(<?= $days ?>, minmax(56px,1fr))">
        <!-- header row -->
        <div class="cal-cell cal-head-cell cal-room" style="left:0">Room</div>
        <?php foreach ($dates as $d):
            $dt = new DateTime($d);
            $isToday = ($d === $today);
        ?>
            <div class="cal-cell cal-head-cell <?= $isToday?'cal-today':'' ?>">
                <?= $dt->format('D') ?><br><strong><?= $dt->format('d') ?></strong>
            </div>
        <?php endforeach; ?>

        <!-- room rows -->
        <?php foreach ($rooms as $room): ?>
            <div class="cal-cell cal-room">
                <div>
                    <div class="t-strong"><?= e($room['room_number']) ?></div>
                    <div class="t-muted" style="font-size:11px"><?= e($room['type']) ?></div>
                </div>
            </div>
            <?php foreach ($dates as $d):
                $res = null;
                foreach ($byRoom[$room['id']] ?? [] as $r) {
                    if (covers($r, $d)) { $res = $r; break; }
                }
                $isToday = ($d === $today);
            ?>
                <div class="cal-cell <?= $isToday?'cal-today':'' ?>">
                    <?php if ($res):
                        $isStart = ($res['check_in'] === $d);
                    ?>
                        <div class="cal-book <?= e($res['status']) ?>" title="<?= e($res['first_name'].' '.$res['last_name'].' · '.$res['code']) ?>">
                            <?= $isStart ? e($res['first_name']) : '›' ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </div>
  </div>
</div>

<div class="hstack section-gap" style="gap:18px;font-size:13px;color:var(--muted)">
    <span class="hstack"><span class="cal-book confirmed" style="width:16px;height:16px;padding:0"></span> Confirmed</span>
    <span class="hstack"><span class="cal-book checked_in" style="width:16px;height:16px;padding:0"></span> In-house</span>
    <span class="hstack"><span style="width:16px;height:16px;background:#fff7e6;border:1px solid var(--line);border-radius:4px;display:inline-block"></span> Today</span>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
