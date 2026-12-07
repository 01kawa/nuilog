<?php
require __DIR__.'/lib.php'; db();
if (!setting('admin_hash')) { header('Location: setup.php'); exit; }
$err='';
$wait = login_wait_seconds();
if ($_SERVER['REQUEST_METHOD']==='POST') {
    csrf_check();
    $pw = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    if ($wait > 0) {
        // [修正] 失敗が続いたら一定時間ロック（総当たり対策）
        $err = 'ログインに何度も失敗したため、一時的にロックしています。約' . (int)ceil($wait / 60) . '分後にもう一度お試しください。';
    } elseif (password_verify($pw, (string)setting('admin_hash'))) {
        login_succeeded();
        session_regenerate_id(true); $_SESSION['admin']=true;
        $next = (string)($_POST['next'] ?? 'index.php');
        // [修正] 「//別サイト」のような外部への飛ばし先を拒否
        if (!preg_match('#^[a-z0-9_\.\?=&%/-]+$#i',$next) || str_starts_with($next, '//')) $next='index.php';
        header('Location: '.$next); exit;
    } else {
        login_failed(); sleep(1);
        $err='パスワードが違います。';
    }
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
