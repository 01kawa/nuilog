<?php
require __DIR__.'/lib.php'; db();
$id = (int)($_GET['id'] ?? 0);
$st=db()->prepare("SELECT * FROM posts WHERE id=?"); $st->execute([$id]); $p=$st->fetch(PDO::FETCH_ASSOC);
if (!$p) { http_response_code(404); exit('見つかりません'); }
$admin = is_admin();
if ($p['visibility']==='private' && !$admin) { http_response_code(404); exit('見つかりません'); }
$nuis = nuis(); $albums = albums();
$nui = nui_of($p['nui_id'] ? (int)$p['nui_id'] : null, $nuis);
$album = album_of($p['album_id'] ? (int)$p['album_id'] : null, $albums);
$photos = post_photos($id); $cover = cover_of($photos);
$shareUrl = base_url() . '/post.php?id=' . $id;
$og = ['title'=>($nui['name'] . 'のポスト'), 'desc'=>mb_substr($p['body'],0,120), 'image'=>$cover ? base_url() . '/uploads/' . $cover['display_file'] : ''];
page_head('ポスト詳細','tl',$og);
post_card($p, $nuis, $albums, $admin);
?>
<?php if($photos): ?>
<div class="card"><h3>🖼️ 写真 <?=count($photos)?>枚（タップで大きく見られます）</h3>
<div class="gallery">
<?php foreach($photos as $i => $ph): ?>
<figure><button type="button" class="gallery-open viewer-open" data-group="post-<?=$id?>" data-index="<?=$i?>"><img src="uploads/<?=h($ph['thumb_file'])?>" alt="" loading="lazy"></button>
<figcaption class="meta"><?php if(!empty($ph['is_cover'])) echo '⭐ カバー写真　'; ?>
<?php if($admin) echo '<a href="original.php?photo='.(int)$ph['id'].'">原画をダウンロード</a>'; ?></figcaption></figure>
<?php endforeach; ?></div></div>
<?php endif; ?>
<div class="card"><h3>🔗 共有</h3>
<p class="memo">このポストのリンク：<input type="text" readonly value="<?=h($shareUrl)?>" onclick="this.select()"></p>
<p><a class="btn small" target="_blank" rel="noopener" href="https://twitter.com/intent/tweet?text=<?=urlencode(mb_substr($p['body'],0,100) . ' ' . $shareUrl)?>">Xで共有</a>
<a class="btn small sub" target="_blank" rel="noopener" href="https://bsky.app/intent/compose?text=<?=urlencode(mb_substr($p['body'],0,100) . ' ' . $shareUrl)?>">Blueskyで共有</a></p>
<div class="meta"><span>📷 撮影日（アーカイブ用）: <?=h($p['shoot_date'])?><?= $p['shoot_time'] ? ' '.h(substr($p['shoot_time'],0,5)) : '' ?></span>
<span>🕘 投稿: <?=h($p['created_at'])?></span>
<?php if($album) echo '<span>📚 <a href="album.php?id='.(int)$album['id'].'">'.h($album['name']).'</a></span>'; ?>
<?php if($p['area_name']) echo '<span>📍 <a href="place.php?key='.urlencode($p['place_key']).'">'.h($p['area_name']).'</a></span>'; ?>
</div></div>
<?php page_foot('tl'); ?>
