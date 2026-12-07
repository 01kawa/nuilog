<?php
require __DIR__.'/lib.php'; db();
$id = (int)($_GET['id'] ?? 0);
$st=db()->prepare("SELECT * FROM albums WHERE id=?"); $st->execute([$id]); $album=$st->fetch(PDO::FETCH_ASSOC);
if (!$album) { http_response_code(404); exit('見つかりません'); }
$admin = is_admin(); $nuis = nuis(); $albums = albums();
// アルバム内は物語として読めるよう撮影日の昇順
$sql = "SELECT * FROM posts WHERE album_id=?";
if (!$admin) $sql .= " AND visibility='public'";
$sql .= " ORDER BY shoot_date ASC, shoot_time ASC, id ASC";
$st=db()->prepare($sql); $st->execute([$id]); $posts=$st->fetchAll(PDO::FETCH_ASSOC);
$shareUrl = base_url() . '/album.php?id=' . $id;
$cov = $posts ? cover_of(post_photos((int)$posts[0]['id'])) : null;
$og = ['title'=>'アルバム：'.$album['name'], 'desc'=>$album['description'], 'image'=>$cov ? base_url() . '/' . photo_url($cov, 'd', $posts[0]['visibility']==='private') : ''];
page_head('アルバム：'.$album['name'],'album',$og);
?>
<div class="card"><h3>📚 <?=h($album['name'])?></h3>
<?php if($album['description']) echo '<p class="memo">'.h($album['description']).'</p>'; ?>
<p class="meta"><?=count($posts)?>ポスト（撮影日順）</p>
<p class="memo">アルバムのリンク：<input type="text" readonly value="<?=h($shareUrl)?>" onclick="this.select()"></p>
<p><a class="btn small" target="_blank" rel="noopener" href="https://twitter.com/intent/tweet?text=<?=urlencode($album['name'] . ' ' . $shareUrl)?>">Xで共有</a>
<a class="btn small sub" target="_blank" rel="noopener" href="https://bsky.app/intent/compose?text=<?=urlencode($album['name'] . ' ' . $shareUrl)?>">Blueskyで共有</a></p></div>
<?php if(!$posts) echo '<div class="card"><p class="memo">このアルバムにはまだポストがありません。</p></div>'; ?>
<?php foreach($posts as $p) post_card($p, $nuis, $albums, $admin); ?>
<?php page_foot('album'); ?>
