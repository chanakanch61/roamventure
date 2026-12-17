<?php
// Sign-in / sign-up dialog for every public page, driven by public/member.js. Forms post by script and get JSON
// back; the page reloads on success so the header, hearts and booking form pick up the account.
$modalMembers=app(\App\Repositories\MemberRepository::class);
$modalCurrent=$modalMembers->current();
$modalRecaptcha=app(\App\Support\Recaptcha::class)->site_key();
// A sign-up waiting for its emailed code reopens on the code step.
$modalPending=$modalCurrent ? null : $modalMembers->pending_signup();
?>
<?php if (!$modalCurrent): ?>
<dialog class="member-dialog" id="member-dialog" aria-labelledby="member-dialog-title"<?= session('member_login') ? ' data-open-on-load' : '' ?><?= $modalRecaptcha ? ' data-recaptcha="'.e($modalRecaptcha).'"' : '' ?><?= $modalPending ? ' data-pending-email="'.e($modalPending['email']).'" data-resend-in="'.(int)$modalPending['resend_in'].'"' : '' ?>>
 <div class="member-dialog-top"><h2 id="member-dialog-title">บัญชี RoamVenture</h2><button type="button" class="member-dialog-close" data-member-close aria-label="ปิด"><i class="material-icons" aria-hidden="true">close</i></button></div>
 <div class="member-tabs" role="tablist"><button type="button" role="tab" id="member-tab-login" aria-controls="member-login" aria-selected="true" data-member-tab="login">เข้าสู่ระบบ</button><button type="button" role="tab" id="member-tab-register" aria-controls="member-register" aria-selected="false" data-member-tab="register">สมัครสมาชิก</button></div>
 <p class="member-dialog-intro" data-member-reason hidden></p>
 <form class="member-form" id="member-login" role="tabpanel" aria-labelledby="member-tab-login" method="post" action="<?= base_url().'account/login' ?>" data-member-form novalidate>
  <?= csrf_field() ?>
  <p class="member-form-error" role="alert" data-form-error hidden></p>
  <label><span>อีเมล</span><input type="email" name="email" required maxlength="190" autocomplete="username"></label>
  <label><span>รหัสผ่าน</span><input type="password" name="password" required maxlength="72" autocomplete="current-password"></label>
  <button class="btn member-submit" type="submit">เข้าสู่ระบบ</button>
  <p class="member-switch">ยังไม่มีบัญชี? <button type="button" data-member-tab="register">สมัครสมาชิก</button></p>
 </form>
 <form class="member-form" id="member-register" role="tabpanel" aria-labelledby="member-tab-register" method="post" action="<?= base_url().'account/register' ?>" data-member-form novalidate hidden>
  <?= csrf_field() ?>
  <?php if ($modalRecaptcha): ?><input type="hidden" name="recaptcha_token" value=""><?php endif ?>
  <p class="member-form-error" role="alert" data-form-error hidden></p>
  <label><span>ชื่อ-นามสกุล</span><input name="name" required maxlength="120" autocomplete="name"><small data-field-error="name"></small></label>
  <div class="member-form-grid"><label><span>อีเมล</span><input type="email" name="email" required maxlength="190" autocomplete="email"><small data-field-error="email"></small></label>
  <label><span>เบอร์โทรศัพท์</span><input type="tel" name="phone" required maxlength="25" pattern="[0-9+() \-]{8,25}" autocomplete="tel"><small data-field-error="phone"></small></label></div>
  <div class="member-form-grid"><label><span>รหัสผ่าน</span><input type="password" name="password" required minlength="8" maxlength="72" autocomplete="new-password"><small data-field-error="password">อย่างน้อย 8 ตัวอักษร</small></label>
  <label><span>ยืนยันรหัสผ่าน</span><input type="password" name="password_confirm" required minlength="8" maxlength="72" autocomplete="new-password"><small data-field-error="password_confirm"></small></label></div>
  <label class="member-consent"><input type="checkbox" name="consent" value="1" required><span>ยอมรับ<a href="<?= base_url().'privacy' ?>" target="_blank" rel="noopener">นโยบายการใช้ข้อมูลส่วนบุคคล</a></span></label><small data-field-error="consent"></small>
  <input class="member-hp" type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">
  <button class="btn member-submit" type="submit">สมัครสมาชิก</button>
  <?php if ($modalRecaptcha): ?><p class="recaptcha-note">ป้องกันสแปมด้วย reCAPTCHA ภายใต้<a href="https://policies.google.com/privacy" target="_blank" rel="noopener">นโยบายความเป็นส่วนตัว</a>และ<a href="https://policies.google.com/terms" target="_blank" rel="noopener">ข้อกำหนด</a>ของ Google</p><?php endif ?>
  <p class="member-switch">มีบัญชีแล้ว? <button type="button" data-member-tab="login">เข้าสู่ระบบ</button></p>
 </form>
 <form class="member-form member-verify" id="member-verify" method="post" action="<?= base_url().'account/register/verify' ?>" data-member-form data-verify-form novalidate hidden aria-labelledby="member-verify-title">
  <?= csrf_field() ?>
  <span class="member-verify-icon" aria-hidden="true"><i class="material-icons">mark_email_read</i></span>
  <h3 id="member-verify-title">ยืนยันอีเมลของคุณ</h3>
  <p class="member-verify-to">เราส่งรหัส 6 หลักไปที่ <b data-verify-email></b><br>รหัสใช้ได้ 10 นาที หากไม่พบ กรุณาดูในโฟลเดอร์จดหมายขยะ</p>
  <p class="member-form-error" role="alert" data-form-error hidden></p>
  <label><span>รหัสยืนยัน</span><input class="member-code" name="code" required inputmode="numeric" pattern="[0-9]{6}" minlength="6" maxlength="6" autocomplete="one-time-code" placeholder="••••••"></label>
  <button class="btn member-submit" type="submit">ยืนยันและสร้างบัญชี</button>
  <p class="member-switch"><button type="button" data-verify-resend data-url="<?= base_url().'account/register/resend' ?>">ส่งรหัสใหม่</button><span data-verify-countdown></span> · <button type="button" data-verify-cancel data-url="<?= base_url().'account/register/cancel' ?>">ใช้อีเมลอื่น</button></p>
  <p class="member-verify-status" role="status" data-verify-status></p>
 </form>
</dialog>
<?php elseif ($modalCurrent['role']==='admin'): ?>
<div class="copy-bar" data-copy-bar hidden role="region" aria-label="คัดลอกข้อมูลโปรแกรม">
 <span><i class="material-icons" aria-hidden="true">checklist</i>เลือกแล้ว <strong data-copy-count>0</strong> โปรแกรม<span data-copy-periods></span></span>
 <button type="button" class="btn" data-copy-run data-url="<?= base_url().'account/copy-programs' ?>"><i class="material-icons" aria-hidden="true">content_copy</i>คัดลอก</button>
 <button type="button" class="copy-bar-clear" data-copy-clear>ล้าง</button>
 <span class="copy-bar-status" role="status" data-copy-status></span>
</div>
<?php endif ?>
