<div class="section-head"><div><span class="eyebrow">MEMBERS</span><h1><?= e($member['name']) ?></h1><p><?= e($member['email']) ?> · <?= e($member['phone']) ?><?= $member['line_id']!=='' ? ' · LINE '.e($member['line_id']) : '' ?> · สมัครเมื่อ <?= e(thai_date($member['created_at'])) ?></p></div><a class="text-link" href="<?= base_url().'admin/members' ?>">← กลับรายการ</a></div>
<?php if ($error): ?><div class="notice error" role="alert"><?= e($error) ?></div><?php endif ?>
<form method="post" class="panel access-form"><?= csrf_field() ?>
<label for="member-role">บทบาท</label><select id="member-role" name="role"><?php foreach (\App\Repositories\MemberRepository::ROLES as $key=>$label): ?><option value="<?= e($key) ?>" <?= $member['role']===$key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select>
<small>แอดมินใช้งานได้เหมือนสมาชิกทุกอย่าง และเลือกหลายโปรแกรมเพื่อคัดลอกชื่อ ราคา รอบเดินทาง และลิงก์ไปส่งลูกค้าได้</small>
<label for="member-state">สถานะบัญชี</label><select id="member-state" name="is_active"><option value="1" <?= $member['is_active'] ? 'selected' : '' ?>>เปิดใช้งาน</option><option value="0" <?= !$member['is_active'] ? 'selected' : '' ?>>ระงับ</option></select>
<small>บัญชีที่ระงับจะถูกออกจากระบบในการเปิดหน้าครั้งถัดไป ประวัติการจองยังอยู่ครบ</small>
<button class="btn" type="submit">บันทึก</button>
</form>
<form method="post" class="panel access-form" id="member-password-form"><?= csrf_field() ?><input type="hidden" name="action" value="password">
<h2 style="margin-top:0">เปลี่ยนรหัสผ่าน</h2>
<small>ใช้เมื่อลูกค้าลืมรหัสผ่านหรือขอให้ทีมงานตั้งให้ สมาชิกจะถูกออกจากระบบทุกอุปกรณ์ แล้วต้องเข้าสู่ระบบใหม่ด้วยรหัสผ่านนี้</small>
<?php if ($passwordErrors): ?><div class="notice error" role="alert"><?= e(implode(' ', $passwordErrors)) ?></div><?php endif ?>
<label for="member-new-password">รหัสผ่านใหม่</label><input id="member-new-password" name="password" type="password" minlength="8" maxlength="72" required autocomplete="new-password" aria-describedby="member-new-password-help"><small id="member-new-password-help">8–72 ตัวอักษร</small>
<label for="member-new-password-confirm">ยืนยันรหัสผ่านใหม่</label><input id="member-new-password-confirm" name="password_confirm" type="password" minlength="8" maxlength="72" required autocomplete="new-password">
<button class="btn" type="submit">เปลี่ยนรหัสผ่าน</button>
</form>
<section class="panel"><div class="section-head"><h2>การจองของสมาชิก</h2></div><?php load_view('admin/booking_table',['bookings'=>$bookings]); ?></section>
