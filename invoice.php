<?php
require_once __DIR__ . '/includes/auth.php';
require_login();
$pdo = db();

$invId = (int)($_GET['id'] ?? 0);
$inv = $pdo->prepare("
    SELECT i.*, r.code, r.check_in, r.check_out, rt.name room_type, rm.room_number,
           g.first_name, g.last_name, g.email, g.phone, g.country
    FROM invoices i
    JOIN reservations r ON r.id=i.reservation_id
    JOIN guests g ON g.id=r.guest_id
    JOIN room_types rt ON rt.id=r.room_type_id
    LEFT JOIN rooms rm ON rm.id=r.room_id
    WHERE i.id=?");
$inv->execute([$invId]);
$inv = $inv->fetch();
if (!$inv) { http_response_code(404); die('Invoice not found.'); }

$charges = $pdo->query("SELECT * FROM folio_charges WHERE reservation_id=".(int)$inv['reservation_id']." ORDER BY posted_at")->fetchAll();
$payments = $pdo->query("SELECT * FROM payments WHERE invoice_id=$invId ORDER BY paid_at")->fetchAll();
$paid = array_sum(array_column($payments, 'amount'));
$balance = $inv['total'] - $paid;
$s = settings();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Invoice <?= e($inv['invoice_no']) ?></title>
<style>
  *{box-sizing:border-box;font-family:'Inter',Arial,sans-serif}
  body{margin:0;background:#f4f6fb;color:#1a2233;padding:30px}
  .sheet{max-width:820px;margin:0 auto;background:#fff;border-radius:14px;box-shadow:0 8px 30px rgba(0,0,0,.08);padding:44px}
  .head{display:flex;justify-content:space-between;align-items:flex-start;border-bottom:2px solid #0f2440;padding-bottom:20px;margin-bottom:24px}
  .hotel{font-size:22px;font-weight:750;color:#0f2440}
  .hotel small{display:block;font-weight:400;color:#6b7688;font-size:12.5px;margin-top:6px;line-height:1.6}
  .doc h1{margin:0;font-size:26px;letter-spacing:.02em;color:#2f6df6}
  .doc .meta{text-align:right;color:#6b7688;font-size:13px;margin-top:6px;line-height:1.7}
  .parties{display:flex;justify-content:space-between;margin-bottom:26px;gap:20px}
  .parties h4{margin:0 0 6px;font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:#95a0b3}
  .parties div{font-size:14px;line-height:1.7}
  table{width:100%;border-collapse:collapse;font-size:14px;margin-bottom:18px}
  th{text-align:left;background:#f4f6fb;padding:11px 14px;font-size:11px;text-transform:uppercase;letter-spacing:.04em;color:#6b7688}
  td{padding:11px 14px;border-bottom:1px solid #eef1f6}
  .r{text-align:right}
  .totals{width:300px;margin-left:auto;font-size:14px}
  .totals td{border:0;padding:6px 14px}
  .totals .grand td{border-top:2px solid #0f2440;font-weight:750;font-size:16px;padding-top:12px}
  .badge{display:inline-block;padding:4px 12px;border-radius:99px;font-size:12px;font-weight:700}
  .paid{background:#e7f7ec;color:#16a34a}.unpaid{background:#fdf1e0;color:#d97706}.partial{background:#e7efff;color:#2563eb}
  .foot{margin-top:34px;color:#95a0b3;font-size:12px;text-align:center;border-top:1px solid #eef1f6;padding-top:18px}
  .actions{max-width:820px;margin:0 auto 16px;display:flex;gap:10px;justify-content:flex-end}
  .btn{padding:9px 16px;border-radius:10px;border:0;background:#2f6df6;color:#fff;font-weight:600;cursor:pointer;text-decoration:none;font-size:13.5px}
  .btn.ghost{background:#fff;border:1px solid #e6eaf2;color:#1a2233}
  @media print{body{background:#fff;padding:0}.actions{display:none}.sheet{box-shadow:none;border-radius:0}}
</style>
</head>
<body>
<div class="actions">
  <a class="btn ghost" href="billing.php?reservation=<?= (int)$inv['reservation_id'] ?>">← Back to folio</a>
  <button class="btn" onclick="window.print()">Print / Save PDF</button>
</div>

<div class="sheet">
  <div class="head">
    <div>
      <div class="hotel"><?= e($s['hotel_name']) ?>
        <small><?= e($s['address']) ?><br><?= e($s['phone']) ?> · <?= e($s['email']) ?></small>
      </div>
    </div>
    <div class="doc">
      <h1>INVOICE</h1>
      <div class="meta">
        <?= e($inv['invoice_no']) ?><br>
        Issued <?= e(date('d M Y', strtotime($inv['created_at']))) ?><br>
        <span class="badge <?= e($inv['status']) ?>"><?= e(strtoupper($inv['status'])) ?></span>
      </div>
    </div>
  </div>

  <div class="parties">
    <div>
      <h4>Billed to</h4>
      <div>
        <strong><?= e($inv['first_name'].' '.$inv['last_name']) ?></strong><br>
        <?= e($inv['email'] ?: '') ?><br>
        <?= e($inv['phone'] ?: '') ?> <?= $inv['country'] ? '· '.e($inv['country']) : '' ?>
      </div>
    </div>
    <div class="r">
      <h4>Stay details</h4>
      <div>
        Reservation <strong><?= e($inv['code']) ?></strong><br>
        <?= e($inv['room_type']) ?> · Room <?= e($inv['room_number'] ?? '—') ?><br>
        <?= e($inv['check_in']) ?> → <?= e($inv['check_out']) ?> (<?= nights($inv['check_in'],$inv['check_out']) ?> nights)
      </div>
    </div>
  </div>

  <table>
    <thead><tr><th>Description</th><th>Category</th><th class="r">Qty</th><th class="r">Unit</th><th class="r">Amount</th></tr></thead>
    <tbody>
    <?php foreach ($charges as $c): ?>
      <tr>
        <td><?= e($c['description']) ?></td>
        <td><?= e(humanise($c['category'])) ?></td>
        <td class="r"><?= (int)$c['qty'] ?></td>
        <td class="r"><?= money($c['unit_price']) ?></td>
        <td class="r"><?= money($c['amount']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>

  <table class="totals">
    <tr><td>Subtotal</td><td class="r"><?= money($inv['subtotal']) ?></td></tr>
    <tr><td>Tax (<?= e(tax_rate()) ?>%)</td><td class="r"><?= money($inv['tax_amount']) ?></td></tr>
    <tr class="grand"><td>Total</td><td class="r"><?= money($inv['total']) ?></td></tr>
    <tr><td>Paid</td><td class="r"><?= money($paid) ?></td></tr>
    <tr><td><strong>Balance due</strong></td><td class="r"><strong><?= money($balance) ?></strong></td></tr>
  </table>

  <?php if ($payments): ?>
  <h4 style="color:#95a0b3;font-size:11px;text-transform:uppercase;letter-spacing:.05em;margin-top:26px">Payments received</h4>
  <table>
    <thead><tr><th>Date</th><th>Method</th><th>Reference</th><th class="r">Amount</th></tr></thead>
    <tbody>
    <?php foreach ($payments as $p): ?>
      <tr>
        <td><?= e(date('d M Y H:i', strtotime($p['paid_at']))) ?></td>
        <td><?= e(humanise($p['method'])) ?></td>
        <td><?= e($p['reference'] ?: '—') ?></td>
        <td class="r"><?= money($p['amount']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <div class="foot">
    Thank you for staying at <?= e($s['hotel_name']) ?>. This invoice was generated by the Aurora PMS.
  </div>
</div>
</body>
</html>
