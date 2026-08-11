<?php
require_once __DIR__ . '/includes/auth.php';
require_role(['admin','manager']);
$PAGE_TITLE = 'Reports & Analytics';
$pdo = db();

/* ---- Core KPIs ---- */
$totalRooms   = (int)$pdo->query("SELECT COUNT(*) c FROM rooms")->fetch()['c'];
$outOfService = (int)$pdo->query("SELECT COUNT(*) c FROM rooms WHERE status='out_of_service'")->fetch()['c'];
$occupied     = (int)$pdo->query("SELECT COUNT(*) c FROM rooms WHERE status='occupied'")->fetch()['c'];
$sellable     = max(1, $totalRooms - $outOfService);
$occupancy    = round($occupied / $sellable * 100, 1);

$rr = $pdo->query("SELECT COALESCE(SUM(nightly_rate),0) rev, COUNT(*) sold FROM reservations WHERE status='checked_in'")->fetch();
$adr    = $rr['sold'] ? $rr['rev'] / $rr['sold'] : 0;
$revpar = $rr['rev'] / $sellable;

$totalFolio   = (float)$pdo->query("SELECT COALESCE(SUM(amount),0) t FROM folio_charges")->fetch()['t'];
$totalPaid    = (float)$pdo->query("SELECT COALESCE(SUM(amount),0) t FROM payments")->fetch()['t'];
$invoiced     = (float)$pdo->query("SELECT COALESCE(SUM(total),0) t FROM invoices")->fetch()['t'];

/* ---- Revenue by category ---- */
$byCat = $pdo->query("
    SELECT category, SUM(amount) total FROM folio_charges
    GROUP BY category ORDER BY total DESC")->fetchAll();
$maxCat = max(1, ...array_map(fn($r)=>(float)$r['total'], $byCat ?: [['total'=>1]]));

/* ---- Bookings by source ---- */
$bySource = $pdo->query("
    SELECT source, COUNT(*) c, SUM(nightly_rate) rev
    FROM reservations WHERE status<>'cancelled'
    GROUP BY source ORDER BY c DESC")->fetchAll();
$maxSrc = max(1, ...array_map(fn($r)=>(int)$r['c'], $bySource ?: [['c'=>1]]));

/* ---- Reservation status mix ---- */
$byStatus = $pdo->query("SELECT status, COUNT(*) c FROM reservations GROUP BY status")->fetchAll();

/* ---- Top guests by folio spend ---- */
$topGuests = $pdo->query("
    SELECT g.first_name, g.last_name, g.loyalty_tier, SUM(fc.amount) spend
    FROM folio_charges fc
    JOIN reservations r ON r.id=fc.reservation_id
    JOIN guests g ON g.id=r.guest_id
    GROUP BY g.id ORDER BY spend DESC LIMIT 6")->fetchAll();

require __DIR__ . '/includes/header.php';
?>

<div class="grid cols-4">
    <div class="kpi"><div class="k-ico">▦</div><div class="k-label">Occupancy</div><div class="k-value"><?= $occupancy ?>%</div></div>
    <div class="kpi green"><div class="k-ico">◔</div><div class="k-label">ADR</div><div class="k-value"><?= money($adr) ?></div></div>
    <div class="kpi violet"><div class="k-ico">◈</div><div class="k-label">RevPAR</div><div class="k-value"><?= money($revpar) ?></div></div>
    <div class="kpi amber"><div class="k-ico">$</div><div class="k-label">Payments collected</div><div class="k-value"><?= money($totalPaid) ?></div></div>
</div>

<div class="grid cols-2 section-gap">
    <!-- Revenue by category -->
    <div class="card">
        <div class="card-head"><h3>Revenue by category</h3><span class="tag"><?= money($totalFolio) ?> total</span></div>
        <div class="card-body vstack">
            <?php foreach ($byCat as $c): $pct = round($c['total']/$maxCat*100); ?>
                <div>
                    <div class="hstack" style="justify-content:space-between">
                        <span class="t-strong"><?= e(humanise($c['category'])) ?></span>
                        <span class="mono t-muted"><?= money($c['total']) ?></span>
                    </div>
                    <div class="progress" style="margin-top:6px"><span style="width:<?= $pct ?>%"></span></div>
                </div>
            <?php endforeach; ?>
            <?php if(!$byCat): ?><div class="t-muted">No revenue recorded.</div><?php endif; ?>
        </div>
    </div>

    <!-- Bookings by source -->
    <div class="card">
        <div class="card-head"><h3>Bookings by source</h3></div>
        <div class="card-body vstack">
            <?php foreach ($bySource as $s): $pct = round($s['c']/$maxSrc*100); ?>
                <div>
                    <div class="hstack" style="justify-content:space-between">
                        <span class="t-strong"><?= e(humanise($s['source'])) ?></span>
                        <span class="t-muted"><?= (int)$s['c'] ?> bookings · <?= money($s['rev']) ?></span>
                    </div>
                    <div class="progress" style="margin-top:6px"><span style="width:<?= $pct ?>%;background:var(--info)"></span></div>
                </div>
            <?php endforeach; ?>
            <?php if(!$bySource): ?><div class="t-muted">No bookings recorded.</div><?php endif; ?>
        </div>
    </div>
</div>

<div class="grid cols-2 section-gap">
    <!-- Reservation status -->
    <div class="card">
        <div class="card-head"><h3>Reservation status mix</h3></div>
        <div class="card-body">
            <div class="hstack" style="flex-wrap:wrap;gap:10px">
                <?php foreach ($byStatus as $s): ?>
                    <div class="kpi" style="flex:1;min-width:120px;box-shadow:none;border:1px solid var(--line)">
                        <div class="k-label"><?= e(humanise($s['status'])) ?></div>
                        <div class="k-value" style="font-size:22px"><?= (int)$s['c'] ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
            <hr class="sep">
            <div class="hstack" style="justify-content:space-between"><span class="t-muted">Total invoiced</span><span class="mono t-strong"><?= money($invoiced) ?></span></div>
            <div class="hstack" style="justify-content:space-between;margin-top:8px"><span class="t-muted">Outstanding (folio − paid)</span><span class="mono t-strong"><?= money(max(0,$totalFolio-$totalPaid)) ?></span></div>
        </div>
    </div>

    <!-- Top guests -->
    <div class="card">
        <div class="card-head"><h3>Top guests by spend</h3></div>
        <div class="table-wrap">
            <table class="data">
                <thead><tr><th>Guest</th><th>Tier</th><th class="right">Folio spend</th></tr></thead>
                <tbody>
                <?php foreach ($topGuests as $g): ?>
                    <tr>
                        <td class="t-strong"><?= e($g['first_name'].' '.$g['last_name']) ?></td>
                        <td><span class="badge <?= $g['loyalty_tier']==='none'?'muted':'info' ?>"><?= e(humanise($g['loyalty_tier'])) ?></span></td>
                        <td class="right mono t-strong"><?= money($g['spend']) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if(!$topGuests): ?><tr><td colspan="3" class="center t-muted">No spend recorded.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
