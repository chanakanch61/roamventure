<?php
// Status comes straight from the booking and its payments, so whatever staff change in /admin/bookings shows here on the next visit.
$paymentNote=function ($b) {
    if ($b['status']!=='confirmed') return '';
    if ((int)$b['pending_slips']>0) return 'รอตรวจสลิป';
    $total=(float)($b['invoice_total'] ?? $b['total_price']);
    $paid=(float)$b['paid_amount'];
    if ($b['invoice_total']===null) return 'รอใบแจ้งหนี้';
    if ($paid<=0) return 'รอชำระเงิน';
    return $paid+0.004>=$total ? 'ชำระครบแล้ว' : 'ชำระแล้ว ฿'.money($paid).' · คงเหลือ ฿'.money($total-$paid);
};
$statusHint=['new'=>'ทีมงานกำลังตรวจสอบคำขอ และจะติดต่อกลับตามข้อมูลที่ให้ไว้','contacted'=>'ทีมงานติดต่อคุณแล้ว รอยืนยันรายละเอียด','confirmed'=>'ยืนยันการจองแล้ว ดูใบแจ้งหนี้และชำระเงินได้ในรายละเอียด','cancelled'=>'คำขอนี้ถูกยกเลิก'];
$claimOld=session('claim_old') ?: [];
?>
<section class="container billing-page account-page">
<?php load_view('account/nav'); ?>
<div class="account-bookings">
<?php foreach ($bookings as $b): $note=$paymentNote($b); ?>
 <article class="panel account-booking">
  <img src="<?= tour_image($b['tour_cover'] ?? '') ?>" alt="" loading="lazy" width="160" height="120">
  <div class="account-booking-main">
   <p class="account-booking-ref"><b><?= e($b['reference']) ?></b> · จองเมื่อ <?= e(thai_date($b['created_at'])) ?></p>
   <h2><?= e($b['tour_title']) ?></h2>
   <p><?= e(thai_date($b['start_date'])) ?> – <?= e(thai_date($b['end_date'])) ?> · <?= (int)($b['traveler_count'] ?: $b['group_size']) ?> ท่าน · ฿<?= money($b['total_price']) ?></p>
   <p class="account-booking-status"><span class="pill <?= e($b['status']) ?>"><?= e(status_label($b['status'])) ?></span><?php if ($note): ?><span class="pill account-pay"><?= e($note) ?></span><?php endif ?></p>
   <p class="account-booking-hint"><?= e($statusHint[$b['status']] ?? '') ?></p>
  </div>
  <?php if ($b['access_token']): ?><a class="outline-link" href="<?= base_url().'booking/detail/'.e($b['access_token']) ?>">ดูรายละเอียด <i class="material-icons" aria-hidden="true">arrow_forward</i></a><?php endif ?>
 </article>
<?php endforeach ?>
<?php if (!$bookings): ?><div class="panel account-empty"><i class="material-icons" aria-hidden="true">luggage</i><h2>ยังไม่มีการจอง</h2><p>การจองที่ส่งขณะเข้าสู่ระบบจะแสดงที่นี่ พร้อมสถานะล่าสุดจากทีมงาน</p><a class="btn" href="<?= base_url().'tours' ?>">ดูโปรแกรมทัวร์</a></div><?php endif ?>
</div>
<details class="panel account-claim"<?= $claimOld ? ' open' : '' ?>>
 <summary>เคยจองโดยไม่ได้เข้าสู่ระบบ? เพิ่มการจองเดิมเข้าบัญชี</summary>
 <form method="post" action="<?= base_url().'account/bookings' ?>" class="account-claim-form"><?= csrf_field() ?>
  <label><span>เลขอ้างอิงการจอง</span><input name="reference" required maxlength="30" placeholder="เช่น RV-261126-AB12CD34" value="<?= e($claimOld['reference'] ?? '') ?>"></label>
  <label><span>เบอร์โทรศัพท์ที่ใช้จอง</span><input type="tel" name="phone" required maxlength="25" autocomplete="tel"></label>
  <button class="btn" type="submit">เพิ่มการจอง</button>
 </form>
 <p>เลขอ้างอิงอยู่ในอีเมลยืนยันคำขอจอง ต้องใช้เบอร์โทรศัพท์เดียวกับที่กรอกตอนจอง</p>
</details>
</section>
