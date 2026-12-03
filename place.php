<?php
require __DIR__.'/lib.php'; db();
$key = (string)($_GET['key'] ?? '');
$admin = is_admin(); $nuis = nuis(); $albums = albums();
$sql = "SELECT * FROM posts WHERE place_key=?";
if (!$admin) $sql .= " AND visibility='public'";
$sql .= " ORDER BY shoot_date DESC, shoot_time DESC, id DESC"; // 同じ場所の履歴は撮影日で遡る
$st=db()->prepare($sql); $st->execute([$key]); $posts=$st->fetchAll(PDO::FETCH_ASSOC);
if (!$posts) { http_response_code(404); exit('この場所のポストは見つかりません'); }
$name = $posts[0]['area_name'];
page_head('場所：'.$name,'map');
?>
<div class="card"><h3>📍 <?=h($name !== '' ? $name : '（場所名なし）')?></h3>
<p class="memo">この場所のポスト <?=count($posts)?>件（撮影日順・新しいものから）。何度も行った場所はここに積み上がります。</p>
<?php if($posts[0]['lat'] !== null) echo '<p><a class="btn sub small" target="_blank" rel="noopener" href="https://www.google.com/maps/search/?api=1&query='.$posts[0]['lat'].','.$posts[0]['lng'].'">Googleマップで開く</a></p>'; ?>
</div>
<?php foreach($posts as $p) post_card($p, $nuis, $albums, $admin); ?>
<?php page_foot('map'); ?>
