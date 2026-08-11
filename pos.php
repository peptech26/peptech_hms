<?php
require_once __DIR__ . '/includes/auth.php';
require_login();
$PAGE_TITLE = 'Point of Sale';
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'post_charge') {
        $resId   = (int)$_POST['reservation_id'];
        $desc    = trim($_POST['description']);
        $cat     = $_POST['category'] ?? 'other';
        $qty     = max(1, (int)$_POST['qty']);
        $unit    = (float)$_POST['unit_price'];
        $amount  = $qty * $unit;
        if ($resId && $desc !== '') {
            $pdo->prepare("INSERT INTO folio_charges (reservation_id,description,category,qty,unit_price,amount,posted_by)
                           VALUES (?,?,?,?,?,?,?)")
                ->execute([$resId,$desc,$cat,$qty,$unit,$amount,current_user()['id']]);
            flash("Charge of ".money($amount)." posted to folio.");
        } else {
            flash('Choose a guest and enter a charge.', 'error');
        }
    }
    header('Location: pos.php');
    exit;
}

$inHouse = $pdo->query("
    SELECT r.id, r.code, g.first_name, g.last_name, rm.room_number
    FROM reservations r
    JOIN guests g ON g.id=r.guest_id
    LEFT JOIN rooms rm ON rm.id=r.room_id
    WHERE r.status='checked_in'
    ORDER BY rm.room_number")->fetchAll();

$outlets = $pdo->query("SELECT * FROM pos_outlets ORDER BY name")->fetchAll();
$items   = $pdo->query("SELECT pi.*, po.kind FROM pos_items pi JOIN pos_outlets po ON po.id=pi.outlet_id ORDER BY po.name, pi.name")->fetchAll();

$recent = $pdo->query("
    SELECT fc.*, r.code, g.first_name, g.last_name, rm.room_number
    FROM folio_charges fc
    JOIN reservations r ON r.id=fc.reservation_id
    JOIN guests g ON g.id=r.guest_id
    LEFT JOIN rooms rm ON rm.id=r.room_id
    WHERE fc.category<>'room'
    ORDER BY fc.posted_at DESC LIMIT 12")->fetchAll();

require __DIR__ . '/includes/header.php';
?>

<div class="grid cols-3">
    <!-- Charge entry -->
    <div class="card" style="grid-column:span 1">
        <div class="card-head"><h3>Post a charge</h3></div>
        <div class="card-body">
            <?php if (!$inHouse): ?>
                <div class="empty"><div class="big">$</div>No in-house guests to charge.</div>
            <?php else: ?>
            <form method="post" class="vstack">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="post_charge">
                <div class="field">
                    <label>Guest / room</label>
                    <select name="reservation_id" required>
                        <?php foreach ($inHouse as $r): ?>
                            <option value="<?= (int)$r['id'] ?>">
                                Rm <?= e($r['room_number'] ?? '—') ?> · <?= e($r['first_name'].' '.$r['last_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>Menu item (optional)</label>
                    <select id="posItem" onchange="posItemChosen(this); mapCategory(this)">
                        <option value="" data-price="0" data-cat="other">— custom charge —</option>
                        <?php foreach ($outlets as $o):
                            $opts = array_filter($items, fn($i)=>$i['outlet_id']==$o['id']);
                            if(!$opts) continue; ?>
                            <optgroup label="<?= e($o['name']) ?>">
                                <?php foreach ($opts as $i): ?>
                                    <option value="<?= e($i['name']) ?>" data-price="<?= e($i['price']) ?>" data-cat="<?= e($o['kind']) ?>">
                                        <?= e($i['name']) ?> — <?= money($i['price']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field"><label>Description</label><input name="description" id="posDesc" required placeholder="e.g. Signature Cocktail"></div>
                <div class="field">
                    <label>Category</label>
                    <select name="category" id="posCat">
                        <?php foreach (['restaurant','bar','spa','room_service','minibar','other'] as $c): ?>
                            <option value="<?= $c ?>"><?= e(humanise($c)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-grid">
                    <div class="field"><label>Qty</label><input type="number" name="qty" value="1" min="1"></div>
                    <div class="field"><label>Unit price</label><input type="number" step="0.01" name="unit_price" id="unit_price" value="0" required></div>
                </div>
                <button class="btn">Post to folio</button>
            </form>
            <?php endif; ?>
        </div>
    </div>

    <!-- Outlets + recent -->
    <div class="card" style="grid-column:span 2">
        <div class="card-head"><h3>Recent postings</h3><span class="tag">last 12</span></div>
        <div class="table-wrap">
            <table class="data">
                <thead><tr><th>Time</th><th>Guest</th><th>Room</th><th>Item</th><th>Category</th><th class="right">Amount</th></tr></thead>
                <tbody>
                <?php foreach ($recent as $c): ?>
                    <tr>
                        <td class="t-muted mono"><?= e(date('d M H:i', strtotime($c['posted_at']))) ?></td>
                        <td><?= e($c['first_name'].' '.$c['last_name']) ?></td>
                        <td><span class="tag"><?= e($c['room_number'] ?? '—') ?></span></td>
                        <td><?= e($c['description']) ?> <span class="t-muted">×<?= (int)$c['qty'] ?></span></td>
                        <td class="t-muted"><?= e(humanise($c['category'])) ?></td>
                        <td class="right mono t-strong"><?= money($c['amount']) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if(!$recent): ?><tr><td colspan="6" class="center t-muted">No POS charges yet.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
// when a menu item is chosen, copy its name into description and map the category
function mapCategory(sel){
  const opt = sel.options[sel.selectedIndex];
  if(sel.value){ document.getElementById('posDesc').value = sel.value; }
  const cat = opt.dataset.cat || 'other';
  const catSel = document.getElementById('posCat');
  const map = {restaurant:'restaurant',bar:'bar',spa:'spa',room_service:'room_service',minibar:'minibar'};
  catSel.value = map[cat] || 'other';
}
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
