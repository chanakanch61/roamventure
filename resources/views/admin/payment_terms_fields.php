<?php
// Deposit / full-payment terms for one booking (BillingRepository::posted_terms()).
// $terms_old: values to refill; $terms_total: the bill in baht when known, to show the remaining amount;
// $terms_program: offer "use the program's rules" (false when changing an issued invoice).
$t = $terms_old ?? [];
$withProgram = $terms_program ?? true;
$mode = $t['pay_mode'] ?? ($withProgram ? 'program' : 'deposit');
$total = isset($terms_total) ? (float) $terms_total : null;
$min = date('Y-m-d\TH:i');
// After payment the deposit date is a record and may be in the past.
$paid = !empty($terms_paid);
$val = fn ($k) => e(is_string($t[$k] ?? null) ? $t[$k] : '');
?>
<fieldset class="pay-terms" data-pay-terms<?= $total !== null ? ' data-total="'.e(number_format($total, 2, '.', '')).'"' : '' ?>>
 <legend>เงื่อนไขการชำระเงิน</legend>
 <label>รูปแบบ<select name="pay_mode" data-terms-select>
  <?php if ($withProgram): ?><option value="program"<?= $mode === 'program' ? ' selected' : '' ?>>ตามเงื่อนไขของโปรแกรม</option><?php endif ?>
  <option value="deposit"<?= $mode === 'deposit' ? ' selected' : '' ?>>เก็บมัดจำ แล้วชำระส่วนที่เหลือภายหลัง</option>
  <option value="full"<?= $mode === 'full' ? ' selected' : '' ?>>ชำระเต็มจำนวนครั้งเดียว</option>
 </select></label>
 <?php if ($withProgram): ?><p class="fineprint" data-terms-mode="program">ใช้มัดจำต่อท่านและกำหนดวันของโปรแกรม และ "เวลาชำระหลังยืนยัน" ด้านบน</p><?php endif ?>
 <div class="form-grid" data-terms-mode="deposit">
  <label>ยอดมัดจำ (บาท)<input name="deposit_amount" inputmode="decimal" value="<?= $val('deposit_amount') ?>" placeholder="เช่น 10000" data-terms-deposit></label>
  <label>ชำระมัดจำภายใน<input type="datetime-local" name="deposit_due"<?= $paid ? '' : ' min="'.$min.'"' ?> value="<?= $val('deposit_due') ?>"></label>
  <label>ชำระส่วนที่เหลือภายใน<input type="datetime-local" name="balance_due" min="<?= $min ?>" value="<?= $val('balance_due') ?>"></label>
 </div>
 <?php if ($total !== null): ?><p class="fineprint" data-terms-mode="deposit">ยอดรวม ฿<?= money($total) ?> · ส่วนที่เหลือ <b data-terms-remaining>—</b></p><?php endif ?>
 <div class="form-grid" data-terms-mode="full">
  <label>ชำระเต็มจำนวนภายใน<input type="datetime-local" name="full_due" min="<?= $min ?>" value="<?= $val('full_due') ?>"></label>
 </div>
 <p class="fineprint">กำหนดชำระต้องไม่เกินวันเดินทาง ลูกค้าเลือกจ่ายมัดจำหรือจ่ายเต็มได้จนถึงกำหนดมัดจำ ค่าใช้จ่ายเพิ่มเติมที่เพิ่มภายหลังรวมอยู่ในส่วนที่เหลือ</p>
</fieldset>
