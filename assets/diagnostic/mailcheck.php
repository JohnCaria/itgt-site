<?php
/* temporary: reports why mail() is refused. Sends only to our own mailboxes. */
header('Content-Type: application/json');
if (!hash_equals('07c1f4b2e9d84a55', (string)($_GET['k'] ?? ''))) { http_response_code(404); exit; }
$dom = 'itgovernanceturkey.com'; $r = [];
$t = [['info','cantekinertekin','-f'],['info','cantekinertekin',''],['','cantekinertekin',''],['info','info','-f']];
foreach ($t as [$f, $to, $p]) {
    error_clear_last();
    $h = $f ? "From: $f@$dom" : '';
    $ok = $p ? @mail("$to@$dom", 'ITGT mail denemesi', 'Deneme', $h, "-f$f@$dom") : @mail("$to@$dom", 'ITGT mail denemesi', 'Deneme', $h);
    $r[] = [$f ?: '-', $to, $p, $ok, error_get_last()['message'] ?? null];
}
$mx = []; @getmxrr($dom, $mx);
echo json_encode(['r' => $r, 'php' => PHP_VERSION, 'sendmail' => ini_get('sendmail_path'), 'disabled' => ini_get('disable_functions'), 'mx' => $mx, 'txt' => array_column(@dns_get_record($dom, DNS_TXT) ?: [], 'txt'), 'dir' => is_dir(__DIR__ . '/../../../itgt-contact-data'), 'reqs' => array_map(fn($x) => [basename($x), count(file($x))], glob(__DIR__ . '/../../../itgt-contact-data/requests-*.jsonl') ?: [])]);
