<?php
require_once __DIR__ . '/includes/auth.php';
require_login();
$PAGE_TITLE = 'Dashboard';
$pdo = db();
$today = date('Y-m-d');

/* ---- Room metrics ---- */
$totalRooms   = (int)$pdo->query("SELECT COUNT(*) c FROM rooms")->fetch()['c'];
$occupied     = (int)$pdo->query("SELECT COUNT(*) c FROM rooms WHERE status='occupied'")->fetch()['c'];
$outOfService = (int)$pdo->query("SELECT COUNT(*) c FROM rooms WHERE status='out_of_service'")->fetch()['c'];
$sellable     = max(1, $totalRooms - $outOfService);
$occupancy    = round($occupied / $sellable * 100, 1);

/* ---- Revenue metrics (in-house room revenue) ---- */
$roomRevRow = $pdo->query("
    SELECT COALESCE(SUM(nightly_rate),0) rev, COUNT(*) sold
    FROM reservations WHERE status='checked_in'")->fetch();
$roomRevenue = (float)$roomRevRow['rev'];
$roomsSold   = max(1, (int)$roomRevRow['sold']);
$adr         = $roomRevenue / $roomsSold;                 // Average Daily Rate
$revpar      = $roomRevenue / $sellable;                  // Revenue Per Available Room

/* ---- Today’s movement ---- */
$arrivals = $pdo->prepare("
    SELECT r.*, g.first_name, g.last_name, rt.name room_type
    FROM reservations r
    JOIN guests g ON g.id=r.guest_id
    JOIN room_types rt ON rt.id=r.room_type_id
    WHERE r.check_in = ? AND r.status IN ('confirmed')
    ORDER BY r.check_in");
$arrivals->execute([$today]);
$arrivals = $arrivals->fetchAll();

$departures = $pdo->prepare("
    SELECT r.*, g.first_name, g.last_name, rm.room_number
    FROM reservations r
    JOIN guests g ON g.id=r.guest_id
    LEFT JOIN rooms rm ON rm.id=r.room_id
    WHERE r.check_out = ? AND r.status='checked_in'
    ORDER BY r.check_out");
$departures->execute([$today]);
$departures = $departures->fetchAll();

/* ---- Housekeeping snapshot ---- */
$hkDirty = (int)$pdo->query("SELECT COUNT(*) c FROM rooms WHERE housekeeping='dirty'")->fetch()['c'];

/* ---- Total revenue booked (all folio charges) ---- */
$folioTotal = (float)$pdo->query("SELECT COALESCE(SUM(amount),0) t FROM folio_charges")->fetch()['t'];

/* ---- Booking source breakdown ---- */
$sources = $pdo->query("
    SELECT source, COUNT(*) c FROM reservations
    WHERE status IN ('confirmed','checked_in') GROUP BY source ORDER BY c DESC")->fetchAll();

require __DIR__ . '/includes/header.php';
?>

<!-- KPI ROW -->
<div class="grid cols-4">
    <div class="kpi">
        <div class="k-ico">▦</div>
        <div class="k-label">Occupancy</div>
        <div class="k-value"><?= $occupancy ?>%</div>
        <div class="k-sub"><?= $occupied ?> of <?= $sellable ?> sellable rooms</div>
    </div>
    <div class="kpi green">
        <div class="k-ico">◔</div>
        <div class="k-label">ADR</div>
        <div class="k-value"><?= money($adr) ?></div>
        <div class="k-sub">Average daily rate</div>
    </div>
    <div class="kpi violet">
        <div class="k-ico">◈</div>
        <div class="k-label">RevPAR</div>
        <div class="k-value"><?= money($revpar) ?></div>
        <div class="k-sub">Revenue per available room</div>
    </div>
    <div class="kpi amber">
        <div class="k-ico">$</div>
        <div class="k-label">Folio Revenue</div>
        <div class="k-value"><?= money($folioTotal) ?></div>
        <div class="k-sub">Charges posted to guests</div>
    </div>
</div>

<div class="grid cols-2 section-gap">
    <!-- Arrivals -->
    <div class="card">
        <div class="card-head">
            <h3>Today’s Arrivals</h3>
            <span class="tag"><?= count($arrivals) ?> expected</span>
        </div>
        <div class="table-wrap">
            <table class="data">
                <thead><tr><th>Guest</th><th>Room type</th><th>Nights</th><th>Rate</th><th></th></tr></thead>
                <tbody>
                <?php if (!$arrivals): ?>
                    <tr><td colspan="5" class="center t-muted">No arrivals scheduled today.</td></tr>
                <?php endif; ?>
                <?php foreach ($arrivals as $a): ?>
                    <tr>
                        <td class="t-strong"><?= e($a['first_name'].' '.$a['last_name']) ?></td>
                        <td class="t-muted"><?= e($a['room_type']) ?></td>
                        <td><?= nights($a['check_in'], $a['check_out']) ?></td>
                        <td class="mono"><?= money($a['nightly_rate']) ?></td>
                        <td class="right">
                            <a class="btn btn-sm btn-success" href="reservations.php?checkin=<?= (int)$a['id'] ?>">Check in</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Departures -->
    <div class="card">
        <div class="card-head">
            <h3>Today’s Departures</h3>
            <span class="tag"><?= count($departures) ?> checking out</span>
        </div>
        <div class="table-wrap">
            <table class="data">
                <thead><tr><th>Guest</th><th>Room</th><th>Folio</th><th></th></tr></thead>
                <tbody>
                <?php if (!$departures): ?>
                    <tr><td colspan="4" class="center t-muted">No departures scheduled today.</td></tr>
                <?php endif; ?>
                <?php foreach ($departures as $d):
                    $bal = (float)$pdo->query("SELECT COALESCE(SUM(amount),0) t FROM folio_charges WHERE reservation_id=".(int)$d['id'])->fetch()['t'];
                ?>
                    <tr>
                        <td class="t-strong"><?= e($d['first_name'].' '.$d['last_name']) ?></td>
                        <td><span class="tag"><?= e($d['room_number'] ?? '—') ?></span></td>
                        <td class="mono"><?= money($bal) ?></td>
                        <td class="right">
                            <a class="btn btn-sm btn-outline" href="billing.php?reservation=<?= (int)$d['id'] ?>">Check out</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="grid cols-3 section-gap">
    <!-- Room status donut-ish summary -->
    <div class="card">
        <div class="card-head"><h3>Room Status</h3></div>
        <div class="card-body vstack">
            <?php
            $avail = $totalRooms - $occupied - $outOfService;
            $rows = [
                ['Available', $avail, 'var(--ok)'],
                ['Occupied', $occupied, 'var(--danger)'],
                ['Out of service', $outOfService, 'var(--warn)'],
            ];
            foreach ($rows as [$lbl,$val,$col]):
                $pct = round($val / max(1,$totalRooms) * 100);
            ?>
                <div>
                    <div class="hstack" style="justify-content:space-between">
                        <span class="t-strong"><?= $lbl ?></span>
                        <span class="t-muted"><?= $val ?> rooms · <?= $pct ?>%</span>
                    </div>
                    <div class="progress" style="margin-top:6px">
                        <span style="width:<?= $pct ?>%;background:<?= $col ?>"></span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Housekeeping snapshot -->
    <div class="card">
        <div class="card-head"><h3>Housekeeping</h3></div>
        <div class="card-body vstack">
            <div class="kpi amber" style="box-shadow:none;border:0;padding:0">
                <div class="k-label">Rooms to clean</div>
                <div class="k-value"><?= $hkDirty ?></div>
            </div>
            <a href="housekeeping.php" class="btn btn-ghost btn-sm">Open housekeeping board →</a>
        </div>
    </div>

    <!-- Booking sources -->
    <div class="card">
        <div class="card-head"><h3>Active Booking Sources</h3></div>
        <div class="card-body vstack">
            <?php if (!$sources): ?>
                <div class="t-muted">No active bookings.</div>
            <?php endif; ?>
            <?php foreach ($sources as $s): ?>
                <div class="hstack" style="justify-content:space-between">
                    <span><?= e(humanise($s['source'])) ?></span>
                    <span class="tag"><?= (int)$s['c'] ?></span>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
