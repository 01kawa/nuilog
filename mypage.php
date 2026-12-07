<?php
require __DIR__.'/lib.php'; db();
if (!setting('admin_hash')) { header('Location: setup.php'); exit; }
$admin = is_admin(); $nuis = nuis(); $albums = albums();
$err='';
if ($admin && $_SERVER['REQUEST_METHOD']==='POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if ($action === 'nui_save') {
        $nid = (int)($_POST['nui_id'] ?? 0);
        $name = trim($_POST['nui_name'] ?? ''); $color = trim($_POST['nui_color'] ?? '#f43f5e');
        $intro = trim($_POST['nui_intro'] ?? '');
        $handle = mb_strtolower(ltrim(trim($_POST['nui_handle'] ?? ''), '@'));
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) $color = '#f43f5e';
        if ($handle !== '' && !preg_match('/^[a-z0-9_]{1,30}$/', $handle)) { $err='アカウント名は半角英小文字・数字・アンダースコアで30文字以内にしてください。'; $handle = null; }
        elseif ($handle !== '') {
            $st=db()->prepare("SELECT COUNT(*) FROM nuis WHERE handle=? AND id<>?"); $st->execute([$handle,$nid]);
            if ((int)$st->fetchColumn() > 0) { $err='そのアカウント名は他のぬいが使っています。'; $handle = null; }
        }
        if ($name !== '' && $handle !== null) {
            if ($nid) { db()->prepare("UPDATE nuis SET name=?,color=?,intro=?,handle=? WHERE id=?")->execute([$name,$color,$intro,$handle,$nid]); }
            else { db()->prepare("INSERT INTO nuis(name,color,intro,handle,sort) VALUES(?,?,?,?,99)")->execute([$name,$color,$intro,$handle]); $nid=(int)db()->lastInsertId(); }
            // アイコン画像（正方形に切り抜いて400px JPEGで保存）
            // [修正] 変換できない画像はそのまま公開せず、アイコンにしない（位置情報などが残るのを防ぐ）
            // [修正] 変更のたびに新しいファイル名にして、ホーム画面アイコンも作り直されるようにする
            $iconErr = '';
            if (!empty($_FILES['nui_icon']) && $_FILES['nui_icon']['error'] === UPLOAD_ERR_OK) {
                $file = 'nui_' . $nid . '_' . bin2hex(random_bytes(4)) . '.jpg';
                if (make_derivative($_FILES['nui_icon']['tmp_name'], __DIR__ . '/uploads/' . $file, 400, 88)) {
                    $st = db()->prepare("SELECT icon FROM nuis WHERE id=?"); $st->execute([$nid]); $oldIcon = basename((string)$st->fetchColumn());
                    db()->prepare("UPDATE nuis SET icon=? WHERE id=?")->execute([$file,$nid]);
                    if ($oldIcon !== '' && $oldIcon !== $file && is_file(__DIR__ . '/uploads/' . $oldIcon)) @unlink(__DIR__ . '/uploads/' . $oldIcon);
                } else {
                    $iconErr = 'アイコン画像を変換できなかったので、アイコンは変更していません（JPEGかPNGで試してください）';
                }
            }
            if (!empty($_POST['nui_appicon'])) set_setting('appicon_nui_id', (string)$nid);
            header('Location: mypage.php?msg='.urlencode('ぬいを保存しました' . ($iconErr !== '' ? ' / ' . $iconErr : ''))); exit;
        } elseif ($name === '') { $err='ぬいの名前を入れてください。'; }
    } elseif ($action === 'nui_delete') {
        $nid = (int)($_POST['nui_id'] ?? 0);
        $cnt = (int)db()->query("SELECT COUNT(*) FROM nuis")->fetchColumn();
        if ($cnt > 1 && $nid) { db()->prepare("DELETE FROM nuis WHERE id=?")->execute([$nid]); header('Location: mypage.php?msg='.urlencode('ぬいを削除しました（その子のポストは「ぬい」表示になります）')); exit; }
        $err='最後の1体は削除できません。';
    } elseif ($action === 'album_save') {
        $aid = (int)($_POST['album_id'] ?? 0); $desc = trim($_POST['album_desc'] ?? ''); $name = trim($_POST['album_name'] ?? '');
        if ($aid && $name !== '') { db()->prepare("UPDATE albums SET name=?,description=? WHERE id=?")->execute([$name,$desc,$aid]); header('Location: mypage.php?msg='.urlencode('アルバムを更新しました')); exit; }
        $err='アルバム名を入れてください。';
    } elseif ($action === 'site') {
        $title = trim($_POST['site_title'] ?? '');
        if ($title !== '') set_setting('site_title', $title);
        if (isset($_POST['strip_text'])) set_setting('strip_text', mb_substr(trim((string)$_POST['strip_text']), 0, 100));
        header('Location: mypage.php?msg='.urlencode('設定を保存しました')); exit;
    }
    $nuis = nuis(); $albums = albums();
}
$stats = [
  'posts' => (int)db()->query("SELECT COUNT(*) FROM posts" . ($admin ? '' : " WHERE visibility='public'"))->fetchColumn(),
  'photos' => (int)db()->query("SELECT COUNT(*) FROM photos ph JOIN posts p ON p.id=ph.post_id" . ($admin ? '' : " WHERE p.visibility='public'"))->fetchColumn(),
  'places' => (int)db()->query("SELECT COUNT(DISTINCT place_key) FROM posts WHERE place_key<>''" . ($admin ? '' : " AND visibility='public'"))->fetchColumn(),
];
$usedMb = dir_size_mb(__DIR__ . '/uploads') + dir_size_mb(__DIR__ . '/data');
page_head('マイページ','');
?>
<div class="stats">
<div class="stat"><span class="num"><?=$stats['posts']?></span>ポスト</div>
<div class="stat"><span class="num"><?=$stats['photos']?></span>写真</div>
<div class="stat"><span class="num"><?=$stats['places']?></span>場所</div>
<div class="stat"><span class="num"><?=number_format($usedMb,1)?>MB</span>このアプリの使用量</div>
</div>
<div class="card"><h3>🧸 うちのぬい達</h3>
<div class="nui-strip">
<?php foreach($nuis as $n): ?>
<a class="nui-icon" href="<?=h(nui_url($n))?>" title="<?=h($n['name'])?> <?=h(nui_handle($n))?>"><?= nui_avatar($n, 56) ?></a>
<?php endforeach; ?></div>
<?php $ai = app_icon_nui(); if($ai) echo '<p class="meta">📱 ホーム画面アイコン：いまは「'.h($ai['name']).'」のアイコンです（ぬいの編集で変更できます）</p>'; ?>
<p class="meta">このアプリの使用量は現在 約<?=number_format($usedMb,1)?>MB（写真の原画＋表示用＋サムネイル＋DB）です。サーバー全体の空き容量は、ご利用のホスティングの管理画面で確認してください。</p></div>
<?php if($admin): ?>
<div class="card"><h3>🧸 ぬいを登録・編集</h3>
<?php if($err) echo '<div class="notice warn">'.h($err).'</div>'; ?>
<form method="post" enctype="multipart/form-data">
<input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="nui_save">
<label>編集するぬい（新規は「新規登録」）</label><select name="nui_id" id="nui-select">
<option value="0">＋ 新規登録</option>
<?php $curIconId = (int)(setting('appicon_nui_id', '0') ?? 0); foreach($nuis as $n) echo '<option value="'.(int)$n['id'].'" data-name="'.h($n['name']).'" data-color="'.h($n['color']).'" data-intro="'.h($n['intro']).'" data-handle="'.h($n['handle'] ?? '').'" data-appicon="'.((int)$n['id']===$curIconId?'1':'').'">'.h($n['name']).'</option>'; ?>
</select>
<label>名前</label><input type="text" name="nui_name" id="nui-name">
<label>アカウント名（任意・半角英小文字/数字/_ 、例：miminui）</label>
<div class="handle-input"><span>@</span><input type="text" name="nui_handle" id="nui-handle" placeholder="miminui" autocapitalize="off" autocomplete="off"></div>
<p class="meta">設定するとポストの表示がデフォルトの @owner からその子の @アカウント名 に変わり、プロフィールページのURLも nui.php?handle=… になります。空のままでもOKです。</p>
<label>テーマカラー</label><input type="color" name="nui_color" id="nui-color" value="#f43f5e" style="width:80px;height:44px;padding:2px">
<label>紹介文（任意）</label><input type="text" name="nui_intro" id="nui-intro" placeholder="例：おでかけ担当。桜が好き">
<label>アイコン画像（任意・正方形っぽく表示されます）</label><input type="file" name="nui_icon" accept="image/*,.heic,.heif">
<label style="display:flex;gap:8px;align-items:center;margin-top:10px"><input type="checkbox" name="nui_appicon" id="nui-appicon" value="1" style="width:20px;height:20px"> 📱 この子のアイコンをホーム画面アイコン（ファビコン）にする</label>
<p><button class="btn" type="submit">ぬいを保存</button></p></form>
<form method="post" onsubmit="return confirm('このぬいを削除しますか？')">
<input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="nui_delete">
<label>ぬいを削除</label><select name="nui_id"><?php foreach($nuis as $n) echo '<option value="'.(int)$n['id'].'">'.h($n['name']).'</option>'; ?></select>
<p><button class="btn danger" type="submit">削除する</button></p></form></div>
<div class="card"><h3>📚 アルバムの編集</h3>
<?php foreach($albums as $a): ?>
<form method="post" style="margin-bottom:12px">
<input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="album_save">
<input type="hidden" name="album_id" value="<?=(int)$a['id']?>">
<label><?=h($a['name'])?></label>
<input type="text" name="album_name" value="<?=h($a['name'])?>">
<input type="text" name="album_desc" value="<?=h($a['description'])?>" placeholder="説明（任意）">
<p><button class="btn small" type="submit">更新</button></p></form>
<?php endforeach; if(!$albums) echo '<p class="memo">まだアルバムがありません。</p>'; ?>
</div>
<div class="card"><h3>⚙️ 設定・バックアップ</h3>
<form method="post"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="site">
<label>サイト名</label><input type="text" name="site_title" value="<?=h(setting('site_title', SITE_DEFAULT) ?? '')?>">
<label>TLの紹介文（アイコン帯の見出し）</label><input type="text" name="strip_text" value="<?=h(setting('strip_text', '🧸 この子達が投稿しています') ?? '')?>" placeholder="例：💀俺たちが投稿しています">
<p class="memo">空欄にすると見出しを隠せます。絵文字も使えます。</p>
<p><button class="btn small" type="submit">保存</button></p></form>
<p class="memo">バックアップは FTP で <code>data/</code>（DBと原画）と <code>uploads/</code>（表示用写真・アイコン）をダウンロードするだけです。原画は公開フォルダに置いていないので、見るにはログインが必要です。</p></div>
<script>
const sel=document.getElementById('nui-select');
sel.addEventListener('change',()=>{const o=sel.selectedOptions[0];
document.getElementById('nui-name').value=o.dataset.name||'';
document.getElementById('nui-color').value=o.dataset.color||'#f43f5e';
document.getElementById('nui-intro').value=o.dataset.intro||'';
document.getElementById('nui-handle').value=o.dataset.handle||'';
document.getElementById('nui-appicon').checked=o.dataset.appicon==='1';});
</script>
<?php endif; ?>
<?php page_foot(''); ?>
