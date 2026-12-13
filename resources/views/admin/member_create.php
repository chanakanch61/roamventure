<?php $roles=\App\Repositories\MemberRepository::ROLES; $err=fn($k)=>isset($errors[$k]) ? '<small class="field-error" role="alert">'.e($errors[$k]).'</small>' : ''; ?>
<div class="section-head"><div><span class="eyebrow">MEMBERS</span><h1>เพิ่มสมาชิก</h1><p>สร้างบัญชีให้ลูกค้าที่ติดต่อทางโทรศัพท์หรือหน้าร้าน ไม่ต้องยืนยันรหัสทางอีเมล แจ้งอีเมลและรหัสผ่านให้ลูกค้าเพื่อเข้าสู่ระบบ</p></div><a class="text-link" href="<?= base_url().'admin/members' ?>">← กลับรายการ</a></div>
<?php if (isset($errors[''])): ?><div class="notice error" role="alert"><?= e($errors['']) ?></div><?php elseif ($errors): ?><div class="notice error" role="alert">กรุณาตรวจสอบข้อมูลอีกครั้ง</div><?php endif ?>
<form method="post" class="panel access-form" novalidate><?= csrf_field() ?>
<label for="member-name">ชื่อ-นามสกุล</label><input id="member-name" name="name" value="<?= e($old['name']) ?>" maxlength="120" required autocomplete="off"><?= $err('name') ?>
<label for="member-email">อีเมล (ใช้เข้าสู่ระบบ)</label><input id="member-email" name="email" type="email" value="<?= e($old['email']) ?>" maxlength="190" required autocomplete="off"><?= $err('email') ?>
<label for="member-phone">เบอร์โทรศัพท์</label><input id="member-phone" name="phone" type="tel" value="<?= e($old['phone']) ?>" maxlength="25" required autocomplete="off"><?= $err('phone') ?>
<label for="member-line">LINE ID <span class="muted">(ไม่บังคับ)</span></label><input id="member-line" name="line_id" value="<?= e($old['line_id']) ?>" maxlength="100" autocomplete="off"><?= $err('line_id') ?>
<label for="member-password">รหัสผ่าน</label><input id="member-password" name="password" type="password" minlength="8" maxlength="72" required autocomplete="new-password" aria-describedby="member-password-help"><small id="member-password-help">8–72 ตัวอักษร ลูกค้าเปลี่ยนเองได้ภายหลัง</small><?= $err('password') ?>
<label for="member-password-confirm">ยืนยันรหัสผ่าน</label><input id="member-password-confirm" name="password_confirm" type="password" minlength="8" maxlength="72" required autocomplete="new-password"><?= $err('password_confirm') ?>
<label for="member-role">บทบาท</label><select id="member-role" name="role"><?php foreach ($roles as $key=>$label): ?><option value="<?= e($key) ?>" <?= $old['role']===$key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select><?= $err('role') ?>
<label for="member-state">สถานะบัญชี</label><select id="member-state" name="is_active"><option value="1" <?= $old['is_active']==='1' ? 'selected' : '' ?>>เปิดใช้งาน</option><option value="0" <?= $old['is_active']==='0' ? 'selected' : '' ?>>ระงับ</option></select><?= $err('is_active') ?>
<button class="btn" type="submit">สร้างบัญชี</button>
</form>
