<?php
/* AI-GMM executive summary. Recomputes the scores from the answers, builds the prompt on the server
   and passes it to the existing brief function. Answers are not stored. */
declare(strict_types=1);
mb_internal_encoding('UTF-8');
const BRIEF_URL = 'https://diagnostic.itgovernanceturkey.com/.netlify/functions/brief';
const MAX_PER_HOUR = 60;   // offices and workshops share one IP

function out(int $code, array $d): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($d, JSON_UNESCAPED_UNICODE);
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') out(405, ['error' => 'method']);
$origin = parse_url((string)($_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_HOST);
$self = preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? ''));
if (!$origin || $origin !== $self) out(403, ['error' => 'origin']);

$in = json_decode((string)file_get_contents('php://input', false, null, 0, 8000), true);
if (!is_array($in) || !is_array($in['a'] ?? null)) out(400, ['error' => 'input']);
$lang = ($in['lang'] ?? '') === 'tr' ? 'tr' : 'en';
$D = json_decode((string)file_get_contents(__DIR__ . "/$lang.json"), true);

$sum = array_fill(0, 6, 0); $n = array_fill(0, 6, 0); $items = [];
foreach ($D['questions'] as $q) {
    if (!array_key_exists($q['id'], $in['a'])) out(400, ['error' => 'incomplete']);
    $v = $in['a'][$q['id']];
    if ($v === null && $q['na']) continue;
    if (!is_int($v) || $v < 0 || $v > 3) out(400, ['error' => 'answer']);
    $sum[$q['d']] += $v; $n[$q['d']]++;
    $items[] = [$v, $D['domains'][$q['d']] . ', ' . ($v + 1) . '/4: ' . $q['q'] . ' ' . $q['o'][$v]];
}
$m = []; foreach ($sum as $k => $s) $m[$k] = $s / $n[$k];
$avg = array_sum($m) / 6;
$lv = (int)min(3, floor($avg + 1e-9), floor(min($m) + 1e-9) + 1);
$dims = implode('; ', array_map(static fn($k) => $D['domains'][$k] . ' ' . (int)round($m[$k] * 100 / 3) . '/100', array_keys($m)));
usort($items, static fn($a, $b) => $a[0] <=> $b[0]);
$weak = implode("\n", array_column($items, 1));
$role = $D['ui']['roles'][(int)($in['role'] ?? -1)] ?? '-';
if (!is_numeric($in['role'] ?? null)) $role = '-';

/* per-IP limit; only a hashed counter is kept */
$dir = is_dir(__DIR__ . '/../../../itgt-contact-data') ? __DIR__ . '/../../../itgt-contact-data' : sys_get_temp_dir();
$rl = $dir . '/brief-' . substr(hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|itgt'), 0, 16) . '.txt';
$now = time();
$hits = array_filter(array_map('intval', @file($rl, FILE_IGNORE_NEW_LINES) ?: []), static fn($t) => $t > $now - 3600);
if (count($hits) >= MAX_PER_HOUR) out(429, ['error' => 'rate']);
$hits[] = $now; @file_put_contents($rl, implode("\n", $hits), LOCK_EX);

$score = (int)round($avg * 100 / 3); $lvn = $lv + 1; $name = $D['levels'][$lv];
$prompt = $lang === 'tr'
? "Sen ITGT Consultancy'nin kıdemli yapay zeka yönetişimi danışmanısın. AI-GMM öz değerlendirme sonucuna dayanarak Türkçe, kısa bir yönetici özeti yaz.
Puanı ve seviyeyi tekrar etme, ekranda zaten görünüyor.
Yanıtlayanın rolü: $role
Genel: Seviye $lvn/5 ($name), $score/100
Alanlar: $dims
Tüm yanıtlar, zayıftan güçlüye (1/4 yok, 2/4 gayriresmî, 3/4 tanımlı ama tutarsız, 4/4 işliyor):
$weak
Kurallar: Yalnızca bu verilere dayan; sektör ortalaması, istatistik veya bilgi uydurma. Abartma: yalnızca 1/4 olan yanıt için yok de, 2/4 ve 3/4 olanlar için kısmen var veya zayıf de; bir alanın tamamı için hiçbir şey yok deme. Bir yanıt 3/4 altındaysa onu güçlü yan diye yazma; güçlü yan yoksa listeyi boş bırak. Sade ve net yaz, Türkçe karakterleri ve imlayı eksiksiz kullan, tire işaretini noktalama olarak kullanma. Okura siz diye hitap et.
YALNIZCA şu JSON'u döndür: {\"ozet\":\"en fazla 2 cümle. İlk cümle: neyin işlediği ve neyin geride kaldığı. İkinci cümle: en kritik tek açık, belirli bir yanıta dayanarak; alan adı vererek genelleme yapma\",\"guclu\":[\"en fazla 2 madde\"],\"acik\":[\"3 madde\"]}"
: "You are a senior AI governance advisor at ITGT Consultancy. Write a short executive summary in English from this AI-GMM self-assessment.
Do not repeat the score or level; they are already on screen.
Respondent's role: $role
Overall: Level $lvn of 5 ($name), $score/100
Domains: $dims
All answers, weakest first (1/4 absent, 2/4 informal, 3/4 defined but uneven, 4/4 working):
$weak
Rules: use only this data; never invent sector averages, statistics or facts. Do not overstate: say something is absent only for a 1/4 answer, and call 2/4 and 3/4 answers partial or weak; never say a whole domain has nothing. Do not call an answer below 3/4 a strength; leave that list empty if there is none. Plain, direct language. Do not use dashes as punctuation. Address the reader as you.
Return ONLY this JSON. Write every value in English, even if a later note is in another language: {\"ozet\":\"2 sentences at most. First: what works and what lags. Second: the single most critical gap, tied to one specific answer; do not generalize about a whole domain\",\"guclu\":[\"2 items at most\"],\"acik\":[\"3 items\"]}";

$payload = json_encode(['prompt' => $prompt, 'lang' => $lang], JSON_UNESCAPED_UNICODE);
$url = getenv('ITGT_BRIEF_URL') ?: BRIEF_URL;
if (function_exists('curl_init')) {
    $c = curl_init($url);
    curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $payload, CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 20]);
    $raw = curl_exec($c);
} else {
    $raw = @file_get_contents($url, false, stream_context_create(['http' => ['method' => 'POST', 'header' => "Content-Type: application/json\r\n", 'content' => $payload, 'timeout' => 20]]));
}
$j = json_decode((string)(json_decode((string)$raw, true)['text'] ?? ''), true);
if (!is_array($j) || !is_string($j['ozet'] ?? null) || $j['ozet'] === '') out(502, ['error' => 'upstream']);
array_walk_recursive($j, static function (&$x) { if (is_string($x)) $x = preg_replace('/\s*—\s*|\s+[–-]\s+/u', ', ', $x); });
$list = static fn($x, $k) => array_slice(array_values(array_filter(is_array($x) ? $x : [], static fn($s) => is_string($s) && trim($s) !== '')), 0, $k);
out(200, ['summary' => $j['ozet'], 'strengths' => $list($j['guclu'] ?? [], 2), 'gaps' => $list($j['acik'] ?? [], 3)]);
