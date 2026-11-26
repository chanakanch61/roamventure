<section class="container billing-page account-page">
<?php load_view('account/nav'); ?>
<?php if (app(\App\Repositories\MemberRepository::class)->is_admin() && $cards): ?><p class="account-admin-tip"><i class="material-icons" aria-hidden="true">content_copy</i>ติ๊ก “เลือกคัดลอก” บนการ์ดหลายโปรแกรม แล้วกดคัดลอกที่แถบด้านล่าง เพื่อนำชื่อ ราคา รอบเดินทาง และลิงก์ไปส่งลูกค้า <button type="button" class="text-link" data-copy-all>เลือกทั้งหมดในหน้านี้</button></p><?php endif ?>
<?php if ($cards): ?><div class="tour-grid account-favorites"><?php foreach ($cards as $item) load_view('partials/card',['item'=>$item]); ?></div><?php endif ?>
<?php if ($closed): ?>
<section class="panel account-closed"><h2>ปิดรับจองแล้ว</h2><ul><?php foreach ($closed as $t): ?><li><span><?= e($t['title']) ?><small>รหัส <?= e($t['code']) ?></small></span><?php load_view('partials/member_actions',['item'=>$t,'actions_class'=>'on-closed','actions_label'=>false]); ?></li><?php endforeach ?></ul></section>
<?php endif ?>
<?php if (!$cards && !$closed): ?><div class="panel account-empty"><i class="material-icons" aria-hidden="true">favorite_border</i><h2>ยังไม่มีรายการโปรด</h2><p>กดรูปหัวใจบนโปรแกรมที่สนใจ เพื่อเก็บไว้ดูภายหลัง</p><a class="btn" href="<?= base_url().'tours' ?>">ดูโปรแกรมทัวร์</a></div><?php endif ?>
</section>
