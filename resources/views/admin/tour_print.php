<?php
use App\Support\PrivatePackage;
use App\Support\QrCode;

$isPrivate = ($tour['program_type'] ?? 'fixed') === 'private';
$available = tour_availability($tour)['available'];
$coverage = tour_coverage($tour);
$tourUrl = base_url().'tours/'.rawurlencode($tour['code']);
$address = trim((string) ($settings['company_address'] ?? ''));
$phone = trim((string) ($settings['phone'] ?? ''));
$email = trim((string) ($settings['email'] ?? ''));
$lineId = trim((string) ($settings['line_id'] ?? ''));
$hours = trim((string) ($settings['contact_hours'] ?? ''));
$sales = array_values(array_filter(json_decode($settings['contact_sales'] ?? '[]', true) ?: [], fn ($p) => is_array($p) && trim($p['name'] ?? '') !== '' && trim($p['phone'] ?? '') !== ''));
$site = preg_replace('~^https?://|/$~', '', base_url());
$highlights = text_lines($tour['highlights'] ?? '');
$airlines = $tour['flight_summary']['airlines'] ?? (($tour['airline'] ?? '') !== '' ? [$tour['airline']] : []);
$flightSets = $isPrivate ? [] : ($tour['flight_sets'] ?? []);
$included = array_merge($coverage['included_lines'], array_map(fn ($s) => $s['label'].($s['details'] !== '' ? ' — '.$s['details'] : ''), $coverage['included_services']));
$excluded = array_merge($coverage['excluded_lines'], array_map(fn ($s) => $s['label'].($s['status'] === 'extra' ? ' ('.service_label('extra').')' : '').($s['details'] !== '' ? ' — '.$s['details'] : ''), $coverage['excluded_services']));
// Lines typed with their own bullet would show two markers beside the list's own.
$unbullet = fn (array $lines) => array_values(array_filter(array_map(fn ($l) => trim(preg_replace('/^[\s\-–—•*✓✔✅☑❌✖·\x{FE0F}]+/u', '', $l)), $lines), 'strlen'));
$included = $unbullet($included);
$excluded = $unbullet($excluded);
$highlights = $unbullet($highlights);
$meals = ['breakfast' => 'เช้า', 'lunch' => 'กลางวัน', 'dinner' => 'เย็น'];
// Deposit rules are per departure (on/off, cut-off and balance days); the amount per traveler is the program's.
$depositPer = (float) ($tour['deposit_per_person'] ?? 0);
$hasDeposit = fn ($dep) => $depositPer > 0 && ! empty($dep['deposit_enabled']);
$daysBefore = fn ($start, $days) => date('Y-m-d', strtotime($start.' -'.(int) $days.' days'));
$anyDeposit = (bool) array_filter($available, $hasDeposit);
$policies = array_map($unbullet, $coverage['policies']);
try {
    $qr = QrCode::svg($tourUrl, 2);
} catch (InvalidArgumentException $e) {
    $qr = '';
}
?>
<!doctype html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?= e($tour['code']) ?> · <?= e($tour['title']) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Thai:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@500;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= base_url().'public/material-icons.css?v='.filemtime(base_path('public/material-icons.css')) ?>">
<link rel="stylesheet" href="<?= base_url().'public/tour-print.css?v='.filemtime(base_path('public/tour-print.css')) ?>">
</head>
<body>
<div class="toolbar">
 <a href="<?= e($tourUrl) ?>"><i class="material-icons" aria-hidden="true">arrow_back</i> กลับไปหน้าทัวร์</a>
 <span class="hint">ในหน้าต่างพิมพ์ เลือก “บันทึกเป็น PDF” และปิด “ส่วนหัวและส่วนท้าย” เพื่อเอกสารที่สะอาด</span>
 <button type="button" onclick="window.print()"><i class="material-icons" aria-hidden="true">print</i> พิมพ์ / บันทึก PDF</button>
</div>
<article class="sheet">
 <header class="letterhead">
  <div class="company">
   <div class="logo"><?= brand_logo($settings, 'invoice') ?></div>
   <div>
    <b><?= e($company) ?></b>
    <?php if ($address): ?><p><?= e($address) ?></p><?php endif ?>
    <p>ใบอนุญาตประกอบธุรกิจนำเที่ยว เลขที่ <?= e($license['number']) ?></p>
   </div>
  </div>
  <ul class="contact">
   <?php if ($phone): ?><li><span>โทร</span><?= e($phone) ?></li><?php endif ?>
   <?php if ($email): ?><li><span>อีเมล</span><?= e($email) ?></li><?php endif ?>
   <?php if ($lineId): ?><li><span>LINE</span><?= e($lineId) ?></li><?php endif ?>
   <li><span>เว็บไซต์</span><?= e($site) ?></li>
  </ul>
 </header>

 <section class="intro">
  <div class="intro-text">
   <span class="kicker"><?= $isPrivate ? 'PRIVATE PACKAGE' : 'TOUR PROGRAM' ?> · <?= e($tour['code']) ?></span>
   <h1><?= e($tour['title']) ?></h1>
   <div class="chips">
    <?php if ($tour['destinations']): ?><span><?= e(implode(' → ', array_column($tour['destinations'], 'name'))) ?></span><?php endif ?>
    <span><?= (int) $tour['days'] ?> วัน <?= (int) $tour['nights'] ?> คืน</span>
    <?php if (! empty($tour['hotel_stars']) && ($tour['hotel_status'] ?? '') !== 'none' && (int) $tour['nights'] > 0): ?><span>โรงแรม <?= (int) $tour['hotel_stars'] ?> ดาว</span><?php endif ?>
    <span><?= e(flight_note($tour)) ?><?= ! empty($tour['flight_included']) && $airlines ? ' · '.e(implode(' / ', $airlines)) : '' ?></span>
   </div>
   <?php if (trim((string) $tour['summary']) !== ''): ?><p class="summary"><?= e($tour['summary']) ?></p><?php endif ?>
  </div>
  <?php if ($tour['cover']): ?><img class="cover" src="<?= e(tour_image($tour['cover'])) ?>" alt=""><?php endif ?>
 </section>

 <?php if ($highlights): ?>
 <section class="highlights">
  <h2>ไฮไลต์ทริป</h2>
  <ul><?php foreach ($highlights as $line): ?><li><?= e($line) ?></li><?php endforeach ?></ul>
 </section>
 <?php endif ?>

 <?php if ($flightSets): ?>
 <section class="block">
  <h2><?= ! empty($tour['flight_included']) ? 'เที่ยวบิน' : 'เที่ยวบินแนะนำ' ?></h2>
  <?php foreach ($flightSets as $setIndex => $flightSet): ?>
  <?php if (count($flightSets) > 1): ?><h3>ชุดเที่ยวบินที่ <?= $setIndex + 1 ?></h3><?php endif ?>
  <table class="grid">
   <thead><tr><th>ช่วง</th><th>สายการบิน / เที่ยวบิน</th><th>เส้นทาง</th><th>ออก – ถึง</th></tr></thead>
   <tbody>
   <?php foreach ($flightSet['flights'] as $leg): ?>
    <tr>
     <td><?= e(flight_leg_types()[$leg['leg_type']] ?? '') ?><?= $leg['day_number'] ? ' · วันที่ '.(int) $leg['day_number'] : '' ?></td>
     <td><?= e($leg['airline_name']) ?> <?= e($leg['flight_number']) ?><?= empty($tour['flight_included']) && ! $leg['included'] ? ' <small>(ไม่รวมในราคา)</small>' : '' ?></td>
     <td><?= e($leg['from_airport']) ?> → <?= e($leg['to_airport']) ?></td>
     <td><?= e($leg['depart_time']) ?> – <?= e($leg['arrive_time']) ?><?= $leg['arrive_next_day'] ? ' (+1)' : '' ?></td>
    </tr>
   <?php endforeach ?>
   </tbody>
  </table>
  <?php endforeach ?>
  <p class="note">เวลาอาจเปลี่ยนแปลงตามสายการบิน</p>
 </section>
 <?php endif ?>

 <section class="block">
  <h2>โปรแกรมการเดินทาง</h2>
  <?php foreach ($tour['itinerary'] as $i => $day): $dayTitle = day_title($day['title']); $photos = array_slice(day_photos($day), 0, 3); $hotels = day_hotels($day); $dayMeals = array_filter($meals, fn ($f) => $day[$f] !== null, ARRAY_FILTER_USE_KEY); ?>
  <div class="day">
   <div class="day-no"><small>DAY</small><?= str_pad($i + 1, 2, '0', STR_PAD_LEFT) ?></div>
   <div class="day-body">
    <h3><?= e($dayTitle) ?></h3>
    <?php $dayText = trim(preg_replace('/\R\s*\R+/u', "\n", (string) $day['description'])); // blank lines between paragraphs cost a lot of paper
    if ($dayText !== ''): ?><p class="preline"><?= e($dayText) ?></p><?php endif ?>
    <?php if ($photos): ?>
    <div class="photo-row photo-row-<?= count($photos) ?>">
     <?php foreach ($photos as $photo): ?><figure><img src="<?= e(tour_image($photo['path'])) ?>" alt="<?= e($photo['caption'] ?: $dayTitle) ?>"><?php if (trim((string) $photo['caption']) !== ''): ?><figcaption><?= e($photo['caption']) ?></figcaption><?php endif ?></figure><?php endforeach ?>
    </div>
    <?php endif ?>
    <?php if ($hotels): ?>
    <div class="hotels">
     <?php foreach ($hotels as $h => $hotel): $hotelImages = array_slice($hotel['images'] ?? [], 0, 3); ?>
     <div class="hotel">
      <p class="hotel-name"><b>ที่พัก:</b> <?= e($hotel['name']) ?><?php if (count($hotels) > 1): ?> <small><?= $h ? '(โรงแรมสำรองลำดับ '.($h + 1).')' : '(โรงแรมหลัก)' ?></small><?php endif ?></p>
      <?php if ($hotelImages): ?><div class="hotel-photos"><?php foreach ($hotelImages as $path): ?><img src="<?= e(tour_image($path)) ?>" alt="<?= e($hotel['name']) ?>"><?php endforeach ?></div><?php endif ?>
     </div>
     <?php endforeach ?>
    </div>
    <?php endif ?>
    <div class="day-facts">
     <?php if (! $hotels && $day['hotel']): ?><span><b>ที่พัก:</b> <?= e($day['hotel']) ?></span><?php endif ?>
     <?php if ($dayMeals): ?><span><b>อาหาร:</b> <?php foreach ($dayMeals as $f => $label): ?><em class="<?= $day[$f] ? 'yes' : 'no' ?>"><?= $label ?> <?= $day[$f] ? '✓' : '–' ?></em><?php endforeach ?></span><?php endif ?>
    </div>
   </div>
  </div>
  <?php endforeach ?>
 </section>

 <section class="block">
  <h2><?= $isPrivate ? 'ช่วงเดินทางและราคา' : 'วันเดินทางและราคา' ?></h2>
  <?php if (! $available): ?>
  <p class="note">ยังไม่มีรอบเปิดรับคำขอ กรุณาสอบถามทีมงาน</p>
  <?php elseif ($isPrivate): ?>
   <?php foreach ($available as $dep): $levels = []; foreach (json_decode($dep['private_rates'], true) ?: [] as $rate) { $levels[$rate['level']][] = $rate; } ?>
   <div class="period">
    <h3><?= PrivatePackage::anytime($dep) ? 'เดินทางได้ทุกวัน · จองล่วงหน้าได้ถึง '.e(thai_date($dep['end_date'])) : e(thai_date($dep['start_date']).' – '.thai_date($dep['end_date'])) ?></h3>
    <table class="grid">
     <thead><tr><th>ระดับบริการ</th><th>จำนวนผู้เดินทาง</th><th class="n">ราคาต่อท่าน (บาท)</th></tr></thead>
     <tbody>
     <?php foreach ($levels as $levelName => $rates): usort($rates, static fn ($a, $b) => $a['min'] <=> $b['min']); foreach ($rates as $r => $rate): ?>
      <tr><td><?= $r ? '' : e($levelName) ?></td><td><?= people_range($rate['min'], $rate['max']) ?> ท่าน</td><td class="n"><?php if (! empty($rate['regular']) && $rate['regular'] > $rate['price']): ?><s><?= money($rate['regular']) ?></s> <?php endif ?><b><?= money($rate['price']) ?></b></td></tr>
     <?php endforeach; endforeach ?>
     </tbody>
    </table>
    <?php $blocked = json_decode($dep['blackout_dates'] ?? '[]', true) ?: []; if ($blocked): ?><p class="note">วันงดเดินทาง: <?= e(implode(', ', array_map('thai_date', $blocked))) ?></p><?php endif ?>
    <?php if ($hasDeposit($dep)): ?>
    <div class="pay-steps">
     <div><span>มัดจำ</span><b>฿<?= money($depositPer) ?> / ท่าน</b><small>จองล่วงหน้าอย่างน้อย <?= (int) $dep['deposit_cutoff_days'] ?> วันก่อนเดินทาง</small></div>
     <div><span>ส่วนที่เหลือ</span><b>ชำระก่อนเดินทาง <?= (int) $dep['balance_due_days'] ?> วัน</b><small>จองหลังจากนั้นชำระเต็มจำนวน</small></div>
    </div>
    <?php else: ?><p class="note">ช่วงนี้ชำระเต็มจำนวนหลังยืนยันการจอง</p><?php endif ?>
   </div>
   <?php endforeach ?>
  <?php else: ?>
  <div class="period">
  <table class="grid">
   <thead><tr><th>วันเดินทาง</th><th>ที่นั่งว่าง</th><th class="n">ราคาต่อท่าน (บาท)</th><?php if ($anyDeposit): ?><th>มัดจำ / กำหนดชำระ</th><?php endif ?></tr></thead>
   <tbody>
   <?php foreach ($available as $dep): ?>
    <tr>
     <td><?= e(thai_date($dep['start_date'])) ?> – <?= e(thai_date($dep['end_date'])) ?><small>กรุ๊ป <?= (int) $dep['capacity'] ?> ท่าน</small></td>
     <td><?= $dep['seats_available'] > 0 ? 'ว่าง '.(int) $dep['seats_available'].' ที่นั่ง' : 'เต็มแล้ว' ?></td>
     <td class="n"><?php if (! empty($dep['discount'])): ?><s><?= money($dep['regular_price']) ?></s> <?php endif ?><b><?= money($dep['price_per_person']) ?></b></td>
     <?php if ($anyDeposit): ?>
     <td class="pay">
      <?php $depositBy = $daysBefore($dep['start_date'], $dep['deposit_cutoff_days']); $balanceBy = $daysBefore($dep['start_date'], $dep['balance_due_days']); ?>
      <?php if ($hasDeposit($dep) && $depositBy >= date('Y-m-d')): ?>
       <b>มัดจำ ฿<?= money(min($depositPer, (float) $dep['price_per_person'])) ?> / ท่าน</b>
       <small>จองและชำระมัดจำภายใน <?= e(thai_date($depositBy)) ?></small>
       <small>ส่วนที่เหลือชำระภายใน <?= e(thai_date(max($balanceBy, date('Y-m-d')))) ?></small>
      <?php else: ?>
       <b>ชำระเต็มจำนวน</b><small>หลังยืนยันการจอง</small>
      <?php endif ?>
     </td>
     <?php endif ?>
    </tr>
   <?php endforeach ?>
   </tbody>
  </table>
  <p class="note">ราคาและที่นั่งว่าง ณ วันที่ <?= e(thai_date(date('Y-m-d'))) ?> อาจเปลี่ยนแปลงได้ กรุณายืนยันกับเจ้าหน้าที่ก่อนจอง<?= $anyDeposit ? ' · จองหลังวันกำหนดมัดจำ ชำระเต็มจำนวนหลังยืนยันการจอง' : '' ?></p>
  </div>
  <?php endif ?>
 </section>

 <?php if ($policies): ?>
 <section class="policies">
  <?php foreach ($policies as $heading => $lines): ?><div><h2><?= e($heading) ?></h2><ul><?php foreach ($lines as $line): ?><li><?= e($line) ?></li><?php endforeach ?></ul></div><?php endforeach ?>
 </section>
 <?php endif ?>

 <?php if ($included || $excluded): ?>
 <section class="coverage">
  <?php if ($included): ?><div class="box"><h2 class="ok">อัตรานี้รวม</h2><ul><?php foreach ($included as $line): ?><li><?= e($line) ?></li><?php endforeach ?></ul></div><?php endif ?>
  <?php if ($excluded): ?><div class="box"><h2 class="ex">อัตรานี้ไม่รวม</h2><ul><?php foreach ($excluded as $line): ?><li><?= e($line) ?></li><?php endforeach ?></ul></div><?php endif ?>
 </section>
 <?php endif ?>

 <section class="contact-card">
  <div class="contact-text">
   <span class="kicker">สอบถามและจองทัวร์</span>
   <?php if ($sales): ?><ul class="sales"><?php foreach (array_slice($sales, 0, 6) as $person): ?><li><b><?= e($person['name']) ?></b> <?= e($person['phone']) ?></li><?php endforeach ?></ul><?php endif ?>
   <p><?= e(implode(' · ', array_filter([$phone ? 'โทร '.$phone : '', $email, $lineId ? 'LINE '.$lineId : '']))) ?></p>
   <?php if ($hours): ?><p class="preline"><?= e($hours) ?></p><?php endif ?>
  </div>
  <?php if ($qr): ?><figure class="qr"><?= $qr ?><figcaption>สแกนดูโปรแกรมออนไลน์</figcaption></figure><?php endif ?>
 </section>
 <p class="fineprint">โปรแกรมและราคาอาจเปลี่ยนแปลงตามความเหมาะสม · <?= e($tour['code']) ?> · พิมพ์เมื่อ <?= e(thai_date(date('Y-m-d'))) ?></p>
</article>
</body>
</html>
