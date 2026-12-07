<?php
require __DIR__.'/lib.php'; db();
if (!setting('admin_hash')) { header('Location: setup.php'); exit; }
$admin = is_admin(); $vis = $admin ? '' : " AND p.visibility='public'";
$visJoin = $admin ? '' : " AND p.visibility='public'";
$visSub = $admin ? '' : " AND pp.visibility='public'";
$rows = db()->query("SELECT a.*, COUNT(p.id) AS cnt, MIN(p.shoot_date) AS dfrom, MAX(p.shoot_date) AS dto,
    (SELECT ph.id FROM photos ph JOIN posts pp ON pp.id=ph.post_id WHERE pp.album_id=a.id" . $visSub . " ORDER BY pp.shoot_date DESC LIMIT 1) AS cover_photo_id
    FROM albums a LEFT JOIN posts p ON p.album_id=a.id" . $visJoin . " GROUP BY a.id ORDER BY cnt DESC, a.id")->fetchAll(PDO::FETCH_ASSOC);
page_head('アルバム','album');
?>
<div class="card"><p class="memo">アルバムは「おでかけ・イベント」のまとめです（1ポストに1アルバム）。期間は撮影日で表示します。アルバム単位でリンク共有もできます。</p></div>
<?php if(!$rows) echo '<div class="card"><p class="memo">まだアルバムがありません。投稿時に「新しいアルバムを作る」から作れます。</p></div>'; ?>
<div class="album-grid">
<?php foreach($rows as $a): ?>
<a class="album-card" href="album.php?id=<?=(int)$a['id']?>">
<?php $ct = $a['cover_photo_id'] ? photo_url_by_id((int)$a['cover_photo_id']) : ''; if($ct) echo '<img src="'.h($ct).'" alt="">'; else echo '<div class="album-nocover">📚</div>'; ?>
<div class="album-info"><b><?=h($a['name'])?></b><br><span class="meta"><?= (int)$a['cnt'] ?>ポスト<?php if($a['dfrom']) echo ' ・ '.h($a['dfrom']).' 〜 '.h($a['dto']); ?></span>
<?php if($a['description']) echo '<br><span class="memo">'.h($a['description']).'</span>'; ?></div></a>
<?php endforeach; ?></div>
<?php page_foot('album'); ?>
