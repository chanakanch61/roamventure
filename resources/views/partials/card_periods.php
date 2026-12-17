<?php $periods=$item['card_periods'] ?? []; $itemPrivate=($item['program_type'] ?? '')==='private'; $mix=private_period_mix($periods);
// Admin role, tour list only: ticked periods join the program copy selection, which the bottom copy bar copies
// for every picked program at once (public/member.js, AccountController::copy_programs).
$periodMembers=app(\App\Repositories\MemberRepository::class); $periodCopy=!empty($copy_periods) && $periodMembers->is_admin() ? $periodMembers->periods_copy($item,$periods) : []; ?>
<div class="card-periods card-period-bubbles"<?php if ($periodCopy): ?> data-period-tour="<?= (int)$item['id'] ?>" data-title="<?= e($item['title']) ?>"<?php endif ?>>
 <div class="card-periods-heading"><span><i class="material-icons" aria-hidden="true">calendar_month</i> <?= $itemPrivate ? 'ช่วงวันเดินทาง' : 'พีเรียดเดินทาง' ?></span><span><?= $mix['anytime'] ? 'ทุกวัน'.($mix['dated'] ? ' + '.$mix['dated'].' ช่วงพิเศษ' : '') : count($periods).' '.($itemPrivate ? 'ช่วง' : 'รอบ') ?></span></div>
 <?php if (!$periods): ?><p class="card-periods-empty">ยังไม่มีรอบเปิดรับจอง</p><?php else: ?>
 <div class="card-period-chips"><?php foreach ($periods as $period): $periodLine=$periodCopy['lines'][(int)$period['id']] ?? ''; ?><?php if ($periodLine!==''): ?><div class="period-cell"><?php endif ?><?php load_view('partials/card_period_row',['period'=>$period,'code'=>$item['code'],'days'=>$item['days']]); ?><?php if ($periodLine!==''): ?><label class="period-tick"><input type="checkbox" data-period-id="<?= (int)$period['id'] ?>" aria-label="เลือกคัดลอก <?= e($periodLine) ?>"></label></div><?php endif ?><?php endforeach ?></div>
 <p class="card-period-hint"><?= $mix['anytime'] && !$mix['dated'] ? 'เลือกวันเดินทางในหน้าโปรแกรม' : ($mix['anytime'] ? 'ช่วงพิเศษใช้ราคาของช่วงนั้นแทน' : 'เลือก'.($itemPrivate ? 'ช่วงวันที่เพื่อดูแพ็คเกจ' : 'รอบเพื่อดูราคาและจอง')) ?> <i class="material-icons" aria-hidden="true">arrow_forward</i></p>
 <?php if ($periodCopy): ?><div class="period-copy-row"><label class="rate-pick"><input type="checkbox" data-period-all><span>เลือกทุกพีเรียด</span></label><span class="period-copy-note">กดคัดลอกที่แถบด้านล่าง</span></div><?php endif ?>
 <?php endif ?>
</div>
