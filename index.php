<?php
require __DIR__.'/lib.php'; db();
if (!setting('admin_hash')) { header('Location: setup.php'); exit; }
$nuis = nuis(); $albums = albums(); $admin = is_admin();
// TLは投稿順（created_at）。撮影日はアーカイブ専用で、TLの並びには使わない
$sql = "SELECT * FROM posts WHERE 1=1";
if (!$admin) $sql .= " AND visibility='public'";
$sql .= " ORDER BY created_at DESC, id DESC LIMIT 100";
$posts = db()->query($sql)->fetchAll(PDO::FETCH_ASSOC);
page_head('TL','tl');
?>
<?php $stripText = setting('strip_text', '🧸 この子達が投稿しています'); ?>
<div class="card tl-head"><?php if ($stripText): ?><p class="memo"><?=h($stripText)?></p><?php endif; ?>
<div class="nui-strip">
<?php foreach($nuis as $n): ?>
<a class="nui-icon" href="<?=h(nui_url($n))?>" title="<?=h($n['name'])?> <?=h(nui_handle($n))?>"><?= nui_avatar($n, 48) ?></a>
<?php endforeach; ?></div></div>
<?php if(!$posts) echo '<div class="card"><p class="memo">まだポストがありません。</p></div>'; ?>
<?php foreach($posts as $p) post_card($p, $nuis, $albums, $admin); ?>
<?php page_foot('tl'); ?>
