<?php
require __DIR__.'/lib.php'; db();
if (!setting('admin_hash')) { header('Location: setup.php'); exit; }
$admin = is_admin(); $nuis = nuis(); $albums = albums();
$q = trim($_GET['q'] ?? ''); $tag = trim($_GET['tag'] ?? '');
$nuiId = (int)($_GET['nui'] ?? 0); $albumId = (int)($_GET['album'] ?? 0);
$ym = preg_match('/^\d{4}-\d{2}$/', $_GET['ym'] ?? '') ? $_GET['ym'] : '';
$searched = ($q!=='' || $tag!=='' || $nuiId || $albumId || $ym!=='');
$posts = [];
if ($searched) {
    $sql = "SELECT DISTINCT p.* FROM posts p LEFT JOIN post_tags t ON t.post_id=p.id LEFT JOIN albums a ON a.id=p.album_id LEFT JOIN nuis n ON n.id=p.nui_id WHERE 1=1";
    $args = [];
    if (!$admin) { $sql .= " AND p.visibility='public'"; }
    if ($q !== '') { $sql .= " AND (p.body LIKE ? OR p.area_name LIKE ? OR a.name LIKE ? OR n.name LIKE ? OR t.tag LIKE ?)"; $like='%'.$q.'%'; $args=array_merge($args,[$like,$like,$like,$like,$like]); }
    if ($tag !== '') { $sql .= " AND t.tag=?"; $args[]=$tag; }
    if ($nuiId) { $sql .= " AND p.nui_id=?"; $args[]=$nuiId; }
    if ($albumId) { $sql .= " AND p.album_id=?"; $args[]=$albumId; }
    if ($ym !== '') { $sql .= " AND p.shoot_date LIKE ?"; $args[]=$ym.'-%'; } // 年月は撮影日で絞る
    $sql .= " ORDER BY p.shoot_date DESC, p.id DESC LIMIT 200"; // アーカイブ探索は撮影日順
    $st=db()->prepare($sql); $st->execute($args); $posts=$st->fetchAll(PDO::FETCH_ASSOC);
}
$tags = db()->query("SELECT t.tag, COUNT(*) AS c FROM post_tags t JOIN posts p ON p.id=t.post_id" . ($admin ? '' : " WHERE p.visibility='public'") . " GROUP BY t.tag ORDER BY c DESC LIMIT 40")->fetchAll(PDO::FETCH_ASSOC);
$months = db()->query("SELECT substr(shoot_date,1,7) AS ym, COUNT(*) AS c FROM posts" . ($admin ? '' : " WHERE visibility='public'") . " GROUP BY ym ORDER BY ym DESC")->fetchAll(PDO::FETCH_ASSOC);
page_head('検索','search');
?>
<div class="card"><h3>🧸 うちの子（タップでその子のページへ）</h3>
<div class="nui-strip">
<?php foreach($nuis as $n): ?>
<a class="nui-icon" href="<?=h(nui_url($n))?>" title="<?=h($n['name'])?> <?=h(nui_handle($n))?>"><?= nui_avatar($n, 56) ?></a>
<?php endforeach; ?></div></div>
<div class="card"><h3>🔍 アーカイブ検索</h3>
<form method="get">
<label>キーワード（本文・場所・アルバム・ぬい・タグを横断）</label>
<input type="search" name="q" value="<?=h($q)?>" placeholder="桜 / ソウル / 万博 など">
<div class="grid2">
<div><label>ぬい</label><select name="nui"><option value="0">すべて</option>
<?php foreach($nuis as $n) echo '<option value="'.(int)$n['id'].'"'.($nuiId===(int)$n['id']?' selected':'').'>'.h($n['name']).'</option>'; ?></select></div>
<div><label>アルバム</label><select name="album"><option value="0">すべて</option>
<?php foreach($albums as $a) echo '<option value="'.(int)$a['id'].'"'.($albumId===(int)$a['id']?' selected':'').'>'.h($a['name']).'</option>'; ?></select></div>
</div>
<label>年月（撮影日で絞り込み）</label><input type="month" name="ym" value="<?=h($ym)?>">
<?php if($tag) echo '<input type="hidden" name="tag" value="'.h($tag).'">'; ?>
<p><button class="btn" type="submit">検索する</button></p></form>
<?php if($tags): ?><div class="meta">タグ：
<?php foreach($tags as $t) echo '<a class="tag" href="search.php?tag='.urlencode($t['tag']).'">#'.h($t['tag']).' ('.(int)$t['c'].')</a>'; ?></div><?php endif; ?>
</div>
<div class="card"><h3>🗓️ 年月アーカイブ（撮影日）</h3>
<div class="filters">
<?php foreach($months as $m) echo '<a href="search.php?ym='.h($m['ym']).'">'.h(date('Y年n月', strtotime($m['ym'].'-01'))).' ('.(int)$m['c'].')</a>'; ?>
<?php if(!$months) echo '<span class="meta">まだポストがありません</span>'; ?>
</div><p class="meta">数年前の記録も、投稿日ではなく撮影日の年月でここに並びます。</p></div>
<?php if($searched): ?>
<h3 class="day-title">検索結果 <?=count($posts)?>件（撮影日順）</h3>
<?php if(!$posts) echo '<div class="card"><p class="memo">見つかりませんでした。条件を減らして試してください。</p></div>'; ?>
<?php foreach($posts as $p) post_card($p, $nuis, $albums, $admin); ?>
<?php endif; ?>
<?php page_foot('search'); ?>
