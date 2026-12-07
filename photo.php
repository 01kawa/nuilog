<?php
// [修正で追加] 写真の配信口。非公開ポストの写真は data/private に置いてあり、ログイン中だけここ経由で見られる
require __DIR__.'/lib.php'; db();
$id = (int)($_GET['id'] ?? 0);
$kind = ($_GET['s'] ?? 't') === 'd' ? 'd' : 't';
$st = db()->prepare("SELECT ph.*, p.visibility FROM photos ph JOIN posts p ON p.id=ph.post_id WHERE ph.id=?");
$st->execute([$id]); $ph = $st->fetch(PDO::FETCH_ASSOC);
if (!$ph) { http_response_code(404); exit('見つかりません'); }
$private = $ph['visibility'] === 'private';
if ($private && !is_admin()) { http_response_code(404); exit('見つかりません'); }
session_write_close(); // 写真を何枚も同時に読み込むときに待たされないように
$name = basename((string)($kind === 'd' ? $ph['display_file'] : $ph['thumb_file']));
$path = '';
if ($name !== '') {
    foreach ([photo_dir($private), photo_dir(!$private)] as $dir) {
        if (is_file($dir . '/' . $name)) { $path = $dir . '/' . $name; break; }
    }
}
if ($path === '') { http_response_code(404); exit('見つかりません'); }
$info = @getimagesize($path);
header('Content-Type: ' . (($info && !empty($info['mime'])) ? $info['mime'] : 'image/jpeg'));
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, max-age=86400');
header('X-Accel-Expires: 0'); // 中継サーバー(nginx)には保存させない
header('X-Content-Type-Options: nosniff');
readfile($path);
