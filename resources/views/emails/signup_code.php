<?php
/*
 * Member sign-up: the one-time code. Tables with inline styles, like booking_received, for email clients.
 */
$font = "'Plus Jakarta Sans','Noto Sans Thai','Leelawadee UI',Tahoma,Arial,sans-serif";
?>
<!doctype html>
<html lang="th" xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="x-apple-disable-message-reformatting">
<meta name="color-scheme" content="light">
<meta name="supported-color-schemes" content="light">
<title>รหัสยืนยันอีเมล <?= e($code) ?></title>
<style>body{margin:0;padding:0;background:#efede8}@media (max-width:620px){.wrap{width:100%!important}.px{padding-left:22px!important;padding-right:22px!important}}</style>
</head>
<body style="margin:0;padding:0;background:#efede8;-webkit-text-size-adjust:100%">
<div style="display:none;max-height:0;overflow:hidden;opacity:0;color:#efede8">รหัสยืนยันอีเมลของคุณคือ <?= e($code) ?> ใช้ได้ <?= (int) $minutes ?> นาที&#8199;&#847;&#8199;&#847;&#8199;&#847;&#8199;&#847;</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#efede8">
<tr><td align="center" style="padding:28px 12px">
<table role="presentation" class="wrap" width="560" cellpadding="0" cellspacing="0" border="0" style="width:560px;max-width:560px">
  <tr><td class="px" style="background:#111111;border-radius:22px 22px 0 0;padding:26px 36px;font-family:<?= $font ?>;font-size:20px;font-weight:800;letter-spacing:-.5px;color:#ffffff"><?= e($brand) ?></td></tr>
  <tr><td class="px" style="background:#ffffff;padding:34px 36px 30px;font-family:<?= $font ?>;color:#1a1a1a">
    <p style="margin:0 0 6px;font-size:15px;font-weight:600">สวัสดีคุณ<?= e($name) ?></p>
    <p style="margin:0 0 24px;font-size:14px;line-height:1.7;color:#555555">กรอกรหัสนี้ในหน้าสมัครสมาชิก เพื่อยืนยันว่าอีเมลนี้เป็นของคุณ</p>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td align="center" style="background:#f4f3ef;border-radius:16px;padding:22px 12px">
      <span style="font-family:<?= $font ?>;font-size:38px;font-weight:800;letter-spacing:12px;color:#111111"><?= e($code) ?></span>
    </td></tr></table>
    <p style="margin:22px 0 0;font-size:13px;line-height:1.7;color:#777777">รหัสใช้ได้ <?= (int) $minutes ?> นาที และใช้ได้ครั้งเดียว อย่าส่งรหัสนี้ให้ผู้อื่น ทีมงานจะไม่ขอรหัสนี้จากคุณ</p>
  </td></tr>
  <tr><td class="px" style="background:#fafaf8;border-radius:0 0 22px 22px;padding:18px 36px;font-family:<?= $font ?>;font-size:12px;line-height:1.7;color:#999999">ถ้าคุณไม่ได้สมัครสมาชิก <?= e($brand) ?> ไม่ต้องทำอะไร บัญชีจะไม่ถูกสร้างหากไม่มีการยืนยัน</td></tr>
</table>
</td></tr>
</table>
</body>
</html>
