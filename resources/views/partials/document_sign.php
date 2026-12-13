<?php
// Two signature boxes at the foot of a booking invoice / receipt. Each side: [title, name, second line, date or null].
// The company stamp (/admin/payment-settings) sits over the right line: the authorised signatory signs for the company.
$signDate=fn ($d) => $d ? 'วันที่ '.thai_date($d) : 'วันที่ ........./........./.........';
?>
<div class="doc-sign">
 <?php foreach (['left'=>$sign_left,'right'=>$sign_right] as $side=>[$title,$name,$sub,$date]): ?>
 <div class="doc-sign-box">
  <div class="doc-sign-space"><?php if ($side==='right' && !empty($sign_stamp)): ?><img class="doc-stamp" src="<?= e(base_url().$sign_stamp) ?>" alt="ตราประทับบริษัท"><?php endif ?></div>
  <div class="doc-sign-line"></div>
  <b><?= e($title) ?></b>
  <small><?= e($name) ?></small>
  <?php if ($sub !== ''): ?><small><?= e($sub) ?></small><?php endif ?>
  <small><?= e($signDate($date)) ?></small>
 </div>
 <?php endforeach ?>
</div>
