<?php
require_once __DIR__ . '/includes/auth.php';
require_login();
$PAGE_TITLE = 'Billing';
$pdo = db();

/* ============ ACTIONS ============ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $resId  = (int)($_POST['reservation_id'] ?? 0);

    if ($action === 'add_charge' && $resId) {
        $qty  = max(1,(int)$_POST['qty']);
        $unit = (float)$_POST['unit_price'];
        $pdo->prepare("INSERT INTO folio_charges (reservation_id,description,category,qty,unit_price,amount,posted_by)
                       VALUES (?,?,?,?,?,?,?)")
            ->execute([$resId, trim($_POST['description']), $_POST['category'] ?? 'other', $qty, $unit, $qty*$unit, current_user()['id']]);
        flash('Charge added to folio.');
    }

    if ($action === 'delete_charge') {
        $pdo->prepare("DELETE FROM folio_charges WHERE id=?")->execute([(int)$_POST['charge_id']]);
        flash('Charge removed.', 'info');
    }

    if ($action === 'generate_invoice' && $resId) {
        $sub = (float)$pdo->query("SELECT COALESCE(SUM(amount),0) t FROM folio_charges WHERE reservation_id=$resId")->fetch()['t'];
        $tax = round($sub * tax_rate() / 100, 2);
        $tot = $sub + $tax;
        $no  = next_invoice_no();
        $pdo->prepare("INSERT INTO invoices (reservation_id,invoice_no,subtotal,tax_amount,total,status)
                       VALUES (?,?,?,?,?, 'unpaid')")->execute([$resId,$no,$sub,$tax,$tot]);
        flash("Invoice {$no} generated — total ".money($tot).".");
    }

    if ($action === 'record_payment') {
        $invId = (int)$_POST['invoice_id'];
        $amt   = (float)$_POST['amount'];
        $pdo->prepare("INSERT INTO payments (invoice_id,amount,method,reference) VALUES (?,?,?,?)")
            ->execute([$invId,$amt,$_POST['method'] ?? 'card', trim($_POST['reference'] ?? '')]);
        // Update invoice status
        $inv  = $pdo->query("SELECT * FROM invoices WHERE id=$invId")->fetch();
        $paid = (float)$pdo->query("SELECT COALESCE(SUM(amount),0) t FROM payments WHERE invoice_id=$invId")->fetch()['t'];
        $status = $paid >= $inv['total'] ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid');
        $pdo->prepare("UPDATE invoices SET status=? WHERE id=?")->execute([$status,$invId]);
        flash("Payment of ".money($amt)." recorded.");
    }

    if ($action === 'checkout' && $resId) {
        $res = $pdo->query("SELECT * FROM reservations WHERE id=$resId")->fetch();
        $pdo->prepare("UPDATE reservations SET status='checked_out' WHERE id=?")->execute([$resId]);
        if ($res['room_id']) {
            $pdo->prepare("UPDATE rooms SET status='available', housekeeping='dirty' WHERE id=?")->execute([$res['room_id']]);
        }
        // log a post-stay message
        $pdo->prepare("INSERT INTO messages_log (reservation_id,guest_id,channel,subject,body,status)
                       VALUES (?,?, 'email','Thank you for your stay','Post-stay feedback request sent.','sent')")
            ->execute([$resId,$res['guest_id']]);
        flash('Guest checked out. Room released and flagged for cleaning.');
        header('Location: billing.php');
        exit;
    }

    header('Location: billing.php?reservation=' . $resId);
    exit;
}

/* ============ FOLIO VIEW ============ */
$resId = (int)($_GET['reservation'] ?? 0);

if ($resId) {
    $res = $pdo->prepare("
        SELECT r.*, g.first_name, g.last_name, g.email, rt.name room_type, rm.room_number
        FROM reservations r
        JOIN guests g ON g.id=r.guest_id
        JOIN room_types rt ON rt.id=r.room_type_id
        LEFT JOIN rooms rm ON rm.id=r.room_id WHERE r.id=?");
    $res->execute([$resId]);
    $res = $res->fetch();
    if (!$res) { flash('Reservation not found.', 'error'); header('Location: billing.php'); exit; }

    $charges = $pdo->query("SELECT * FROM folio_charges WHERE reservation_id=$resId ORDER BY posted_at")->fetchAll();
    $sub = array_sum(array_column($charges, 'amount'));
    $tax = round($sub * tax_rate() / 100, 2);
    $tot = $sub + $tax;

    $invoices = $pdo->query("SELECT * FROM invoices WHERE reservation_id=$resId ORDER BY created_at DESC")->fetchAll();
    $latestInv = $invoices[0] ?? null;
    $paid = 0;
    if ($latestInv) {
        $paid = (float)$pdo->query("SELECT COALESCE(SUM(amount),0) t FROM payments WHERE invoice_id=".(int)$latestInv['id'])->fetch()['t'];
    }
}

/* ============ FOLIO LIST ============ */
if (!$resId) {
    $open = $pdo->query("
        SELECT r.id, r.code, r.status, g.first_name, g.last_name, rm.room_number,
               (SELECT COALESCE(SUM(amount),0) FROM folio_charges WHERE reservation_id=r.id) AS folio
        FROM reservations r
        JOIN guests g ON g.id=r.guest_id
        LEFT JOIN rooms rm ON rm.id=r.room_id
        WHERE r.status IN ('checked_in','checked_out')
        ORDER BY FIELD(r.status,'checked_in','checked_out'), r.check_out")->fetchAll();
}

require __DIR__ . '/includes/header.php';
?>

<?php if ($resId): ?>
    <a href="billing.php" class="btn btn-ghost btn-sm" style="margin-bottom:16px">← All folios</a>

    <div class="grid cols-3">
        <!-- Folio -->
        <div class="card" style="grid-column:span 2">
            <div class="card-head">
                <div>
                    <h3>Folio · <?= e($res['first_name'].' '.$res['last_name']) ?></h3>
                    <div class="t-muted"><?= e($res['code']) ?> · Room <?= e($res['room_number'] ?? '—') ?> · <?= e($res['room_type']) ?></div>
                </div>
                <span class="badge <?= status_class($res['status']) ?>"><?= e(humanise($res['status'])) ?></span>
            </div>
            <div class="table-wrap">
                <table class="data">
                    <thead><tr><th>Posted</th><th>Description</th><th>Category</th><th class="right">Qty</th><th class="right">Unit</th><th class="right">Amount</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($charges as $c): ?>
                        <tr>
                            <td class="t-muted mono"><?= e(date('d M H:i', strtotime($c['posted_at']))) ?></td>
                            <td class="t-strong"><?= e($c['description']) ?></td>
                            <td class="t-muted"><?= e(humanise($c['category'])) ?></td>
                            <td class="right"><?= (int)$c['qty'] ?></td>
                            <td class="right mono"><?= money($c['unit_price']) ?></td>
                            <td class="right mono t-strong"><?= money($c['amount']) ?></td>
                            <td class="right">
                                <form method="post" data-confirm="Remove this charge?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_charge">
                                    <input type="hidden" name="reservation_id" value="<?= $resId ?>">
                                    <input type="hidden" name="charge_id" value="<?= (int)$c['id'] ?>">
                                    <button class="x" title="Remove">×</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if(!$charges): ?><tr><td colspan="7" class="center t-muted">No charges posted yet.</td></tr><?php endif; ?>
                    </tbody>
                    <tfoot>
                        <tr><td colspan="5" class="right t-muted">Subtotal</td><td class="right mono"><?= money($sub) ?></td><td></td></tr>
                        <tr><td colspan="5" class="right t-muted">Tax (<?= e(tax_rate()) ?>%)</td><td class="right mono"><?= money($tax) ?></td><td></td></tr>
                        <tr><td colspan="5" class="right t-strong">Total</td><td class="right mono t-strong" style="font-size:16px"><?= money($tot) ?></td><td></td></tr>
                    </tfoot>
                </table>
            </div>
            <div class="card-body" style="border-top:1px solid var(--line)">
                <form method="post" class="form-grid">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="add_charge">
                    <input type="hidden" name="reservation_id" value="<?= $resId ?>">
                    <div class="field"><label>Add charge — description</label><input name="description" required placeholder="Laundry service"></div>
                    <div class="field"><label>Category</label>
                        <select name="category">
                            <?php foreach (['other','restaurant','bar','spa','room_service','minibar'] as $c): ?>
                                <option value="<?= $c ?>"><?= e(humanise($c)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field"><label>Qty</label><input type="number" name="qty" value="1" min="1"></div>
                    <div class="field"><label>Unit price</label><input type="number" step="0.01" name="unit_price" value="0" required></div>
                    <div class="field full"><button class="btn btn-ghost">+ Add to folio</button></div>
                </form>
            </div>
        </div>

        <!-- Settlement -->
        <div class="vstack">
            <div class="card">
                <div class="card-head"><h3>Settlement</h3></div>
                <div class="card-body vstack">
                    <?php if (!$latestInv): ?>
                        <p class="t-muted">Generate an invoice to lock in charges and take payment.</p>
                        <form method="post">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="generate_invoice">
                            <input type="hidden" name="reservation_id" value="<?= $resId ?>">
                            <button class="btn" <?= $charges?'':'disabled' ?>>Generate invoice</button>
                        </form>
                    <?php else:
                        $balance = $latestInv['total'] - $paid; ?>
                        <div class="hstack" style="justify-content:space-between">
                            <span class="t-muted">Invoice</span><span class="mono t-strong"><?= e($latestInv['invoice_no']) ?></span>
                        </div>
                        <div class="hstack" style="justify-content:space-between">
                            <span class="t-muted">Total</span><span class="mono"><?= money($latestInv['total']) ?></span>
                        </div>
                        <div class="hstack" style="justify-content:space-between">
                            <span class="t-muted">Paid</span><span class="mono"><?= money($paid) ?></span>
                        </div>
                        <div class="hstack" style="justify-content:space-between">
                            <span class="t-strong">Balance</span><span class="mono t-strong"><?= money($balance) ?></span>
                        </div>
                        <span class="badge <?= status_class($latestInv['status']) ?>"><?= e(humanise($latestInv['status'])) ?></span>

                        <?php if ($balance > 0.001): ?>
                        <hr class="sep">
                        <form method="post" class="vstack">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="record_payment">
                            <input type="hidden" name="invoice_id" value="<?= (int)$latestInv['id'] ?>">
                            <div class="field"><label>Amount</label><input type="number" step="0.01" name="amount" value="<?= number_format($balance,2,'.','') ?>" required></div>
                            <div class="field"><label>Method</label>
                                <select name="method">
                                    <?php foreach (['card','cash','bank_transfer','online'] as $m): ?>
                                        <option value="<?= $m ?>"><?= e(humanise($m)) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="field"><label>Reference</label><input name="reference" placeholder="Auth code / txn id"></div>
                            <button class="btn btn-success">Record payment</button>
                        </form>
                        <?php endif; ?>
                        <a class="btn btn-ghost btn-sm" href="invoice.php?id=<?= (int)$latestInv['id'] ?>" target="_blank">View / print invoice ↗</a>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($res['status'] === 'checked_in'): ?>
            <div class="card">
                <div class="card-body">
                    <form method="post" data-confirm="Check this guest out? The room will be released and flagged for cleaning.">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="checkout">
                        <input type="hidden" name="reservation_id" value="<?= $resId ?>">
                        <button class="btn btn-danger" style="width:100%;justify-content:center">Check out guest</button>
                    </form>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>

<?php else: ?>
    <!-- FOLIO LIST -->
    <div class="card">
        <div class="card-head"><h3>Open & recent folios</h3></div>
        <div class="table-wrap">
            <table class="data">
                <thead><tr><th>Code</th><th>Guest</th><th>Room</th><th>Status</th><th class="right">Folio balance</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($open as $o): ?>
                    <tr>
                        <td class="mono"><?= e($o['code']) ?></td>
                        <td class="t-strong"><?= e($o['first_name'].' '.$o['last_name']) ?></td>
                        <td><span class="tag"><?= e($o['room_number'] ?? '—') ?></span></td>
                        <td><span class="badge <?= status_class($o['status']) ?>"><?= e(humanise($o['status'])) ?></span></td>
                        <td class="right mono t-strong"><?= money($o['folio']) ?></td>
                        <td class="right"><a class="btn btn-sm btn-outline" href="billing.php?reservation=<?= (int)$o['id'] ?>">Open folio</a></td>
                    </tr>
                <?php endforeach; ?>
                <?php if(!$open): ?><tr><td colspan="6" class="center t-muted">No open folios.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
