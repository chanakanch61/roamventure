<?php
 $rateLevels=[];
 $ratePeriod=$item['card_periods'][0] ?? null;
 // The key (departure id:position in its private_rates) names the price for the admin copy selection.
 foreach (json_decode($ratePeriod['private_rates'] ?? '[]',true) ?: [] as $rateIndex=>$rate) $rateLevels[$rate['level']][]=$rate+['key'=>(int)$ratePeriod['id'].':'.$rateIndex];
 foreach ($rateLevels as &$levelRates) usort($levelRates,static function($a,$b) { return $a['min'] <=> $b['min']; });
 unset($levelRates);
 // Lead with the cheapest service level, matching the "from" price on the card.
 uasort($rateLevels,static function($a,$b) { return min(array_column($a,'price')) <=> min(array_column($b,'price')); });
?>
<?php if ($rateLevels):
 // Admin role: ticked prices join the program copy selection, which the bottom copy bar copies for every picked
 // program at once (public/member.js, AccountController::copy_programs).
 $rateMembers=app(\App\Repositories\MemberRepository::class); $rateAdmin=$rateMembers->is_admin();
?>
<div class="rate-table" data-rate-levels<?php if ($rateAdmin): ?> data-rate-tour="<?= (int)$item['id'] ?>" data-title="<?= e($item['title']) ?>"<?php endif ?>>
 <div class="rate-levels" role="group" aria-label="เลือกระดับบริการ"><?php $rateIndex=0; foreach (array_keys($rateLevels) as $levelName): ?><button type="button" aria-pressed="<?= $rateIndex===0 ? 'true' : 'false' ?>" data-rate-level="<?= $rateIndex++ ?>"><?= e($levelName) ?></button><?php endforeach ?></div>
 <?php $rateIndex=0; foreach ($rateLevels as $levelName=>$levelRates): ?><div class="rate-grid" data-rate-panel="<?= $rateIndex ?>"<?= $rateAdmin ? ' data-rate-pick="'.e($levelName).'"' : '' ?><?= $rateIndex++ ? ' hidden' : '' ?>><?php foreach ($levelRates as $rate): ?><div><?php if ($rateAdmin): ?><label class="rate-cell-pick"><span><?= people_range($rate['min'],$rate['max']) ?> ท่าน</span><input type="checkbox" data-rate-key="<?= e($rate['key']) ?>" aria-label="เลือกคัดลอก <?= e($levelName.' '.people_range($rate['min'],$rate['max'])) ?> ท่าน"></label><?php else: ?><span><?= people_range($rate['min'],$rate['max']) ?> ท่าน</span><?php endif ?><b><?= price_was($rate['regular'] ?? null,$rate['price']) ?>฿<?= money($rate['price']) ?><?php if (!empty($rate['discount'])): ?> <span class="discount-pill">-<?= (int)$rate['discount'] ?>%</span><?php endif ?></b></div><?php endforeach ?><?php if ($rateAdmin): ?><label class="rate-pick"><input type="checkbox" data-rate-all><span>เลือกทุกราคาของ <?= e($levelName) ?></span></label><?php endif ?></div><?php endforeach ?>
<?php if ($rateAdmin): ?> <p class="period-copy-note">ติ๊กราคาได้หลายโปรแกรม แล้วกดคัดลอกที่แถบด้านล่าง</p>
<?php endif ?>
 <p class="rate-note">ราคาต่อท่าน ตามจำนวนผู้เดินทางและระดับบริการ<?= count($item['card_periods'])>1 ? (\App\Support\PrivatePackage::anytime($ratePeriod) ? ' · ราคาของวันเดินทางปกติ ช่วงพิเศษดูในหน้าโปรแกรม' : ' · ราคาของช่วง '.e(thai_date($ratePeriod['start_date'])).' – '.e(thai_date($ratePeriod['end_date'])).' ช่วงอื่นดูในหน้าโปรแกรม') : '' ?></p>
</div>
<?php endif ?>
