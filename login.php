<?php
require __DIR__.'/lib.php'; db();
if (!setting('admin_hash')) { header('Location: setup.php'); exit; }
$err='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    csrf_check();
    if (password_verify($_POST['password'] ?? '', setting('admin_hash'))) {
        session_regenerate_id(true); $_SESSION['admin']=true;
        $next = $_POST['next'] ?? 'index.php'; if (!preg_match('#^[a-z0-9_\.\?=&%/-]+$#i',$next)) $next='index.php';
        header('Location: '.$next); exit;
    } $err='パスワードが違います。';
}
page_head('ログイン');
?>
<div class="card"><h3>ログイン</h3>
<?php if($err) echo '<div class="notice warn">'.h($err).'</div>'; ?>
<form method="post"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>">
<input type="hidden" name="next" value="<?=h($_GET['next'] ?? 'index.php')?>">
<label>管理パスワード</label><input type="password" name="password" required autocomplete="current-password">
<p><button class="btn" type="submit">ログイン</button></p></form>
<p class="meta">ログインしなくても、公開ポストは誰でも見られます。非公開ポストと原画ダウンロードはログイン時のみです。</p></div>
<?php page_foot(''); ?>
