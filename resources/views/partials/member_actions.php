<?php
// Heart (every visitor; guests are asked to sign in first) and, for the admin role, a tick box that adds the
// program to the copy selection. Expects $item with id, code and title.
$actionMembers=app(\App\Repositories\MemberRepository::class);
$actionFavorite=$actionMembers->is_favorite($item['id']);
?>
<div class="member-actions<?= !empty($actions_class) ? ' '.$actions_class : '' ?>">
 <button type="button" class="favorite-toggle<?= $actionFavorite ? ' is-active' : '' ?>" data-favorite="<?= (int)$item['id'] ?>" data-url="<?= base_url().'account/favorites/'.(int)$item['id'] ?>" aria-pressed="<?= $actionFavorite ? 'true' : 'false' ?>" aria-label="<?= $actionFavorite ? 'นำออกจากรายการโปรด' : 'เพิ่มในรายการโปรด' ?>: <?= e($item['title']) ?>"><i class="material-icons" aria-hidden="true"><?= $actionFavorite ? 'favorite' : 'favorite_border' ?></i><?php if (!empty($actions_label)): ?><span><?= $actionFavorite ? 'อยู่ในรายการโปรด' : 'บันทึกเป็นรายการโปรด' ?></span><?php endif ?></button>
 <?php if ($actionMembers->is_admin()): ?><label class="copy-select"><input type="checkbox" data-copy-select="<?= (int)$item['id'] ?>" data-title="<?= e($item['title']) ?>"><span>เลือกคัดลอก</span></label><?php endif ?>
</div>
