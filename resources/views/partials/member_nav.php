<?php
// Header account area. Guests get the sign-in button that opens the member modal (partials/member_modal).
$navMember=app(\App\Repositories\MemberRepository::class);
$navCurrent=$navMember->current();
?>
<div class="member-nav">
<?php if (!$navCurrent): ?>
 <button type="button" class="member-nav-login" data-member-open="login"><i class="material-icons" aria-hidden="true">person</i><span>เข้าสู่ระบบ</span></button>
<?php else: $navCount=count($navMember->favorite_ids()); ?>
 <a class="member-nav-favorites" href="<?= base_url().'account/favorites' ?>" aria-label="รายการโปรด <?= $navCount ?> โปรแกรม"><i class="material-icons" aria-hidden="true">favorite</i><span data-favorite-count<?= $navCount ? '' : ' hidden' ?>><?= $navCount ?></span></a>
 <details class="member-menu">
  <summary aria-label="เมนูบัญชีของ <?= e($navCurrent['name']) ?>"><span class="member-avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($navCurrent['name'],0,1))) ?></span><span class="member-name"><?= e($navCurrent['name']) ?></span><i class="material-icons" aria-hidden="true">expand_more</i></summary>
  <div class="member-menu-panel">
   <p><strong><?= e($navCurrent['name']) ?></strong><small><?= e($navCurrent['email']) ?></small><?php if ($navCurrent['role']==='admin'): ?><span class="member-role">แอดมิน</span><?php endif ?></p>
   <a href="<?= base_url().'account/bookings' ?>"><i class="material-icons" aria-hidden="true">confirmation_number</i>การจองของฉัน</a>
   <a href="<?= base_url().'account/favorites' ?>"><i class="material-icons" aria-hidden="true">favorite</i>รายการโปรด</a>
   <a href="<?= base_url().'account/profile' ?>"><i class="material-icons" aria-hidden="true">manage_accounts</i>ข้อมูลบัญชี</a>
   <form method="post" action="<?= base_url().'account/logout' ?>"><?= csrf_field() ?><button type="submit"><i class="material-icons" aria-hidden="true">logout</i>ออกจากระบบ</button></form>
  </div>
 </details>
<?php endif ?>
</div>
