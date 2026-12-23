<?php
// Staff correct a booking (BillingAdminController::edit_booking()). $old refills the form after an error.
$b = $booking;
$o = $old ?? [];
$val = fn ($key, $fallback) => e(is_string($o[$key] ?? null) ? $o[$key] : (string) $fallback);
$num = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
$s = $billing_state;
$private = !empty($b['package_snapshot']);
$package = $private ? (json_decode($b['package_snapshot'], true) ?: []) : [];
$cancelled = $b['status'] === 'cancelled';
$pending = array_filter($s['payments'], fn ($p) => $p['status'] === 'pending');
?>
<div class="section-head"><div><span class="eyebrow">EDIT BOOKING</span><h1>แก้ไขการจอง <?= e($b['reference']) ?></h1><p><?= e($b['tour_title']) ?> · <?= status_label($b['status']) ?></p></div><a class="outline-link" href="<?= base_url().'admin/bookings/'.(int) $b['id'] ?>">กลับหน้าการจอง</a></div>

<?php if ($s['invoice']): ?><p class="notice">ออกใบแจ้งหนี้ <?= e($s['invoice']['reference']) ?> แล้ว · รับชำระแล้ว ฿<?= money($s['paid'] / 100) ?> · ถ้าแก้จำนวนคน ห้อง ราคา หรือวันเดินทาง ยอดในใบแจ้งหนี้จะเปลี่ยนตาม รายการโอนที่ลูกค้าเริ่มไว้แต่ยังไม่ส่งสลิปจะถูกยกเลิก ใบเสร็จที่ออกไปแล้วไม่เปลี่ยน ถ้ายอดใหม่ต่ำกว่าเงินที่รับไว้ ระบบจะแสดงยอดที่ต้องคืนลูกค้า</p><?php endif ?>
<?php if ($pending): ?><p class="notice">มีสลิปรอตรวจ ต้องตรวจสลิปก่อนจึงจะแก้จำนวนคน ราคา หรือวันเดินทางได้ (แก้ข้อมูลผู้ติดต่อได้ตามปกติ)</p><?php endif ?>
<?php if ($cancelled): ?><p class="notice">การจองยกเลิกแล้ว แก้ได้เฉพาะข้อมูลผู้ติดต่อ</p><?php endif ?>

<form method="post" class="stack-form" data-booking-edit>
 <?= csrf_field() ?>
 <section class="panel">
  <h2>ข้อมูลผู้ติดต่อ</h2>
  <div class="form-grid">
   <label>ชื่อผู้ติดต่อ<input name="customer_name" maxlength="120" required value="<?= $val('customer_name', $b['customer_name']) ?>"></label>
   <label>เบอร์โทรศัพท์<input name="phone" maxlength="25" required value="<?= $val('phone', $b['phone']) ?>"></label>
   <label>อีเมล<input type="email" name="email" maxlength="190" value="<?= $val('email', $b['email']) ?>"></label>
   <label>LINE ID<input name="line_id" maxlength="100" value="<?= $val('line_id', $b['line_id']) ?>"></label>
  </div>
  <label>รายละเอียดเพิ่มเติม<textarea name="note" rows="3" maxlength="2000"><?= $val('note', $b['note']) ?></textarea></label>
 </section>

 <section class="panel">
  <h2>วันเดินทาง</h2>
  <?php if ($private): ?>
   <?php $days = (int) round((strtotime($b['end_date']) - strtotime($b['start_date'])) / 86400) + 1; ?>
   <label>วันเริ่มเดินทาง<input type="date" name="start_date" required value="<?= $val('start_date', $b['start_date']) ?>"<?= $cancelled ? ' readonly' : '' ?>></label>
   <p class="fineprint">แพ็กเกจส่วนตัว <?= $days ?> วัน · วันกลับคำนวณให้อัตโนมัติ · ตอนนี้ <?= thai_date($b['start_date']) ?> – <?= thai_date($b['end_date']) ?> · ระบบไม่เช็กวันปิดรับหรือวันห้ามเดินทางของพีเรียด กรุณาตรวจเอง</p>
  <?php else: ?>
   <label>รอบเดินทาง<select name="departure_id"<?= $cancelled ? ' disabled' : '' ?>>
    <?php $picked = (int) ($o['departure_id'] ?? $b['departure_id']); foreach ($periods as $p): $own = (int) $p['id'] === (int) $b['departure_id']; $free = (int) $p['seats_available'] + ($own && $b['status'] === 'confirmed' ? (int) $b['traveler_count'] : 0); ?>
     <option value="<?= (int) $p['id'] ?>"<?= (int) $p['id'] === $picked ? ' selected' : '' ?>><?= thai_date($p['start_date']) ?> – <?= thai_date($p['end_date']) ?> · ฿<?= money($p['price_per_person']) ?>/ท่าน · ว่าง <?= $free ?> ที่<?= $own ? ' (รอบปัจจุบัน)' : '' ?><?= !$p['active'] ? ' · ปิดรับ' : '' ?></option>
    <?php endforeach ?>
   </select></label>
   <p class="fineprint">ย้ายได้เฉพาะรอบของโปรแกรมเดียวกันที่ยังไม่ถึงวันเดินทาง ราคาต่อท่านไม่เปลี่ยนตามรอบอัตโนมัติ ถ้ารอบใหม่ราคาต่างกัน ให้แก้ราคาด้านล่างด้วย</p>
  <?php endif ?>
 </section>

 <section class="panel">
  <h2>ผู้เดินทาง ห้องพัก และราคา</h2>
  <div class="form-grid">
   <label>จำนวนผู้เดินทาง (ท่าน)<input type="number" name="traveler_count" min="1" max="500" required value="<?= $val('traveler_count', (int) $b['traveler_count']) ?>"<?= $cancelled ? ' readonly' : '' ?> data-be-count></label>
   <label>ราคาต่อท่าน (บาท)<input name="price_per_person" inputmode="decimal" required value="<?= $val('price_per_person', $num($b['price_per_person'])) ?>"<?= $cancelled ? ' readonly' : '' ?> data-be-price></label>
  </div>
  <?php if ($room_available): ?>
   <div class="form-grid">
    <?php foreach (['twin' => 'ห้องคู่ 2 เตียงเดี่ยว', 'double' => 'ห้องคู่ 1 เตียงใหญ่', 'triple' => 'ห้องพัก 3 ท่าน', 'single' => 'ห้องเดี่ยว'] as $type => $label): ?>
     <label><?= $label ?> (ห้อง)<input type="number" name="<?= $type ?>_rooms" min="0" max="500" value="<?= $val($type.'_rooms', (int) ($b[$type.'_rooms'] ?? 0)) ?>"<?= $cancelled ? ' readonly' : '' ?> data-be-room="<?= $type === 'triple' ? 3 : ($type === 'single' ? 1 : 2) ?>"></label>
    <?php endforeach ?>
    <label>ค่าพักเดี่ยวต่อห้อง (บาท)<input name="single_supplement" inputmode="decimal" value="<?= $val('single_supplement', (float) $b['single_supplement'] > 0 ? $num($b['single_supplement']) : ($departure && $departure['single_supplement'] !== null ? $num($departure['single_supplement']) : '')) ?>"<?= $cancelled ? ' readonly' : '' ?> data-be-supplement></label>
   </div>
   <label class="checkbox"><input type="checkbox" name="free_single" value="1"<?= !empty($o['free_single']) ? ' checked' : '' ?>> มีห้องเดี่ยวแต่ไม่เก็บค่าพักเดี่ยว</label>
   <p class="fineprint" data-be-rooms-hint>ห้องคู่ 2 ท่าน · ห้องพัก 3 ท่าน · ห้องเดี่ยว 1 ท่าน รวมกันต้องเท่าจำนวนผู้เดินทาง</p>
  <?php else: ?>
   <p class="fineprint">โปรแกรมนี้ไม่มีที่พัก</p>
  <?php endif ?>
  <?php if ($rates): ?>
   <details><summary class="toggle">เรตราคาของพีเรียดนี้ (ไว้อ้างอิง ระบบไม่ใส่ราคาให้อัตโนมัติ)</summary>
    <div class="table-scroll"><table><thead><tr><th>ระดับบริการ</th><th>จำนวนคน</th><th>ราคาต่อท่าน</th></tr></thead><tbody>
     <?php foreach ($rates as $r): ?><tr<?= ($r['level'] ?? '') === ($package['level'] ?? '') ? ' class="is-current"' : '' ?>><td><?= e($r['level'] ?? '') ?></td><td><?= (int) $r['min'] ?>–<?= (int) $r['max'] ?> ท่าน</td><td>฿<?= money($r['price']) ?><?= !empty($r['discount']) ? ' (ลด '.(int) $r['discount'].'% ตอนจอง)' : '' ?></td></tr><?php endforeach ?>
    </tbody></table></div>
   </details>
  <?php elseif ($departure && !$private): ?>
   <p class="fineprint">ราคาปกติของรอบปัจจุบัน ฿<?= money($departure['price_per_person']) ?>/ท่าน<?= $departure['single_supplement'] !== null ? ' · พักเดี่ยว ฿'.money($departure['single_supplement']).'/ห้อง' : '' ?></p>
  <?php endif ?>
  <?php if ((float) ($b['addons_total'] ?? 0) > 0): ?><p class="fineprint">บริการเสริมที่เลือกตอนจอง ฿<?= money($b['addons_total']) ?> ยังรวมอยู่ในยอดเหมือนเดิม</p><?php endif ?>
  <div class="seat-summary"><div><span>ยอดค่าทัวร์เดิม</span><strong>฿<?= money($b['total_price']) ?></strong></div><div><span>ยอดค่าทัวร์ใหม่ (ประมาณ)</span><strong data-be-total data-addons="<?= e(number_format((float) ($b['addons_total'] ?? 0), 2, '.', '')) ?>">—</strong></div></div>
  <p class="fineprint">ค่าใช้จ่ายเพิ่มเติมที่รวมในยอดการจองยังคงอยู่ แก้ได้ในหน้าการจอง</p>
 </section>

 <section class="panel">
  <label>เหตุผลที่แก้ไข (บันทึกในประวัติ ลูกค้าไม่เห็น)<textarea name="edit_reason" rows="2" maxlength="500" placeholder="เช่น ลูกค้าเพิ่มผู้เดินทาง 1 ท่าน"><?= $val('edit_reason', '') ?></textarea></label>
  <button class="btn" type="submit">บันทึกการแก้ไข</button>
 </section>
</form>

<section class="panel" id="payment-terms">
 <h2>เงื่อนไขการชำระเงิน</h2>
 <?php $inv = $s['invoice']; ?>
 <?php if (!$inv): ?>
  <p class="fineprint">ยังไม่ได้ออกใบแจ้งหนี้ ตั้งเงื่อนไขมัดจำ / ชำระเต็มจำนวนได้ตอนเปลี่ยนสถานะเป็น "ยืนยันแล้ว" ในหน้าการจอง</p>
 <?php elseif ($b['status'] !== 'confirmed' || $b['start_date'] < date('Y-m-d')): ?>
  <p class="fineprint">แก้เงื่อนไขการชำระได้เฉพาะการจองที่ยืนยันแล้วและยังไม่ถึงวันเดินทาง</p>
 <?php else: $dt = fn ($v) => $v ? date('Y-m-d\TH:i', strtotime($v)) : ''; ?>
  <p>ตอนนี้: <?php if ($inv['deposit_enabled'] && $inv['deposit_amount'] > 0): ?>มัดจำ ฿<?= money($inv['deposit_amount']) ?> ภายใน <?= e($inv['payment_due_at']) ?> · ส่วนที่เหลือ ฿<?= money($inv['total_amount'] - $inv['deposit_amount']) ?> ภายใน <?= e($inv['balance_due_at']) ?><?php else: ?>ชำระเต็มจำนวน ฿<?= money($inv['total_amount']) ?> ภายใน <?= e($inv['payment_due_at']) ?><?php endif ?> · รับชำระแล้ว ฿<?= money($s['paid'] / 100) ?></p>
  <form method="post" action="<?= base_url().'admin/bookings/'.(int) $b['id'].'/terms' ?>" class="stack-form"><?= csrf_field() ?><input type="hidden" name="back" value="edit">
   <?php load_view('admin/payment_terms_fields', ['terms_program' => false, 'terms_total' => $inv['total_amount'], 'terms_paid' => $s['paid'] > 0, 'terms_old' => ['pay_mode' => $inv['deposit_enabled'] ? 'deposit' : 'full', 'deposit_amount' => $inv['deposit_enabled'] ? number_format((float) $inv['deposit_amount'], 2, '.', '') : '', 'deposit_due' => $inv['deposit_enabled'] ? $dt($inv['payment_due_at']) : '', 'balance_due' => $inv['deposit_enabled'] ? $dt($inv['balance_due_at']) : '', 'full_due' => $inv['deposit_enabled'] ? '' : $dt($inv['payment_due_at'])]]); ?>
   <p class="fineprint">ยอดรวมใช้ตามใบแจ้งหนี้ตอนนี้ ฿<?= money($inv['total_amount']) ?> ถ้าจะแก้จำนวนคนหรือราคาด้วย ให้กด "บันทึกการแก้ไข" ด้านบนก่อน แล้วค่อยตั้งเงื่อนไขนี้<?= $s['paid'] > 0 ? ' · รับเงินแล้ว วันชำระมัดจำเป็นวันที่ผ่านมาแล้วได้ แต่วันชำระส่วนที่เหลือต้องเป็นวันในอนาคต' : '' ?> · รายการโอนที่ลูกค้าเริ่มไว้แต่ยังไม่ส่งสลิปจะถูกยกเลิก<?= $pending ? ' · <b>มีสลิปรอตรวจ ต้องตรวจก่อนจึงจะบันทึกได้</b>' : '' ?></p>
   <button class="btn" type="submit">บันทึกเงื่อนไขการชำระ</button>
  </form>
 <?php endif ?>
</section>
<script>
(function () {
  var form = document.querySelector('[data-booking-edit]');
  if (!form) return;
  var n = function (el) { var v = parseFloat(String(el ? el.value : '').replace(/,/g, '')); return isNaN(v) ? 0 : v; };
  var out = form.querySelector('[data-be-total]');
  function update() {
    var count = n(form.querySelector('[data-be-count]'));
    var single = form.querySelector('[name=single_rooms]');
    var free = form.querySelector('[name=free_single]');
    var supplement = free && free.checked ? 0 : n(form.querySelector('[data-be-supplement]')) * n(single);
    var total = n(form.querySelector('[data-be-price]')) * count + supplement + parseFloat(out.dataset.addons || '0');
    out.textContent = '฿' + total.toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    var hint = form.querySelector('[data-be-rooms-hint]');
    if (hint) {
      var seats = 0;
      form.querySelectorAll('[data-be-room]').forEach(function (el) { seats += n(el) * parseInt(el.dataset.beRoom, 10); });
      hint.textContent = 'จัดห้องได้ ' + seats + ' ท่าน จากผู้เดินทาง ' + count + ' ท่าน' + (seats === count ? ' ✓' : ' · ยังไม่ครบหรือเกิน');
    }
  }
  form.addEventListener('input', update);
  form.addEventListener('change', update);
  update();
})();
</script>
