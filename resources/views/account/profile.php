<?php $fieldError=fn ($key) => isset($errors[$key]) ? '<small class="account-field-error">'.e($errors[$key]).'</small>' : ''; ?>
<section class="container billing-page account-page">
<?php load_view('account/nav'); ?>
<?php if ($errors): ?><div class="notice error" role="alert">กรุณาตรวจสอบข้อมูลอีกครั้ง</div><?php endif ?>
<form method="post" class="panel account-profile" novalidate><?= csrf_field() ?>
 <h2>ข้อมูลติดต่อ</h2>
 <p>ใช้เติมแบบฟอร์มจองให้อัตโนมัติ อีเมล <b><?= e(app(\App\Repositories\MemberRepository::class)->current()['email']) ?></b> ใช้เข้าสู่ระบบและเปลี่ยนไม่ได้</p>
 <div class="member-form-grid"><label><span>ชื่อ-นามสกุล</span><input name="name" required maxlength="120" autocomplete="name" value="<?= e($old['name'] ?? '') ?>"><?= $fieldError('name') ?></label>
 <label><span>เบอร์โทรศัพท์</span><input type="tel" name="phone" required maxlength="25" autocomplete="tel" value="<?= e($old['phone'] ?? '') ?>"><?= $fieldError('phone') ?></label></div>
 <label><span>LINE ID</span><input name="line_id" maxlength="100" value="<?= e($old['line_id'] ?? '') ?>"><?= $fieldError('line_id') ?></label>
 <h2>เปลี่ยนรหัสผ่าน</h2>
 <p>เว้นว่างไว้ถ้าไม่ต้องการเปลี่ยน การเปลี่ยนรหัสผ่านจะออกจากระบบในอุปกรณ์อื่นทั้งหมด</p>
 <label><span>รหัสผ่านปัจจุบัน</span><input type="password" name="current_password" maxlength="72" autocomplete="current-password"><?= $fieldError('current_password') ?></label>
 <div class="member-form-grid"><label><span>รหัสผ่านใหม่</span><input type="password" name="new_password" minlength="8" maxlength="72" autocomplete="new-password"><?= $fieldError('new_password') ?></label>
 <label><span>ยืนยันรหัสผ่านใหม่</span><input type="password" name="password_confirm" minlength="8" maxlength="72" autocomplete="new-password"><?= $fieldError('password_confirm') ?></label></div>
 <button class="btn" type="submit">บันทึก</button>
</form>
</section>
