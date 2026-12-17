<article class="tour-card tour-card-row">
 <a href="<?= (base_url() . ('tours/'.rawurlencode($item['code']))) ?>" class="card-image">
  <img src="<?= tour_image($item['cover']) ?>" alt="<?= e($item['title']) ?>" loading="lazy" width="680" height="750">
  <span class="card-badge"><?= e(program_channels()[tour_channel($item)]['badge']) ?></span><?php load_view('partials/card_discount_badge',['item'=>$item]); ?><span class="image-arrow"><i class="material-icons" aria-hidden="true">north_east</i></span>
 </a>
 <div class="card-body row-tour-info">
  <?php load_view('partials/member_actions',['item'=>$item,'actions_class'=>'on-card','actions_label'=>false]); ?>
  <div class="card-meta"><?php load_view('partials/card_destination',['item'=>$item]); ?><span><?= (int)$item['days'] ?> วัน <?= (int)$item['nights'] ?> คืน</span></div>
  <h3><a href="<?= (base_url() . ('tours/'.rawurlencode($item['code']))) ?>"><?= e($item['title']) ?></a></h3>
  <?php load_view('partials/card_route',['item'=>$item]); ?>
  <?php load_view('partials/card_airline',['item'=>$item]); ?>
  <p class="card-summary"><?= e($item['summary']) ?></p>
  <?php $highlights=array_slice(array_values(array_filter(preg_split('/\R/u',$item['highlights']),function($line){return trim($line)!=='';})),0,3); ?>
  <?php $itemPrivate=($item['program_type'] ?? '')==='private'; $itemLowest=$itemPrivate ? private_lowest_rate($item['card_periods']) : null; ?>
  <?php if ($itemPrivate && $item['card_periods']): ?><?php load_view('partials/private_rate_table',['item'=>$item]); ?><?php elseif ($highlights): ?><ul class="row-highlights"><?php foreach ($highlights as $highlight): ?><li><?= e($highlight) ?></li><?php endforeach ?></ul><?php endif ?>
  <div class="card-services"><?php foreach (['hotel'=>'โรงแรม','transport'=>'รถส่วนตัว','guide'=>'ไกด์','photographer'=>'ช่างภาพ'] as $s=>$label): ?><?php if ($item[$s.'_status']==='included'): ?><span><i class="material-icons" aria-hidden="true">check</i> <?= $label ?><?= $s==='hotel' && !empty($item['hotel_stars']) && (int)$item['nights']>0 ? ' '.(int)$item['hotel_stars'].' ดาว' : '' ?></span><?php endif ?><?php endforeach ?><?php if (!empty($item['meal_count'])): ?><span><i class="material-icons" aria-hidden="true">check</i> อาหาร <?= (int)$item['meal_count'] ?> มื้อ</span><?php endif ?></div>
  <p class="row-tour-note"><?= ($item['program_type'] ?? '')==='private' ? 'กรุ๊ปส่วนตัว · ราคาตามจำนวนคน' : 'จองได้ตั้งแต่ 1 ท่าน' ?> <span>·</span> รหัส <?= e($item['code']) ?></p>
 </div>
 <div class="row-tour-booking">
  <?php $rowWas=$item['min_price'] ? price_was($item['min_regular_price'] ?? null,$item['min_price']) : ''; ?>
  <div class="row-tour-price<?= $rowWas ? ' has-discount' : '' ?>"><span><?= $item['min_price'] ? 'ราคาเริ่มต้น / ท่าน' : 'รอบเดินทาง' ?></span><?php if ($rowWas): ?><span class="card-price-was"><?= $rowWas ?><span class="price-save">ประหยัด ฿<?= money($item['min_regular_price']-$item['min_price']) ?></span></span><?php endif ?><strong><?= $item['min_price'] ? '฿'.money($item['min_price']) : 'สอบถามทีมงาน' ?></strong><?php if ($itemLowest): ?><small><?= e($itemLowest['level']) ?> เมื่อไป <?= people_range($itemLowest['min'],$itemLowest['max']) ?> ท่าน</small><?php endif ?><small class="row-tour-flight"><?= e(flight_note($item)) ?></small></div>
  <?php load_view('partials/card_periods',['item'=>$item,'copy_periods'=>true]); ?>
  <p class="fineprint"><?= $item['card_periods'] ? (private_period_mix($item['card_periods'])['anytime'] ? 'เดินทางได้ทุกวัน · เลือกวันเดินทางในหน้าโปรแกรม' : 'ราคาขึ้นอยู่กับรอบเดินทาง · เลือกพีเรียดเพื่อจอง') : 'ติดต่อทีมงานเพื่อสอบถามรอบใหม่' ?></p>
  <a class="btn full" href="<?= (base_url() . ('tours/'.rawurlencode($item['code']))) ?>" aria-label="ดูโปรแกรมและจอง <?= e($item['title']) ?>"><?= $itemPrivate ? 'เลือกวันและจำนวนคน' : 'ดูโปรแกรม / จองทัวร์' ?> <span><i class="material-icons" aria-hidden="true">north_east</i></span></a>
 </div>
</article>
