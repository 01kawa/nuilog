<?php
require __DIR__.'/lib.php'; db(); require_admin();
$phId = (int)($_GET['photo'] ?? 0);
$st=db()->prepare("SELECT * FROM photos WHERE id=?"); $st->execute([$phId]); $ph=$st->fetch(PDO::FETCH_ASSOC);
if (!$ph || empty($ph['orig_file'])) { http_response_code(404); exit('原画が見つかりません'); }
$path = __DIR__ . '/data/originals/' . basename($ph['orig_file']);
if (!is_file($path)) { http_response_code(404); exit('原画ファイルがありません'); }
$mime = 'application/octet-stream';
$info = @getimagesize($path); if ($info && !empty($info['mime'])) $mime = $info['mime'];
header('Content-Type: ' . $mime);
header('Content-Disposition: attachment; filename="nui_photo_' . $phId . '.' . h($ph['orig_ext']) . '"');
header('Content-Length: ' . filesize($path));
readfile($path);
