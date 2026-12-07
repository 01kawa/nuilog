<?php
require __DIR__.'/lib.php'; db();
if (!setting('admin_hash')) { header('Location: setup.php'); exit; }
$admin = is_admin(); $nuis = nuis();
$sql = "SELECT * FROM posts WHERE lat IS NOT NULL AND lng IS NOT NULL AND place_key<>''";
if (!$admin) $sql .= " AND visibility='public'";
$sql .= " ORDER BY shoot_date DESC, id DESC";
$posts = db()->query($sql)->fetchAll(PDO::FETCH_ASSOC);
// ピンはポスト単位ではなく場所(place_key)単位にまとめる
$places = [];
foreach ($posts as $p) {
    $k = $p['place_key'];
    if (!isset($places[$k])) {
        $cov = cover_of(post_photos((int)$p['id']));
        $places[$k] = ['key'=>$k,'name'=>$p['area_name'],'lat'=>(float)$p['lat'],'lng'=>(float)$p['lng'],
            'count'=>0,'cover'=>$cov ? photo_url($cov, 't', $p['visibility']==='private') : '', 'nui'=>nui_of($p['nui_id'] ? (int)$p['nui_id'] : null, $nuis),
            'latest'=>$p['shoot_date'],'rep_id'=>(int)$p['id']];
    }
    $places[$k]['count']++;
}
$places = array_values($places);
page_head('マップ','map',[],true);
?>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<?php
// 制覇カウント: 場所名（候補サジェストの住所表記）から国と都道府県をざっくり数える
$countries = []; $prefs = [];
foreach ($places as $pl) {
    if ($pl['name'] === '') continue;
    $segs = array_values(array_filter(array_map('trim', preg_split('/[,、，]/u', $pl['name']))));
    if (count($segs) < 3) continue; // 短い手入力名は住所とみなさない
    $country = (string)end($segs); $countries[$country] = true;
    if (mb_strpos($country, '日本') !== false) {
        foreach ($segs as $s) if (preg_match('/(都|道|府|県)$/u', $s)) { $prefs[$s] = true; break; }
    }
}
?>
<div id="map"></div>
<div class="map-narrow">
<div id="spot" class="spot-card" style="display:none"></div>
<div class="conquest"><div class="conquest-title">🏆 おでかけ制覇（住所表記からの集計）</div>
<div class="stats">
<div class="stat"><span class="num"><?=count($places)?></span>か所</div>
<div class="stat"><span class="num"><?=count($prefs)?></span>/47 都道府県</div>
<div class="stat"><span class="num"><?=count($countries)?></span>か国</div>
</div>
<?php if($prefs) echo '<p class="pills">' . implode('', array_map(fn($s)=>'<span class="pill">'.h($s).'</span>', array_keys($prefs))) . '</p>'; ?>
<?php if($countries) echo '<p class="pills">' . implode('', array_map(fn($s)=>'<span class="pill country">🌏 '.h($s).'</span>', array_keys($countries))) . '</p>'; ?>
</div>
<div class="place-list">
<h3 style="margin:12px 0">📍 場所一覧（ピンをタップしても同じ場所ページへ行けます）</h3>
<?php if(!$places) echo '<div class="card"><p class="memo">まだピンがありません。投稿時にエリア候補を選ぶ（緯度経度が入る）と、ここに場所ピンが立ちます。</p></div>'; ?>
<?php foreach($places as $pl): ?>
<a class="place-row" href="place.php?key=<?=urlencode($pl['key'])?>">
<?php if($pl['cover']) echo '<img src="'.h($pl['cover']).'" alt="">'; ?>
<span class="place-row-main"><b><?=h($pl['name'] !== '' ? $pl['name'] : '（場所名なし）')?></b><br>
<span class="meta">ポスト <?=$pl['count']?>件 ・ 最新の撮影 <?=h($pl['latest'])?></span></span>
<span class="count-pill"><?=$pl['count']?></span></a>
<?php endforeach; ?></div>
</div>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
const places = <?=json_encode($places, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP)?>;
const esc = s => String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const map = L.map('map').setView([36.2,138.25], 5);
L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png',{maxZoom:19,attribution:'© OpenStreetMap contributors'}).addTo(map);
const bounds=[];
places.forEach(pl=>{
  const html = '<div class="thumb-pin">' + (pl.cover ? '<img src="'+esc(pl.cover)+'">' : '<span>🧸</span>') + (pl.count>1 ? '<em>'+pl.count+'</em>' : '') + '</div>';
  const icon = L.divIcon({className:'', html, iconSize:[46,46], iconAnchor:[23,23]});
  const m = L.marker([pl.lat, pl.lng], {icon}).addTo(map);
  m.on('click', ()=>{
    const spot = document.getElementById('spot'); spot.style.display='block';
    spot.innerHTML = '<h3 style="margin:4px 0">📍 ' + esc(pl.name) + '</h3><p class="memo">この場所のポスト ' + pl.count + '件（最新の撮影 ' + esc(pl.latest) + '）</p>'
      + '<p><a class="btn small" href="place.php?key=' + encodeURIComponent(pl.key) + '">この場所のポストを全部見る</a> '
      + '<a class="btn sub small" target="_blank" href="https://www.google.com/maps/search/?api=1&query=' + pl.lat + ',' + pl.lng + '">経路を開く</a></p>';
    spot.scrollIntoView({behavior:'smooth', block:'nearest'});
  });
  bounds.push([pl.lat, pl.lng]);
});
if (bounds.length) map.fitBounds(bounds, {maxZoom:12, padding:[40,40]});
</script>
<?php page_foot('map'); ?>
