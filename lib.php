<?php
// ぬい撮りログ - 共通ライブラリ (PHP 8.3+ / SQLite / GD)
// 日付は2種類ある: created_at=投稿タイムスタンプ(TL順), shoot_date=撮影日(カレンダー/年月アーカイブ用)
declare(strict_types=1);
// [修正] https 判定。ConoHa WING のように手前に中継サーバー(nginx)がいると $_SERVER['HTTPS'] が空になるので、中継サーバーからの情報も見る
function is_https(): bool {
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') return true;
    if (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') return true;
    if (strtolower((string)($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '')) === 'on') return true;
    if (strtolower((string)($_SERVER['REQUEST_SCHEME'] ?? '')) === 'https') return true;
    return (string)($_SERVER['SERVER_PORT'] ?? '') === '443';
}
// [修正] サーバー側のキャッシュ（ConoHaのコンテンツキャッシュ等）に画面を保存させない。
// 保存されると、ログイン中の画面（非公開ポスト入り）がゲストに見えてしまうおそれがある
if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('Cache-Control: private, no-store, max-age=0');
    header('X-Accel-Expires: 0');
}
if (session_status() === PHP_SESSION_NONE) {
    // [修正] https のときはクッキーを https 限定にする
    session_set_cookie_params(['httponly'=>true,'samesite'=>'Lax','secure'=>is_https()]);
    session_start();
}
define('DB_PATH', __DIR__ . '/data/app.sqlite');
define('SITE_DEFAULT', 'ぬい撮りログ');
// [修正] 非公開ポストの表示用写真・サムネイルは公開フォルダ(uploads)ではなくここに置く
define('PRIVATE_PHOTO_DIR', __DIR__ . '/data/private');
// [修正] ログイン失敗の制限: 同じ接続元から LOGIN_MAX_FAILS 回失敗したら LOGIN_LOCK_SEC 秒ロック
define('LOGIN_MAX_FAILS', 5);
define('LOGIN_LOCK_SEC', 900);

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    if (!is_dir(__DIR__.'/data')) mkdir(__DIR__.'/data', 0775, true);
    if (!is_dir(__DIR__.'/data/originals')) mkdir(__DIR__.'/data/originals', 0775, true);
    if (!is_dir(__DIR__.'/uploads')) mkdir(__DIR__.'/uploads', 0775, true);
    if (!is_dir(PRIVATE_PHOTO_DIR)) mkdir(PRIVATE_PHOTO_DIR, 0775, true);
    $pdo = new PDO('sqlite:' . DB_PATH);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec("CREATE TABLE IF NOT EXISTS settings (key TEXT PRIMARY KEY, value TEXT)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS nuis (
        id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL,
        color TEXT NOT NULL DEFAULT '#f43f5e', icon TEXT NOT NULL DEFAULT '',
        intro TEXT NOT NULL DEFAULT '', sort INTEGER NOT NULL DEFAULT 0,
        handle TEXT NOT NULL DEFAULT '',
        created_at TEXT NOT NULL DEFAULT (datetime('now','localtime')))");
    // v1.1マイグレーション: 既存DBに handle 列が無ければ追加する（データは消えない）
    $cols = $pdo->query("PRAGMA table_info(nuis)")->fetchAll(PDO::FETCH_ASSOC);
    $hasHandle = false;
    foreach ($cols as $c) if ($c['name'] === 'handle') $hasHandle = true;
    if (!$hasHandle) $pdo->exec("ALTER TABLE nuis ADD COLUMN handle TEXT NOT NULL DEFAULT ''");
    $pdo->exec("CREATE TABLE IF NOT EXISTS albums (
        id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE NOT NULL,
        description TEXT NOT NULL DEFAULT '',
        created_at TEXT NOT NULL DEFAULT (datetime('now','localtime')))");
    $pdo->exec("CREATE TABLE IF NOT EXISTS posts (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        nui_id INTEGER REFERENCES nuis(id) ON DELETE SET NULL,
        album_id INTEGER REFERENCES albums(id) ON DELETE SET NULL,
        body TEXT NOT NULL DEFAULT '',
        area_name TEXT NOT NULL DEFAULT '', lat REAL, lng REAL, place_key TEXT NOT NULL DEFAULT '',
        shoot_date TEXT NOT NULL DEFAULT (date('now','localtime')),
        shoot_time TEXT NOT NULL DEFAULT '',
        visibility TEXT NOT NULL DEFAULT 'public',
        created_at TEXT NOT NULL DEFAULT (datetime('now','localtime')),
        updated_at TEXT NOT NULL DEFAULT (datetime('now','localtime')))");
    $pdo->exec("CREATE TABLE IF NOT EXISTS photos (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        post_id INTEGER NOT NULL REFERENCES posts(id) ON DELETE CASCADE,
        display_file TEXT NOT NULL DEFAULT '', thumb_file TEXT NOT NULL DEFAULT '',
        orig_file TEXT NOT NULL DEFAULT '', orig_ext TEXT NOT NULL DEFAULT '',
        sort INTEGER NOT NULL DEFAULT 0, is_cover INTEGER NOT NULL DEFAULT 0,
        created_at TEXT NOT NULL DEFAULT (datetime('now','localtime')))");
    $pdo->exec("CREATE TABLE IF NOT EXISTS post_tags (
        post_id INTEGER NOT NULL REFERENCES posts(id) ON DELETE CASCADE,
        tag TEXT NOT NULL, PRIMARY KEY(post_id, tag))");
    $pdo->exec("CREATE TABLE IF NOT EXISTS login_attempts (
        ip TEXT PRIMARY KEY, fails INTEGER NOT NULL DEFAULT 0,
        locked_until INTEGER NOT NULL DEFAULT 0, updated_at INTEGER NOT NULL DEFAULT 0)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_posts_shoot ON posts(shoot_date)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_posts_place ON posts(place_key)");
    // 既定のぬい（マイページで名前・アイコンを変更できます）
    $count = (int)$pdo->query("SELECT COUNT(*) FROM nuis")->fetchColumn();
    if ($count === 0) {
        $pdo->prepare("INSERT INTO nuis(name,color,sort) VALUES(?,?,0)")->execute(['ぬい1号','#f43f5e']);
    }
    // v1.3.4修復（1回だけ）: かな始まりのタグが文字化けして保存されていたのを、本文から再生成して直す
    $repaired = $pdo->query("SELECT value FROM settings WHERE key='tags_repaired_134'")->fetchColumn();
    if ($repaired === false) {
        foreach ($pdo->query("SELECT id, body FROM posts")->fetchAll(PDO::FETCH_ASSOC) as $r) sync_tags((int)$r['id'], (string)$r['body']);
        $pdo->prepare("INSERT INTO settings(key,value) VALUES('tags_repaired_134','1') ON CONFLICT(key) DO UPDATE SET value='1'")->execute();
    }
    // [修正] 移行（1回だけ）: 修正前に投稿された非公開ポストの写真を、公開フォルダ(uploads)から data/private へ移す
    $moved = $pdo->query("SELECT value FROM settings WHERE key='private_photos_moved'")->fetchColumn();
    if ($moved === false) {
        foreach ($pdo->query("SELECT id FROM posts WHERE visibility='private'")->fetchAll(PDO::FETCH_COLUMN) as $pid) relocate_post_photos((int)$pid, true);
        $pdo->prepare("INSERT INTO settings(key,value) VALUES('private_photos_moved','1') ON CONFLICT(key) DO UPDATE SET value='1'")->execute();
    }
    return $pdo;
}
function setting(string $k, ?string $default=null): ?string {
    $st = db()->prepare("SELECT value FROM settings WHERE key=?"); $st->execute([$k]);
    $v = $st->fetchColumn(); return $v === false ? $default : $v;
}
function set_setting(string $k, string $v): void {
    db()->prepare("INSERT INTO settings(key,value) VALUES(?,?) ON CONFLICT(key) DO UPDATE SET value=excluded.value")->execute([$k,$v]);
}
function is_admin(): bool { return !empty($_SESSION['admin']); }
function require_admin(): void {
    if (!is_admin()) { header('Location: login.php?next=' . urlencode($_SERVER['REQUEST_URI'] ?? 'index.php')); exit; }
}
function h(?string $s): string { return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }
// [修正] ログイン失敗の回数制限（パスワード総当たり対策）
function client_ip(): string { return (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'); }
function login_wait_seconds(): int {
    $st = db()->prepare("SELECT locked_until FROM login_attempts WHERE ip=?"); $st->execute([client_ip()]);
    return max(0, (int)$st->fetchColumn() - time());
}
function login_failed(): void {
    $ip = client_ip(); $now = time();
    $st = db()->prepare("SELECT fails, updated_at FROM login_attempts WHERE ip=?"); $st->execute([$ip]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    $fails = ($r && $now - (int)$r['updated_at'] < LOGIN_LOCK_SEC) ? (int)$r['fails'] + 1 : 1;
    $locked = $fails >= LOGIN_MAX_FAILS ? $now + LOGIN_LOCK_SEC : 0;
    db()->prepare("INSERT INTO login_attempts(ip,fails,locked_until,updated_at) VALUES(?,?,?,?)
        ON CONFLICT(ip) DO UPDATE SET fails=excluded.fails, locked_until=excluded.locked_until, updated_at=excluded.updated_at")
        ->execute([$ip, $fails, $locked, $now]);
}
function login_succeeded(): void { db()->prepare("DELETE FROM login_attempts WHERE ip=?")->execute([client_ip()]); }
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}
function csrf_check(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) { http_response_code(400); exit('CSRF token error. もう一度お試しください。'); }
}
function nuis(): array { return db()->query("SELECT * FROM nuis ORDER BY sort, id")->fetchAll(PDO::FETCH_ASSOC); }
function albums(): array { return db()->query("SELECT * FROM albums ORDER BY id")->fetchAll(PDO::FETCH_ASSOC); }
function nui_of(?int $id, array $nuis): array {
    foreach ($nuis as $n) if ((int)$n['id']===$id) return $n;
    return ['id'=>0,'name'=>'ぬい','color'=>'#f43f5e','icon'=>'','intro'=>'','handle'=>''];
}
function nui_handle(array $nui): string {
    $hd = trim((string)($nui['handle'] ?? ''));
    return '@' . ($hd !== '' ? $hd : 'owner');
}
function nui_url(array $nui): string {
    $hd = trim((string)($nui['handle'] ?? ''));
    if ($hd !== '') return 'nui.php?handle=' . urlencode($hd);
    return 'nui.php?id=' . (int)($nui['id'] ?? 0);
}
function app_icon_nui(): ?array {
    // ホーム画面アイコンにするぬい：マイページで選んだ子、なければ最初にアイコンがある子
    $all = nuis();
    $want = (int)(setting('appicon_nui_id', '0') ?? 0);
    if ($want) foreach ($all as $n) if ((int)$n['id'] === $want && !empty($n['icon'])) return $n;
    foreach ($all as $n) if (!empty($n['icon'])) return $n;
    return null;
}
function ensure_app_icon(): ?string {
    // uploads/appicon.png（192x192 PNG・中央切り抜き）を選ばれたぬいのアイコンから生成する
    $nui = app_icon_nui(); if (!$nui) return null;
    $srcName = (string)$nui['icon'];
    $dst = __DIR__ . '/uploads/appicon.png';
    if (setting('appicon_src', '') === $srcName && is_file($dst)) return 'uploads/appicon.png?v=' . filemtime($dst);
    $src = __DIR__ . '/uploads/' . $srcName;
    if (!is_file($src) || !function_exists('imagecreatefromjpeg')) return null;
    $info = @getimagesize($src); if (!$info) return null;
    $img = null;
    switch ($info[2]) {
        case IMAGETYPE_JPEG: $img = @imagecreatefromjpeg($src); break;
        case IMAGETYPE_PNG: $img = @imagecreatefrompng($src); break;
        case IMAGETYPE_GIF: $img = @imagecreatefromgif($src); break;
        case IMAGETYPE_WEBP: if (function_exists('imagecreatefromwebp')) $img = @imagecreatefromwebp($src); break;
    }
    if (!$img) return null;
    $w = imagesx($img); $hh = imagesy($img); $side = min($w, $hh);
    $out = imagecreatetruecolor(192, 192);
    $white = imagecolorallocate($out, 255, 255, 255); imagefill($out, 0, 0, $white);
    imagecopyresampled($out, $img, 0, 0, (int)(($w - $side) / 2), (int)(($hh - $side) / 2), 192, 192, $side, $side);
    $ok = imagepng($out, $dst);
    imagedestroy($img); imagedestroy($out);
    if (!$ok) return null;
    set_setting('appicon_src', $srcName);
    return 'uploads/appicon.png?v=' . filemtime($dst);
}
function album_of(?int $id, array $albums): ?array {
    foreach ($albums as $a) if ((int)$a['id']===$id) return $a;
    return null;
}
function extract_tags(string $body): array {
    if (preg_match_all('/#([^\s#＃]+)/u', $body, $m)) {
        // 注意: trim() の文字リストはバイト単位で削られ、かな始まりのタグが文字化けする。必ず正規表現で削ること
        $tags = array_values(array_unique(array_map(fn($t)=>mb_substr(preg_replace('/^[ 　,、]+|[ 　,、]+$/u', '', $t) ?? $t, 0, 50), $m[1])));
        return array_filter($tags, fn($t)=>$t!=='');
    }
    return [];
}
function sync_tags(int $postId, string $body): void {
    db()->prepare("DELETE FROM post_tags WHERE post_id=?")->execute([$postId]);
    $st = db()->prepare("INSERT OR IGNORE INTO post_tags(post_id,tag) VALUES(?,?)");
    foreach (extract_tags($body) as $t) $st->execute([$postId,$t]);
}
function place_key(string $area, ?float $lat, ?float $lng): string {
    if ($lat !== null && $lng !== null) return 'geo:' . round($lat,4) . ',' . round($lng,4);
    if ($area !== '') return 'area:' . mb_strtolower(trim($area));
    return '';
}
function body_html(string $body): string {
    $esc = h($body);
    $linked = preg_replace_callback('/#([^\s#&;]+)/u', fn($m)=>'<a href="search.php?tag=' . urlencode($m[1]) . '">#' . $m[1] . '</a>', $esc);
    return nl2br($linked ?? $esc);
}
function post_photos(int $postId): array {
    $st = db()->prepare("SELECT * FROM photos WHERE post_id=? ORDER BY sort, id"); $st->execute([$postId]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}
// [修正] 写真の置き場所: 公開ポスト=uploads/（そのまま配信）, 非公開ポスト=data/private/（photo.php経由・ログイン時のみ）
function photo_dir(bool $private): string { return $private ? PRIVATE_PHOTO_DIR : __DIR__ . '/uploads'; }
function photo_url(array $ph, string $kind, bool $private): string {
    $file = (string)($kind === 'd' ? ($ph['display_file'] ?? '') : ($ph['thumb_file'] ?? ''));
    if ($file === '') return '';
    if ($private) return 'photo.php?id=' . (int)$ph['id'] . '&s=' . ($kind === 'd' ? 'd' : 't');
    return 'uploads/' . rawurlencode($file);
}
function photo_url_by_id(int $photoId, string $kind = 't'): string {
    $st = db()->prepare("SELECT ph.*, p.visibility FROM photos ph JOIN posts p ON p.id=ph.post_id WHERE ph.id=?");
    $st->execute([$photoId]); $ph = $st->fetch(PDO::FETCH_ASSOC);
    return $ph ? photo_url($ph, $kind, $ph['visibility'] === 'private') : '';
}
function relocate_post_photos(int $postId, bool $private): void {
    // 公開/非公開の切り替えに合わせて、表示用・サムネイルを置き場所ごと移動する
    $to = photo_dir($private); $from = photo_dir(!$private);
    foreach (post_photos($postId) as $ph) {
        foreach (array_unique(array_filter([(string)$ph['display_file'], (string)$ph['thumb_file']])) as $name) {
            $name = basename($name);
            if (!is_file($to . '/' . $name) && is_file($from . '/' . $name)) @rename($from . '/' . $name, $to . '/' . $name);
        }
    }
}
function cover_of(array $photos): ?array {
    foreach ($photos as $ph) if (!empty($ph['is_cover'])) return $ph;
    return $photos[0] ?? null;
}
function nui_avatar(array $nui, int $size=44): string {
    $s = 'width:'.$size.'px;height:'.$size.'px';
    if (!empty($nui['icon'])) return '<img class="avatar" style="'.$s.'" src="uploads/'.h($nui['icon']).'" alt="">';
    $initial = h(mb_substr($nui['name'] ?? 'ぬ', 0, 1));
    return '<span class="avatar avatar-fallback" style="'.$s.';background:'.h($nui['color'] ?? '#f43f5e').'">'.$initial.'</span>';
}
// 画像保存: 原画は data/originals (非公開), 表示用は長辺2048/画質88, サムネは長辺700/画質82 のJPEG
// [修正] 表示用・サムネイルは必ず作り直したJPEGにする（位置情報などのEXIFが消える）。作り直せない形式は保存しない
// [修正] ファイル名にランダムな文字列を付けて、連番で推測されないようにする
function save_uploaded_photo(int $postId, string $tmp, string $origName, bool $private = false): ?int {
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg','jpeg','png','gif','webp','heic','heif'], true)) return null;
    $st = db()->prepare("INSERT INTO photos(post_id,sort) VALUES(?, (SELECT COALESCE(MAX(sort),-1)+1 FROM photos WHERE post_id=?))");
    $st->execute([$postId,$postId]);
    $pid = (int)db()->lastInsertId();
    $origFile = 'orig_' . $pid . '.' . $ext;
    $origPath = __DIR__ . '/data/originals/' . $origFile;
    if (!move_uploaded_file($tmp, $origPath)) {
        // テスト環境等で move_uploaded_file が使えない場合のフォールバック
        if (!copy($tmp, $origPath)) {
            db()->prepare("DELETE FROM photos WHERE id=?")->execute([$pid]); return null;
        }
    }
    $rand = bin2hex(random_bytes(8));
    $display = 'ph_' . $pid . '_' . $rand . '.jpg'; $thumb = 'ph_' . $pid . '_' . $rand . '_t.jpg';
    $dir = photo_dir($private);
    $made = make_derivative($origPath, $dir . '/' . $display, 2048, 88)
         && make_derivative($origPath, $dir . '/' . $thumb, 700, 82);
    if (!$made) {
        // 変換できない形式（サーバーがHEIC非対応など）は、原画をそのまま公開せずに保存をやめる
        foreach ([$display, $thumb] as $f) if (is_file($dir . '/' . $f)) @unlink($dir . '/' . $f);
        if (is_file($origPath)) @unlink($origPath);
        db()->prepare("DELETE FROM photos WHERE id=?")->execute([$pid]);
        return null;
    }
    db()->prepare("UPDATE photos SET display_file=?, thumb_file=?, orig_file=?, orig_ext=? WHERE id=?")
        ->execute([$display,$thumb,$origFile,$ext,$pid]);
    // カバーが無ければ最初の1枚をカバーにする
    $cnt = (int)db()->query("SELECT COUNT(*) FROM photos WHERE post_id=" . $postId . " AND is_cover=1")->fetchColumn();
    if ($cnt === 0) db()->prepare("UPDATE photos SET is_cover=1 WHERE id=?")->execute([$pid]);
    return $pid;
}
function make_derivative(string $src, string $dst, int $max, int $quality): bool {
    // [修正] GDで変換 → だめならImagick（サーバーにあれば、HEICも変換できることがある）
    return make_derivative_gd($src, $dst, $max, $quality) || make_derivative_imagick($src, $dst, $max, $quality);
}
function make_derivative_gd(string $src, string $dst, int $max, int $quality): bool {
    if (!function_exists('imagecreatefromjpeg')) return false;
    $info = @getimagesize($src); if (!$info) return false;
    $img = null;
    switch ($info[2]) {
        case IMAGETYPE_JPEG: $img = @imagecreatefromjpeg($src); break;
        case IMAGETYPE_PNG: $img = @imagecreatefrompng($src); break;
        case IMAGETYPE_GIF: $img = @imagecreatefromgif($src); break;
        case IMAGETYPE_WEBP: if (function_exists('imagecreatefromwebp')) $img = @imagecreatefromwebp($src); break;
    }
    if (!$img) return false;
    // EXIFは撮影日・場所には使わない方針。[修正] 写真の向き(Orientation)だけ反映して、縦写真が横倒しにならないようにする
    if ($info[2] === IMAGETYPE_JPEG) $img = apply_exif_orientation($img, $src);
    $w = imagesx($img); $hh = imagesy($img);
    $scale = min(1.0, $max / max($w, $hh));
    $nw = max(1, (int)round($w*$scale)); $nh = max(1, (int)round($hh*$scale));
    $out = imagecreatetruecolor($nw, $nh);
    $white = imagecolorallocate($out, 255, 255, 255); imagefill($out, 0, 0, $white);
    imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $hh);
    $ok = imagejpeg($out, $dst, $quality);
    imagedestroy($img); imagedestroy($out);
    return (bool)$ok;
}
function apply_exif_orientation($img, string $src) {
    if (!function_exists('exif_read_data')) return $img;
    $ex = @exif_read_data($src);
    $o = is_array($ex) ? (int)($ex['Orientation'] ?? 1) : 1;
    // 回転（反時計回りの角度）→ 左右反転 の順で元の向きに戻す
    $rot = [3=>180, 4=>180, 5=>-90, 6=>-90, 7=>90, 8=>90][$o] ?? 0;
    $flip = in_array($o, [2, 4, 5, 7], true);
    if ($rot !== 0) { $r = imagerotate($img, $rot, 0); if ($r) { imagedestroy($img); $img = $r; } }
    if ($flip && function_exists('imageflip')) imageflip($img, IMG_FLIP_HORIZONTAL);
    return $img;
}
function make_derivative_imagick(string $src, string $dst, int $max, int $quality): bool {
    if (!class_exists('Imagick')) return false;
    try {
        $im = new Imagick();
        $im->readImage($src);
        $im->setIteratorIndex(0);
        if (method_exists($im, 'autoOrient')) $im->autoOrient();
        elseif (method_exists($im, 'autoOrientImage')) $im->autoOrientImage();
        $w = $im->getImageWidth(); $hh = $im->getImageHeight();
        if ($w < 1 || $hh < 1) return false;
        $scale = min(1.0, $max / max($w, $hh));
        $im->resizeImage(max(1, (int)round($w*$scale)), max(1, (int)round($hh*$scale)), Imagick::FILTER_LANCZOS, 1);
        $im->setImageBackgroundColor('white');
        if (defined('Imagick::ALPHACHANNEL_REMOVE')) $im->setImageAlphaChannel(Imagick::ALPHACHANNEL_REMOVE);
        $im->stripImage(); // 位置情報などのメタデータを消す
        $im->setImageFormat('jpeg');
        $im->setImageCompressionQuality($quality);
        $ok = $im->writeImage($dst);
        $im->clear();
        return $ok && is_file($dst) && filesize($dst) > 0;
    } catch (Throwable $e) {
        if (is_file($dst)) @unlink($dst);
        return false;
    }
}
function delete_photo_files(array $ph): void {
    $files = array_unique(array_filter([$ph['display_file'] ?? '', $ph['thumb_file'] ?? '']));
    foreach ($files as $name) {
        foreach ([photo_dir(false), photo_dir(true)] as $dir) { $f = $dir . '/' . basename($name); if (is_file($f)) @unlink($f); }
    }
    if (!empty($ph['orig_file'])) { $f = __DIR__ . '/data/originals/' . basename($ph['orig_file']); if (is_file($f)) @unlink($f); }
}
function dir_size_mb(string $dir): float {
    $sum = 0;
    if (is_dir($dir)) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) if ($f->isFile()) $sum += $f->getSize();
    }
    return $sum / 1048576;
}
function base_url(): string {
    $scheme = is_https() ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/');
    return $scheme . '://' . $host . $dir;
}
function post_card(array $p, array $nuis, array $albums, bool $admin): void {
    $nui = nui_of($p['nui_id'] ? (int)$p['nui_id'] : null, $nuis);
    $album = album_of($p['album_id'] ? (int)$p['album_id'] : null, $albums);
    $photos = post_photos((int)$p['id']);
    $cover = cover_of($photos);
    $priv = ($p['visibility'] ?? '') === 'private';
    echo '<article class="post">';
    echo '<div class="post-head"><a href="' . h(nui_url($nui)) . '">' . nui_avatar($nui) . '</a><div class="post-head-main">';
    echo '<div class="post-name"><a href="' . h(nui_url($nui)) . '" style="color:inherit">' . h($nui['name']) . '</a> <span class="post-sub">' . h(nui_handle($nui)) . ' ・ <a class="post-date" href="post.php?id=' . (int)$p['id'] . '">投稿 ' . h(substr($p['created_at'],0,10)) . '</a></span></div>';
    echo '<div class="meta"><span class="shoot-badge">📷 撮影 ' . h($p['shoot_date']) . ($p['shoot_time'] ? ' ' . h(substr($p['shoot_time'],0,5)) : '') . '</span>';
    if ($p['visibility']==='private') echo '<span>🔒 非公開</span>';
    if ($p['area_name']) echo '<a class="area-chip" href="place.php?key=' . urlencode($p['place_key']) . '">📍 ' . h($p['area_name']) . '</a>';
    echo '</div></div></div>';
    if ($album) echo '<a class="album-banner" href="album.php?id=' . (int)$album['id'] . '">📚 アルバム：' . h($album['name']) . '</a>';
    if ($p['body'] !== '') echo '<p class="memo">' . body_html($p['body']) . '</p>';
    if ($photos) {
        $show = array_slice($photos, 0, 4); $extra = count($photos) - 4;
        echo '<div class="photo-grid n' . min(count($photos),4) . '">';
        foreach ($show as $i => $ph) {
            echo '<button type="button" class="photo-cell viewer-open" data-group="post-' . (int)$p['id'] . '" data-index="' . $i . '" aria-label="写真を大きく見る"><img src="' . h(photo_url($ph, 't', $priv)) . '" alt="" loading="lazy">';
            if (!empty($ph['is_cover'])) echo '<em class="cover-badge">カバー</em>';
            if ($i === 3 && $extra > 0) echo '<em class="more-badge">+' . $extra . '</em>';
            echo '</button>';
        }
        echo '</div>';
        $vdata = ['photos'=>array_map(fn($ph)=>['f'=>photo_url($ph,'d',$priv),'t'=>photo_url($ph,'t',$priv)], $photos),
                  'shoot'=>$p['shoot_date'] . ($p['shoot_time'] ? ' ' . substr($p['shoot_time'],0,5) : ''),
                  'place'=>(string)($p['area_name'] ?? ''), 'url'=>'post.php?id=' . (int)$p['id']];
        echo '<script type="application/json" class="viewer-data" data-group="post-' . (int)$p['id'] . '">' . json_encode($vdata, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP) . '</script>';
        echo '<div class="meta">🖼️ ' . count($photos) . '枚（タップで大きく見られます）</div>';
    }
    echo '<div class="post-actions"><a href="post.php?id=' . (int)$p['id'] . '">💬 詳細・共有</a>';
    if ($admin) echo '<a href="compose.php?id=' . (int)$p['id'] . '">✏️ 編集</a>';
    echo '</div></article>';
}
function page_head(string $title, string $active='', array $og=[], bool $wide=false): void {
    $site = h(setting('site_title', SITE_DEFAULT));
    echo '<!DOCTYPE html><html lang="ja"><head><meta charset="UTF-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">';
    echo '<title>' . h($title) . ' | ' . $site . '</title>';
    if (!empty($og['title'])) {
        echo '<meta property="og:title" content="' . h($og['title']) . '">';
        echo '<meta property="og:type" content="article">';
        if (!empty($og['desc'])) echo '<meta property="og:description" content="' . h($og['desc']) . '">';
        if (!empty($og['image'])) echo '<meta property="og:image" content="' . h($og['image']) . '">';
        echo '<meta name="twitter:card" content="summary_large_image">';
    }
    $icon = ensure_app_icon();
    if ($icon) echo '<link rel="icon" type="image/png" href="' . h($icon) . '"><link rel="apple-touch-icon" href="' . h($icon) . '">';
    echo '<meta name="apple-mobile-web-app-title" content="' . $site . '">';
    $cssV = @filemtime(__DIR__ . '/assets/style.css') ?: 1;
    echo '<link rel="stylesheet" href="assets/style.css?v=' . $cssV . '"></head><body>';
    echo '<header class="topbar"><a class="logo" href="index.php">🧸 ' . $site . '</a><span class="top-links">';
    echo '<a class="top-link" href="mypage.php">マイページ</a> ';
    echo is_admin() ? '<a class="top-link" href="logout.php">ログアウト</a>' : '<a class="top-link" href="login.php">ログイン</a>';
    echo '</span></header><main class="wrap' . ($wide ? ' wrap-map' : '') . '">';
    if (!empty($_GET['msg'])) echo '<div class="notice">' . h((string)$_GET['msg']) . '</div>';
}
function page_foot(string $active=''): void {
    $tabs = [['index.php','tl','🏠','TL'],['albums.php','album','📚','アルバム'],['calendar.php','cal','🗓️','カレンダー'],['map.php','map','🗺️','マップ'],['search.php','search','🔍','検索']];
    if (is_admin()) echo '<a class="fab" href="compose.php" title="ポストする">＋</a>';
    echo '</main><nav class="tabbar">';
    foreach ($tabs as [$href,$key,$icon,$label]) {
        echo '<a href="' . $href . '"' . ($active===$key ? ' class="active"' : '') . '><span>' . $icon . '</span>' . $label . '</a>';
    }
    echo '</nav>';
    echo '<div class="viewer" id="viewer" hidden><div class="viewer-top"><button type="button" class="viewer-btn" id="viewer-close" aria-label="閉じる">✕</button><span class="viewer-count" id="viewer-count"></span></div>'
       . '<button type="button" class="viewer-nav prev" id="viewer-prev" aria-label="前の写真">‹</button>'
       . '<img id="viewer-img" alt="">'
       . '<button type="button" class="viewer-nav next" id="viewer-next" aria-label="次の写真">›</button>'
       . '<div class="viewer-bottom"><span id="viewer-meta"></span><a class="viewer-detail" id="viewer-detail" href="#">詳細ページ</a></div></div>';
    $jsV = @filemtime(__DIR__ . '/assets/app.js') ?: 1;
    echo '<script src="assets/app.js?v=' . $jsV . '"></script></body></html>';
}
