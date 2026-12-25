<?php
/* temporary: mail status without addresses or content */
header('Content-Type: application/json');
if (!hash_equals('07c1f4b2e9d84a55', (string)($_GET['k'] ?? ''))) { http_response_code(404); exit; }
$home = preg_match('#^(/home/[^/]+)#', __DIR__, $m) ? $m[1] : ''; $log = $home . '/.logs/exim.log';
$l = is_readable($log) ? array_slice(file($log) ?: [], -4) : [];
$s = @stream_socket_client('ssl://smtp.hostinger.com:465', $en, $es, 8); $b = $s ? fgets($s, 200) : "$en $es"; if ($s) fclose($s);
$d = __DIR__ . '/../../../itgt-contact-data';
echo json_encode(['log' => array_map(fn($x) => substr(preg_replace('/[\w.+-]+@/', '*@', $x), 0, 170), $l), 'smtp' => trim((string)$b), 'cfg' => is_file("$d/smtp.json"), 'queue' => count(glob("$d/queue/*.json") ?: [])]);
