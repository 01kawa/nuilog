<?php
require __DIR__.'/lib.php'; db(); require_admin();
$nuis = nuis(); $albums = albums();
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$post = null;
if ($id) { $st=db()->prepare("SELECT * FROM posts WHERE id=?"); $st->execute([$id]); $post=$st->fetch(PDO::FETCH_ASSOC); if(!$post){http_response_code(404); exit('見つかりません');} }
$err='';
// [修正] 写真の合計がサーバーの上限(post_max_size)を超えると、送った内容が丸ごと捨てられて分かりにくいエラーになるので、先に案内する
if ($_SERVER['REQUEST_METHOD']==='POST' && empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    $back = 'compose.php' . ($id ? '?id=' . $id . '&' : '?');
    header('Location: ' . $back . 'msg=' . urlencode('写真の合計サイズがサーバーの上限（' . ini_get('post_max_size') . '）を超えたため、投稿できませんでした。枚数を減らして、何回かに分けて追加してください。')); exit;
}
if ($_SERVER['REQUEST_METHOD']==='POST') {
    csrf_check();
    // [修正] 写真の個別操作（カバー指定 / 削除）はPOST＋CSRFトークン必須にした（以前はリンクを踏むだけで実行できた）
    if ($id && isset($_POST['photo_op'])) {
        [$op, $phId] = array_pad(explode(':', (string)$_POST['photo_op'], 2), 2, '0');
        $phId = (int)$phId;
        $st=db()->prepare("SELECT * FROM photos WHERE id=? AND post_id=?"); $st->execute([$phId,$id]); $ph=$st->fetch(PDO::FETCH_ASSOC);
        if ($ph) {
            if ($op==='cover') {
                db()->prepare("UPDATE photos SET is_cover=0 WHERE post_id=?")->execute([$id]);
                db()->prepare("UPDATE photos SET is_cover=1 WHERE id=?")->execute([$phId]);
            } elseif ($op==='del') {
                delete_photo_files($ph);
                db()->prepare("DELETE FROM photos WHERE id=?")->execute([$phId]);
                $rest = post_photos($id);
                $hasCover = (int)db()->query("SELECT COUNT(*) FROM photos WHERE post_id=".$id." AND is_cover=1")->fetchColumn();
                if ($rest && $hasCover===0) db()->prepare("UPDATE photos SET is_cover=1 WHERE id=?")->execute([(int)$rest[0]['id']]);
            }
        }
        header('Location: compose.php?id='.$id.'&msg='.urlencode('写真を更新しました')); exit;
    }
    if (isset($_POST['delete_post']) && $id) {
        foreach (post_photos($id) as $ph) delete_photo_files($ph);
        db()->prepare("DELETE FROM posts WHERE id=?")->execute([$id]);
        header('Location: index.php?msg='.urlencode('ポストを削除しました')); exit;
    }
    $body = trim($_POST['body'] ?? '');
    $shoot = trim($_POST['shoot_date'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $shoot)) $shoot = date('Y-m-d');
    $shootTime = trim($_POST['shoot_time'] ?? '');
    if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $shootTime)) $shootTime = '';
    $nuiId = (int)($_POST['nui_id'] ?? 0); if (!$nuiId && $nuis) $nuiId = (int)$nuis[0]['id'];
    // アルバム: 既存選択 or その場で新規作成（1ポスト1アルバム）
    $albumId = (int)($_POST['album_id'] ?? 0);
    $newAlbum = trim($_POST['new_album'] ?? '');
    if ($newAlbum !== '') {
        db()->prepare("INSERT OR IGNORE INTO albums(name) VALUES(?)")->execute([$newAlbum]);
        $st=db()->prepare("SELECT id FROM albums WHERE name=?"); $st->execute([$newAlbum]); $albumId=(int)$st->fetchColumn();
    }
    $area = trim($_POST['area_name'] ?? '');
    $lat = ($_POST['lat'] ?? '') !== '' ? (float)$_POST['lat'] : null;
    $lng = ($_POST['lng'] ?? '') !== '' ? (float)$_POST['lng'] : null;
    if ($lat !== null && ($lat < -90 || $lat > 90)) $lat = null;
    if ($lng !== null && ($lng < -180 || $lng > 180)) $lng = null;
    $vis = ($_POST['visibility'] ?? 'public') === 'private' ? 'private' : 'public';
    $key = place_key($area, $lat, $lng);
    $hasPhotos = !empty($_FILES['photos']['name'][0]);
    if ($body === '' && !$hasPhotos && !$id) $err = '本文か写真のどちらかは入れてください。';
    else {
        if ($id) {
            db()->prepare("UPDATE posts SET nui_id=?,album_id=?,body=?,area_name=?,lat=?,lng=?,place_key=?,shoot_date=?,shoot_time=?,visibility=?,updated_at=datetime('now','localtime') WHERE id=?")
                ->execute([$nuiId ?: null, $albumId ?: null, $body, $area, $lat, $lng, $key, $shoot, $shootTime, $vis, $id]);
            $postId = $id;
        } else {
            db()->prepare("INSERT INTO posts(nui_id,album_id,body,area_name,lat,lng,place_key,shoot_date,shoot_time,visibility) VALUES(?,?,?,?,?,?,?,?,?,?)")
                ->execute([$nuiId ?: null, $albumId ?: null, $body, $area, $lat, $lng, $key, $shoot, $shootTime, $vis]);
            $postId = (int)db()->lastInsertId();
        }
        sync_tags($postId, $body);
        relocate_post_photos($postId, $vis === 'private'); // [修正] 公開/非公開の切り替えに合わせて写真の置き場所も移す
        // 写真アップロード（複数・あとから追加も同じ経路）
        $upErr = [];
        if (!empty($_FILES['photos']) && is_array($_FILES['photos']['name'])) {
            foreach ($_FILES['photos']['name'] as $i => $name) {
                if (($name ?? '') === '' || ($_FILES['photos']['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
                if ($_FILES['photos']['error'][$i] !== UPLOAD_ERR_OK) { $upErr[] = $name . '（アップロードエラー）'; continue; }
                if (save_uploaded_photo($postId, $_FILES['photos']['tmp_name'][$i], $name, $vis === 'private') === null) $upErr[] = $name . '（この形式は表示用に変換できないため保存しませんでした。JPEGで上げてください）';
            }
        }
        $msg = $id ? '更新しました' : 'ポストしました！';
        if ($upErr) $msg .= ' / 一部写真に問題: ' . implode(', ', $upErr);
        header('Location: post.php?id='.$postId.'&msg='.urlencode($msg)); exit;
    }
}
$v = $post ?: ['nui_id'=>($nuis[0]['id'] ?? 0),'album_id'=>0,'body'=>'','area_name'=>'','lat'=>'','lng'=>'','shoot_date'=>date('Y-m-d'),'shoot_time'=>'','visibility'=>'public'];
$photos = $id ? post_photos($id) : [];
page_head($id?'ポストを編集':'ポストする','tl');
?>
<div class="card"><h3><?= $id?'✏️ ポストを編集':'🧸 ポイポイ投稿' ?></h3>
<?php if($err) echo '<div class="notice warn">'.h($err).'</div>'; ?>
<form method="post" enctype="multipart/form-data">
<input type="hidden" name="csrf" value="<?=h(csrf_token())?>">
<label>投稿するぬい（選んだ子がアバターになります）</label>
<div class="nui-picker">
<?php foreach($nuis as $n): ?>
<label class="nui-choice"><input type="radio" name="nui_id" value="<?=(int)$n['id']?>" <?= (int)$v['nui_id']===(int)$n['id']?'checked':'' ?>>
<?= nui_avatar($n, 40) ?><span><?=h($n['name'])?></span></label>
<?php endforeach; ?>
</div>
<label>本文（ハッシュタグは #桜 のように書くと横断検索用タグになります）</label>
<textarea name="body" placeholder="今日は桜と一緒に… #お花見 #ぬい撮り"><?=h($v['body'])?></textarea>
<label>写真（複数OK・あとから編集で追加できます。1枚目が自動でカバー写真になります）</label>
<input type="file" name="photos[]" accept="image/*,.heic,.heif" multiple>
<p class="meta">原画はそのまま非公開フォルダに保存し、表示用（長辺2048px）とサムネイルを別に作ります。サーバーが変換できない形式（HEICなど）は保存されません。iPhoneはカメラ設定を「互換性優先」にするとJPEGになります。</p>
<?php if($photos): ?>
<div class="photo-grid n<?=min(count($photos),4)?>">
<?php foreach($photos as $ph): ?>
<span class="photo-cell"><img src="<?=h(photo_url($ph, 't', ($post['visibility'] ?? '') === 'private'))?>" alt="">
<?php if(!empty($ph['is_cover'])) echo '<em class="cover-badge">カバー</em>'; ?></span>
<?php endforeach; ?></div>
<div class="photo-ops">
<?php foreach($photos as $ph): ?>
<span class="tag">#<?=(int)$ph['id']?> <?= !empty($ph['is_cover'])?'（カバー）':'' ?>
<button type="submit" class="link-btn" form="photo-op-form" name="photo_op" value="cover:<?=(int)$ph['id']?>">カバーにする</button> /
<button type="submit" class="link-btn" form="photo-op-form" name="photo_op" value="del:<?=(int)$ph['id']?>" onclick="return confirm('この写真を削除しますか？原画も消えます')">削除</button></span>
<?php endforeach; ?></div>
<?php endif; ?>
<div class="grid2">
<div><label>撮影日（アーカイブ用）＊</label><input type="date" name="shoot_date" value="<?=h($v['shoot_date'])?>" required>
<p class="meta">投稿日とは別です。数年前の記録はここを撮影した日にしてください。カレンダー・年月検索はこの日付でまとめます。</p></div>
<div><label>撮影時刻（任意）</label><input type="time" name="shoot_time" value="<?=h($v['shoot_time'] ? substr($v['shoot_time'],0,5) : '')?>"></div>
</div>
<label>エリア・場所（任意 / 入力すると候補が出ます・海外OK）</label>
<input type="text" id="location_name" name="area_name" value="<?=h($v['area_name'])?>" placeholder="例：大阪・関西万博、ソウル、JAXA筑波宇宙センター" autocomplete="off">
<div id="loc-suggest" class="suggest"></div>
<div class="grid2">
<div><label>緯度（任意・候補を選ぶと自動入力）</label><input type="text" id="lat" name="lat" value="<?=h((string)$v['lat'])?>" placeholder="34.6698"></div>
<div><label>経度（任意）</label><input type="text" id="lng" name="lng" value="<?=h((string)$v['lng'])?>" placeholder="135.5331"></div>
</div>
<div class="grid2">
<div><label>アルバム（任意・1ポスト1つ）</label><select name="album_id">
<option value="0">（なし）</option>
<?php foreach($albums as $a) echo '<option value="'.(int)$a['id'].'"'.((int)$v['album_id']===(int)$a['id']?' selected':'').'>'.h($a['name']).'</option>'; ?>
</select></div>
<div><label>新しいアルバムを作る（任意）</label><input type="text" name="new_album" placeholder="例：万博2025"></div>
</div>
<label>公開範囲</label><select name="visibility">
<option value="public" <?= $v['visibility']==='public'?'selected':'' ?>>公開</option>
<option value="private" <?= $v['visibility']==='private'?'selected':'' ?>>非公開（自分だけ）</option></select>
<p><button class="btn" type="submit"><?= $id?'更新する':'ポストする' ?></button>
<?php if($id): ?><button class="btn danger" type="submit" name="delete_post" value="1" onclick="return confirm('このポストと写真を全部削除しますか？')">ポストを削除</button><?php endif; ?></p>
</form>
<?php if($id): ?><form id="photo-op-form" method="post" action="compose.php?id=<?=$id?>"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"></form><?php endif; ?>
</div>
<?php page_foot('tl'); ?>
