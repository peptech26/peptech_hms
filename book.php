<?php
require_once __DIR__ . '/includes/functions.php';   // no login required — public page
$pdo = db();
$s = settings();

$done = null; $error = '';
$roomTypes = $pdo->query("SELECT * FROM room_types ORDER BY base_rate")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $first = trim($_POST['first_name'] ?? '');
    $last  = trim($_POST['last_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $rtId  = (int)($_POST['room_type_id'] ?? 0);
    $ci    = $_POST['check_in'] ?? '';
    $co    = $_POST['check_out'] ?? '';

    if ($first && $last && $rtId && $ci && $co && $co > $ci) {
        $rt = $pdo->query("SELECT * FROM room_types WHERE id=$rtId")->fetch();
        $g = $pdo->prepare("INSERT INTO guests (first_name,last_name,email,phone) VALUES (?,?,?,?)");
        $g->execute([$first,$last,$email,$phone]);
        $gid = (int)$pdo->lastInsertId();
        $code = next_reservation_code();
        $pdo->prepare("INSERT INTO reservations (code,guest_id,room_type_id,check_in,check_out,adults,children,nightly_rate,source,status)
                       VALUES (?,?,?,?,?,?,?,?, 'direct','confirmed')")
            ->execute([$code,$gid,$rtId,$ci,$co,(int)($_POST['adults']??1),(int)($_POST['children']??0),$rt['base_rate']]);
        // pre-arrival confirmation log
        $pdo->prepare("INSERT INTO messages_log (guest_id,channel,subject,body,status) VALUES (?,?,?,?, 'sent')")
            ->execute([$gid,'email','Booking confirmed',"Confirmation {$code} for {$first}."]);
        $done = ['code'=>$code, 'type'=>$rt['name'], 'ci'=>$ci, 'co'=>$co, 'rate'=>$rt['base_rate'], 'nights'=>nights($ci,$co)];
    } else {
        $error = 'Please complete all fields and choose a valid date range.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Book your stay — <?= e($s['hotel_name']) ?></title>
<link rel="stylesheet" href="assets/css/style.css">
<style>
  body{background:radial-gradient(1200px 500px at 50% -10%,#1b3e73,#0f2440 60%);min-height:100vh}
  .wrap{max-width:860px;margin:0 auto;padding:40px 20px}
  .hero{color:#fff;text-align:center;margin-bottom:26px}
  .hero h1{font-size:32px}
  .hero p{color:#aebbd4;margin-top:8px}
  .types{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px;margin-bottom:24px}
  .rt{background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.12);border-radius:12px;padding:16px;color:#fff}
  .rt .p{font-size:20px;font-weight:750;margin-top:6px}
  .rt small{color:#aebbd4}
</style>
</head>
<body>
<div class="wrap">
  <div class="hero">
    <h1>◆ <?= e($s['hotel_name']) ?></h1>
    <p>Book direct — no booking fees, best available rate guaranteed.</p>
  </div>

  <?php if ($done): ?>
    <div class="card"><div class="card-body">
      <h2 style="color:var(--ok)">Booking confirmed ✓</h2>
      <p>Thank you! Your reservation <strong><?= e($done['code']) ?></strong> is confirmed.</p>
      <table class="data" style="margin-top:10px">
        <tr><td class="t-muted">Room type</td><td class="t-strong"><?= e($done['type']) ?></td></tr>
        <tr><td class="t-muted">Dates</td><td><?= e($done['ci']) ?> → <?= e($done['co']) ?> (<?= $done['nights'] ?> nights)</td></tr>
        <tr><td class="t-muted">Rate</td><td class="mono"><?= money($done['rate']) ?>/night · est. total <?= money($done['rate']*$done['nights']) ?></td></tr>
      </table>
      <a class="btn" href="book.php" style="margin-top:16px">Make another booking</a>
    </div></div>
  <?php else: ?>
    <div class="types">
      <?php foreach ($roomTypes as $t): ?>
        <div class="rt">
          <div><?= e($t['name']) ?></div>
          <div class="p"><?= money($t['base_rate']) ?><small>/night</small></div>
          <small><?= e($t['description']) ?></small>
        </div>
      <?php endforeach; ?>
    </div>

    <div class="card"><div class="card-body">
      <h3 style="margin-bottom:16px">Reserve your room</h3>
      <?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>
      <form method="post" class="form-grid">
        <?= csrf_field() ?>
        <div class="field"><label>First name</label><input name="first_name" required></div>
        <div class="field"><label>Last name</label><input name="last_name" required></div>
        <div class="field"><label>Email</label><input type="email" name="email"></div>
        <div class="field"><label>Phone</label><input name="phone"></div>
        <div class="field full"><label>Room type</label>
          <select name="room_type_id" required>
            <?php foreach ($roomTypes as $t): ?>
              <option value="<?= (int)$t['id'] ?>"><?= e($t['name']) ?> — <?= money($t['base_rate']) ?>/night</option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field"><label>Check-in</label><input type="date" name="check_in" value="<?= date('Y-m-d') ?>" required></div>
        <div class="field"><label>Check-out</label><input type="date" name="check_out" value="<?= date('Y-m-d',strtotime('+2 day')) ?>" required></div>
        <div class="field"><label>Adults</label><input type="number" name="adults" value="2" min="1"></div>
        <div class="field"><label>Children</label><input type="number" name="children" value="0" min="0"></div>
        <div class="field full"><button class="btn" style="width:100%;justify-content:center;padding:12px">Confirm booking</button></div>
      </form>
    </div></div>
  <?php endif; ?>

  <p style="text-align:center;color:#8896ad;margin-top:20px;font-size:13px">
    Staff? <a href="login.php" style="color:#aebbd4;text-decoration:underline">Sign in to the PMS</a>
  </p>
</div>
</body>
</html>
