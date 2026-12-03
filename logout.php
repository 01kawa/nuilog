<?php
require __DIR__.'/lib.php';
unset($_SESSION['admin']);
header('Location: index.php?msg='.urlencode('ログアウトしました'));
