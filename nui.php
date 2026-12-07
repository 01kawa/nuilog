<?php
require __DIR__.'/lib.php'; db();
if (!setting('admin_hash')) { header('Location: setup.php'); exit; }
$nuis = nuis(); $albums = albums(); $admin = is_admin();
$nui = null;
$handle = trim((string)($_GET['handle'] ?? ''));
if ($handle !== '') {
    foreach ($nuis as $n) if (mb_strtolower((string)($n['handle'] ?? '')) === mb_strtolower($handle)) { $nui = $n; break; }
} else {
    $nid = (int)($_GET['id'] ?? 0);
    foreach ($nuis as $n) if ((int)$n['id'] === $nid) { $nui = $n; break; }
}
if (!$nui) { http_response_code(404); exit('そのぬいは見つかりません'); }
$nid = (int)$nui['id'];
$vis = $admin ? '' : " AND visibility='public'";
$stats = db()->query("SELECT COUNT(*) AS posts,
    (SELECT COUNT(*) FROM photos ph JOIN posts pp ON pp.id=ph.post_id WHERE pp.nui_id=" . $nid . ($admin ? '' : " AND pp.visibility='public'") . ") AS photos,
    (SELECT COUNT(DISTINCT place_key) FROM posts WHERE nui_id=" . $nid . " AND place_key<>''" . $vis . ") AS places,
    MIN(shoot_date) AS dfrom, MAX(shoot_date) AS dto
    FROM posts WHERE nui_id=" . $nid . $vis)->fetch(PDO::FETCH_ASSOC);
$view = ($_GET['view'] ?? 'posts') === 'photos' ? 'photos' : 'posts';
$shareUrl = base_url() . '/' . nui_url($nui);
$og = ['title'=>$nui['name'] . '（' . nui_handle($nui) . '）', 'desc'=>(string)($nui['intro'] ?? ''), 'image'=>!empty($nui['icon']) ? base_url() . '/uploads/' . $nui['icon'] : ''];
page_head($nui['name'],'search',$og);
?>
<div class="card profile-head">
<div class="profile-top"><?= nui_avatar($nui, 84) ?>
<div class="profile-main"><div class="profile-name"><?=h($nui['name'])?></div>
<div class="handle"><?=h(nui_handle($nui))?></div>
<?php if(!empty($nui['intro'])) echo '<p class="memo">'.h($nui['intro']).'</p>'; ?>
</div></div>
<div class="stats">
<div class="stat"><span class="num"><?=(int)($stats['posts'] ?? 0)?></span>ポスト</div>
<div class="stat"><span class="num"><?=(int)($stats['photos'] ?? 0)?></span>写真</div>
<div class="stat"><span class="num"><?=(int)($stats['places'] ?? 0)?></span>場所</div>
</div>
<?php if(!empty($stats['dfrom'])) echo '<p class="meta">📷 活動期間（撮影日）: '.h($stats['dfrom']).' 〜 '.h($stats['dto']).'</p>'; ?>
<p class="memo">この子のリンク：<input type="text" readonly value="<?=h($shareUrl)?>" onclick="this.select()"></p>
<p><a class="btn small" target="_blank" rel="noopener" href="https://twitter.com/intent/tweet?text=<?=urlencode($nui['name'] . ' ' . $shareUrl)?>">Xで共有</a>
<a class="btn small sub" target="_blank" rel="noopener" href="https://bsky.app/intent/compose?text=<?=urlencode($nui['name'] . ' ' . $shareUrl)?>">Blueskyで共有</a>
<?php if($admin) echo '<a class="btn small sub" href="mypage.php">マイページで編集</a>'; ?></p>
</div>
<?php
// この子だけのおでかけマップ用: 場所ごとにポストをまとめる
$mst = db()->prepare("SELECT * FROM posts WHERE nui_id=? AND lat IS NOT NULL AND lng IS NOT NULL AND place_key<>''" . ($admin ? '' : " AND visibility='public'") . " ORDER BY shoot_date DESC, id DESC");
$mst->execute([$nid]); $mposts = $mst->fetchAll(PDO::FETCH_ASSOC);
$mplaces = [];
foreach ($mposts as $p) {
    $k = $p['place_key'];
    if (!isset($mplaces[$k])) { $cov = cover_of(post_photos((int)$p['id'])); $mplaces[$k] = ['key'=>$k,'name'=>$p['area_name'],'lat'=>(float)$p['lat'],'lng'=>(float)$p['lng'],'cover'=>$cov ? photo_url($cov, 't', $p['visibility']==='private') : '','posts'=>[]]; }
    $mplaces[$k]['posts'][] = ['id'=>(int)$p['id'],'date'=>$p['shoot_date'],'body'=>mb_substr($p['body'],0,40)];
}
$mplaces = array_values($mplaces);
?>
<?php if($mplaces): ?>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<div class="card"><h3>🗺️ <?=h($nui['name'])?>のおでかけマップ</h3>
<div id="mini-map"></div>
<div id="mini-spot" style="display:none"></div>
</div>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
const mplaces = <?=json_encode($mplaces, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP)?>;
const esc = s => String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const mmap = L.map('mini-map').setView([36.2,138.25], 5);
L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png',{maxZoom:19,attribution:'© OpenStreetMap contributors'}).addTo(mmap);
const mbounds=[];
mplaces.forEach(pl=>{
  const html = '<div class="thumb-pin">' + (pl.cover ? '<img src="'+esc(pl.cover)+'">' : '<span>🧸</span>') + (pl.posts.length>1 ? '<em>'+pl.posts.length+'</em>' : '') + '</div>';
  const icon = L.divIcon({className:'', html, iconSize:[46,46], iconAnchor:[23,23]});
  const m = L.marker([pl.lat, pl.lng], {icon}).addTo(mmap);
  m.on('click', ()=>{
    const spot = document.getElementById('mini-spot'); spot.style.display='block';
    let hh = '<h4 style="margin:8px 0 4px">📍 ' + esc(pl.name || '（場所名なし）') + '</h4>';
    pl.posts.forEach(po=>{ hh += '<p class="memo" style="margin:4px 0"><a href="post.php?id=' + po.id + '">📷 ' + esc(po.date) + '</a> ' + esc(po.body) + '</p>'; });
    spot.innerHTML = hh;
    spot.scrollIntoView({behavior:'smooth', block:'nearest'});
  });
  mbounds.push([pl.lat, pl.lng]);
});
if (mbounds.length) mmap.fitBounds(mbounds, {maxZoom:12, padding:[30,30]});
</script>
<?php endif; ?>
<div class="view-tabs">
<a href="<?=h(nui_url($nui))?>" class="<?= $view==='posts'?'active':'' ?>">ポスト</a>
<a href="<?=h(nui_url($nui))?>&view=photos" class="<?= $view==='photos'?'active':'' ?>">写真</a>
</div>
<?php
if ($view === 'photos') {
    $st = db()->prepare("SELECT ph.*, p.id AS post_id, p.visibility AS post_vis FROM photos ph JOIN posts p ON p.id=ph.post_id WHERE p.nui_id=?" . ($admin ? '' : " AND p.visibility='public'") . " ORDER BY p.shoot_date DESC, ph.id DESC LIMIT 300");
    $st->execute([$nid]); $photos = $st->fetchAll(PDO::FETCH_ASSOC);
    if (!$photos) echo '<div class="card"><p class="memo">まだ写真がありません。</p></div>';
    echo '<div class="thumb-grid">';
    foreach ($photos as $ph) echo '<a href="post.php?id=' . (int)$ph['post_id'] . '"><img src="' . h(photo_url($ph, 't', $ph['post_vis']==='private')) . '" alt="" loading="lazy"></a>';
    echo '</div>';
} else {
    $st = db()->prepare("SELECT * FROM posts WHERE nui_id=?" . $vis . " ORDER BY created_at DESC, id DESC LIMIT 100");
    $st->execute([$nid]); $posts = $st->fetchAll(PDO::FETCH_ASSOC);
    if (!$posts) echo '<div class="card"><p class="memo">まだポストがありません。</p></div>';
    foreach ($posts as $p) post_card($p, $nuis, $albums, $admin);
}
?>
<?php page_foot('search'); ?>
