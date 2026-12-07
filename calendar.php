<?php
require __DIR__.'/lib.php'; db();
if (!setting('admin_hash')) { header('Location: setup.php'); exit; }
$nuis = nuis(); $albums = albums(); $admin = is_admin();
$vis = $admin ? '' : " AND visibility='public'";
// カレンダーは撮影日(shoot_date)でまとめる。投稿日は関係なし
$ym = preg_match('/^\d{4}-\d{2}$/', $_GET['ym'] ?? '') ? $_GET['ym'] : null;
if (!$ym) {
    $latest = db()->query("SELECT MAX(shoot_date) FROM posts WHERE 1=1" . $vis)->fetchColumn();
    $ym = $latest ? substr((string)$latest, 0, 7) : date('Y-m');
}
$first = $ym . '-01';
$daysInMonth = (int)date('t', strtotime($first));
$startDow = (int)date('w', strtotime($first)); // 0=日
$st = db()->prepare("SELECT * FROM posts WHERE shoot_date LIKE ?" . $vis . " ORDER BY shoot_date, shoot_time, id");
$st->execute([$ym . '-%']); $monthPosts = $st->fetchAll(PDO::FETCH_ASSOC);
$byDay = [];
foreach ($monthPosts as $p) $byDay[$p['shoot_date']][] = $p;
$day = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['day'] ?? '') ? $_GET['day'] : null;
if (!$day || !isset($byDay[$day])) { $keys = array_keys($byDay); $day = $keys ? end($keys) : $first; }
$prev = date('Y-m', strtotime($first . ' -1 month')); $next = date('Y-m', strtotime($first . ' +1 month'));
// 年月ピッカー用: 撮影日の年月ごとの件数とカバー
$picker = db()->query("SELECT substr(shoot_date,1,7) AS ym, COUNT(*) AS c FROM posts WHERE 1=1" . $vis . " GROUP BY ym ORDER BY ym DESC")->fetchAll(PDO::FETCH_ASSOC);
// 過去の今日: 撮影日の月日が今日と同じ過去ポスト（今年の今日は除く）
$st3 = db()->prepare("SELECT * FROM posts WHERE substr(shoot_date,6,5)=? AND shoot_date<?" . $vis . " ORDER BY shoot_date DESC LIMIT 3");
$st3->execute([date('m-d'), date('Y-m-d')]); $onThisDay = $st3->fetchAll(PDO::FETCH_ASSOC);
page_head('カレンダー','cal');
?>
<div class="cal-head">
<a class="btn sub small" href="calendar.php?ym=<?=$prev?>">‹ 前月</a>
<button class="btn small" id="picker-btn" type="button"><?=h(date('Y年n月', strtotime($first)))?> ▾</button>
<a class="btn sub small" href="calendar.php?ym=<?=$next?>">翌月 ›</a>
</div>
<div id="picker" class="card" style="display:none">
<h3>年月を選ぶ（撮影日ベース・写真がある月が目立ちます）</h3>
<div class="picker-grid">
<?php if(!$picker) echo '<p class="memo">まだポストがありません。</p>'; ?>
<?php foreach($picker as $row):
    $st2 = db()->prepare("SELECT id, visibility FROM posts WHERE shoot_date LIKE ?" . $vis . " ORDER BY shoot_date LIMIT 1"); $st2->execute([$row['ym'].'-%']);
    $fp = $st2->fetch(PDO::FETCH_ASSOC); $cov = $fp ? cover_of(post_photos((int)$fp['id'])) : null;
    $covPriv = $fp && $fp['visibility']==='private';
?>
<a class="picker-tile <?= $row['ym']===$ym?'active':'' ?>" href="calendar.php?ym=<?=h($row['ym'])?>">
<?php if($cov) echo '<img src="'.h(photo_url($cov, 't', $covPriv)).'" alt="">'; ?>
<span><?=h(date('Y年n月', strtotime($row['ym'].'-01')))?><br><small><?= (int)$row['c'] ?>ポスト</small></span></a>
<?php endforeach; ?></div>
<p class="meta">投稿が無い月は表示されません。数年前のポストも、撮影日でここに並びます。</p>
</div>
<?php if($onThisDay): ?>
<h3 class="day-title">🕰️ 過去の今日（<?=h(date('n月j日'))?>の思い出）</h3>
<?php foreach($onThisDay as $p) post_card($p, $nuis, $albums, $admin); ?>
<?php endif; ?>
<table class="cal"><thead><tr><th class="sun">日</th><th>月</th><th>火</th><th>水</th><th>木</th><th>金</th><th class="sat">土</th></tr></thead><tbody><tr>
<?php
for ($i=0; $i<$startDow; $i++) echo '<td class="empty"></td>';
for ($d=1; $d<=$daysInMonth; $d++) {
    $date = sprintf('%s-%02d', $ym, $d);
    $posts = $byDay[$date] ?? [];
    echo '<td class="day' . ($date===$day ? ' selected' : '') . '">';
    if ($posts) {
        $cov = cover_of(post_photos((int)$posts[0]['id']));
        echo '<a href="calendar.php?ym=' . $ym . '&day=' . $date . '">';
        if ($cov) { echo '<img src="' . h(photo_url($cov, 't', $posts[0]['visibility']==='private')) . '" alt="">'; echo '<span class="day-num-badge">' . $d . '</span>'; }
        else echo '<span class="day-num">' . $d . '</span>';
        if (count($posts) > 1) echo '<span class="count-badge">' . count($posts) . '</span>';
        echo '</a>';
    } else echo '<span class="day-num">' . $d . '</span>';
    echo '</td>';
    if (($startDow + $d) % 7 === 0 && $d < $daysInMonth) echo '</tr><tr>';
}
$rest = (7 - ($startDow + $daysInMonth) % 7) % 7;
for ($i=0; $i<$rest; $i++) echo '<td class="empty"></td>';
?>
</tr></tbody></table>
<h3 class="day-title">📷 <?=h($day)?> のポスト（撮影日）</h3>
<?php if(empty($byDay[$day])) echo '<div class="card"><p class="memo">この日のポストはありません。写真がある日をタップしてください。</p></div>'; ?>
<?php foreach(($byDay[$day] ?? []) as $p) post_card($p, $nuis, $albums, $admin); ?>
<script>
document.getElementById('picker-btn').addEventListener('click',()=>{const p=document.getElementById('picker');p.style.display=p.style.display==='none'?'block':'none';});
</script>
<?php page_foot('cal'); ?>
