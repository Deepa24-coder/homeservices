<?php
require __DIR__ . '/inc_core.php';
$u = require_role(['provider', 'admin']);
$id = (int)($_GET['id'] ?? 0);
$d = q('SELECT d.file_name, d.mime, d.data, pp.user_id FROM provider_documents d JOIN provider_profiles pp ON pp.id = d.provider_id WHERE d.id = ?', [$id])->fetch();
if (!$d || ($u['role'] !== 'admin' && (int)$d['user_id'] !== (int)$u['id'])) { http_response_code(404); exit('Document not found.'); }
if (!in_array($d['mime'], ['application/pdf', 'image/jpeg', 'image/png'], true)) { http_response_code(415); exit('Unsupported type.'); }
$bin = base64_decode((string)$d['data'], true);
if ($bin === false) { http_response_code(500); exit('Stored document is damaged.'); }
header('Content-Type: ' . $d['mime']);
header('Content-Length: ' . strlen($bin));
header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $d['file_name']) . '"');
header('Cache-Control: private, no-store');
echo $bin;
