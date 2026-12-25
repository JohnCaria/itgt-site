<?php
/* AI-GMM result notice by mail. */
declare(strict_types=1);
mb_internal_encoding('UTF-8');
date_default_timezone_set('Europe/Istanbul');
const DOMAIN = 'itgovernanceturkey.com';
const MAX_PER_HOUR = 60;

function out(int $code, array $d): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($d);
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') out(405, ['error' => 'method']);
$origin = parse_url((string)($_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_HOST);
$self = preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? ''));
if (!$origin || $origin !== $self) out(403, ['error' => 'origin']);
$in = json_decode((string)file_get_contents('php://input', false, null, 0, 8000), true);
if (!is_array($in) || !is_array($in['a'] ?? null)) out(400, ['error' => 'input']);
$lang = ($in['lang'] ?? '') === 'tr' ? 'TR' : 'EN';

/* contact details, asked before the test starts */
$f = static fn(string $k, int $n): string => trim(mb_substr((string)preg_replace('/[\x00-\x1F\x7F\s]+/u', ' ', is_string($in['who'][$k] ?? null) ? $in['who'][$k] : ''), 0, $n));
$c = ['name' => $f('name', 120), 'org' => $f('org', 160), 'email' => $f('email', 160)];
if ($c['name'] === '' || $c['org'] === '' || !filter_var($c['email'], FILTER_VALIDATE_EMAIL)) out(422, ['error' => 'need']);
if ($f('website', 50) !== '') out(200, ['ok' => true]);                 // honeypot
$request = ($in['request'] ?? false) === true;
$may = $request || ($in['who']['ok'] ?? false) === true;

/* scores are recomputed here; the notice is always written in Turkish */
$D = json_decode((string)file_get_contents(__DIR__ . '/tr.json'), true);
$sum = array_fill(0, 6, 0); $n = array_fill(0, 6, 0); $items = []; $all = [];
foreach ($D['questions'] as $i => $q) {
    if (!array_key_exists($q['id'], $in['a'])) out(400, ['error' => 'incomplete']);
    $v = $in['a'][$q['id']];
    if ($v === null && $q['na']) { $all[] = ($i + 1) . '. ' . $q['q'] . "\n   Geçerli değil"; continue; }
    if (!is_int($v) || $v < 0 || $v > 3) out(400, ['error' => 'answer']);
    $sum[$q['d']] += $v; $n[$q['d']]++;
    $line = $q['q'] . "\n   Seviye " . ($v + 1) . ': ' . $q['o'][$v];
    $items[] = [$v, $q['p'], $line]; $all[] = ($i + 1) . '. ' . $line;
}
$m = []; foreach ($sum as $k => $s) $m[$k] = $s / $n[$k];
$avg = array_sum($m) / 6;
$lv = (int)min(floor($avg + 1e-9), floor(min($m) + 1e-9) + 1);
$score = (int)round($avg * 100 / 3);
$role = is_numeric($in['role'] ?? null) ? ($D['ui']['roles'][(int)$in['role']] ?? 'Belirtilmedi') : 'Belirtilmedi';
usort($items, static fn($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

$dir = is_dir(__DIR__ . '/../../../itgt-contact-data') ? __DIR__ . '/../../../itgt-contact-data' : sys_get_temp_dir();
$rl = $dir . '/notify-' . substr(hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|itgt'), 0, 16) . '.txt';
$now = time();
$hits = array_filter(array_map('intval', @file($rl, FILE_IGNORE_NEW_LINES) ?: []), static fn($t) => $t > $now - 3600);
if (count($hits) >= MAX_PER_HOUR) out(429, ['error' => 'rate']);
$hits[] = $now; @file_put_contents($rl, implode("\n", $hits), LOCK_EX);

$head = 'Seviye ' . ($lv + 1) . ' ' . $D['levels'][$lv] . ', ' . $score . '/100';
$subject = ($request ? 'Görüşme talebi, olgunluk testi: ' : 'Olgunluk testi çözüldü: ') . $c['org'] . ', ' . $c['name'] . ' (' . $head . ')';
$b = "Ad Soyad: {$c['name']}\nKurum: {$c['org']}\nE-posta: {$c['email']}\nRol: $role\n";
$b .= 'İletişim izni: ' . ($request ? 'Evet, görüşme istedi' : ($may ? 'Evet' : 'Hayır, yalnızca testi çözdü')) . "\nDil: $lang\nZaman: " . date('d.m.Y H:i') . "\n\nSONUÇ\n$head\n\n";
foreach ($m as $k => $x) $b .= $D['domains'][$k] . ': ' . (int)round($x * 100 / 3) . "/100\n";
$b .= "\nEN ZAYIF BEŞ YANIT\n" . implode("\n", array_map(static fn($x) => $x[2], array_slice($items, 0, 5))) . "\n\nTÜM YANITLAR\n" . implode("\n", $all) . "\n";

require __DIR__ . '/../lib/mail.php';
itgt_mail('cantekinertekin' . '@' . DOMAIN, $subject, $b, $c['email'], 'ITGT Olgunluk Testi') ? out(200, ['ok' => true, 'sent' => !empty($GLOBALS['itgt_sent'])]) : out(502, ['error' => 'send']);
