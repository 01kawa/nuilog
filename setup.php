<?php
require __DIR__.'/lib.php'; db();
if (setting('admin_hash')) { header('Location: login.php'); exit; }
$err='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    csrf_check();
    $pw = $_POST['password'] ?? ''; $title = trim($_POST['site_title'] ?? '');
    if (mb_strlen($pw) < 8) $err='パスワードは8文字以上にしてください。';
    else {
        set_setting('admin_hash', password_hash($pw, PASSWORD_DEFAULT));
        if ($title!=='') set_setting('site_title', $title);
        $_SESSION['admin']=true;
        header('Location: mypage.php?msg='.urlencode('セットアップ完了！まず「ぬい」を登録（名前とアイコン）すると投稿が可愛くなります')); exit;
    }
}
page_head('セットアップ');
?>
<div class="card"><h3>🧸 初回セットアップ</h3>
<p class="memo">管理用パスワードを決めるだけです。データベース（SQLite）は自動で作られます。</p>
<?php if($err) echo '<div class="notice warn">'.h($err).'</div>'; ?>
<form method="post">
<input type="hidden" name="csrf" value="<?=h(csrf_token())?>">
<label>サイト名（任意）</label><input type="text" name="site_title" value="ぬい撮りログ">
<label>管理パスワード（8文字以上）</label><input type="password" name="password" required autocomplete="new-password">
<p><button class="btn" type="submit">セットアップする</button></p></form></div>
<?php page_foot(''); ?>
