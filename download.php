<?php
require 'config.php';
need_login();
$a = q("SELECT a.*, i.user_id FROM attachments a JOIN imprests i ON i.id=a.imprest_id WHERE a.id=?", [(int)($_GET['id'] ?? 0)])->fetch();
if (!$a || ($a['user_id'] != $me['id'] && !$me['offices'] && !$me['is_admin'])) { http_response_code(404); die('File not found.'); }
$f = __DIR__.'/uploads/'.basename($a['stored_name']);
if (!is_file($f)) { http_response_code(404); die('File missing on server.'); }
$types = ['pdf'=>'application/pdf','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png'];
$ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
header('Content-Type: '.($types[$ext] ?? 'application/octet-stream'));
header('Content-Disposition: attachment; filename="'.str_replace('"', '', $a['original_name']).'"');
header('X-Content-Type-Options: nosniff');
readfile($f);
