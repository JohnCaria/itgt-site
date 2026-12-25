<?php
/* Sends site mail over authenticated SMTP. Credentials live outside the web root (itgt-contact-data/smtp.json,
   written by the deploy workflow). Mail that cannot be sent is queued there and retried with the next one. */
declare(strict_types=1);

function itgt_data_dir(): string {
    $d = __DIR__ . '/../../../itgt-contact-data';
    if (!is_dir($d)) @mkdir($d, 0750, true);
    return is_dir($d) && is_writable($d) ? $d : '';
}
function itgt_smtp(string $to, string $subject, string $body, string $reply, string $fromName): bool {
    $dir = itgt_data_dir();
    $cfg = $dir ? json_decode((string)@file_get_contents($dir . '/smtp.json'), true) : null;
    if (!is_array($cfg) || empty($cfg['user']) || empty($cfg['pass'])) return false;
    $s = @stream_socket_client('ssl://' . ($cfg['host'] ?? 'smtp.hostinger.com') . ':' . ($cfg['port'] ?? 465), $en, $es, 10);
    if (!$s) return false;
    stream_set_timeout($s, 12);
    $cmd = static function (?string $c, string $want) use ($s): bool {
        if ($c !== null) fwrite($s, $c . "\r\n");
        do { $l = fgets($s, 1024); } while ($l !== false && isset($l[3]) && $l[3] === '-');
        return $l !== false && strncmp($l, $want, strlen($want)) === 0;
    };
    $user = $cfg['user']; $clean = static fn(string $x): string => str_replace(["\r", "\n", '<', '>'], '', $x);
    $h = ['Date: ' . date('r'), 'From: ' . mb_encode_mimeheader($fromName, 'UTF-8', 'B') . ' <' . $user . '>', 'To: <' . $clean($to) . '>',
        'Subject: ' . mb_encode_mimeheader(str_replace(["\r", "\n"], ' ', $subject), 'UTF-8', 'B', "\r\n"),
        'Message-ID: <' . bin2hex(random_bytes(12)) . '@itgovernanceturkey.com>', 'MIME-Version: 1.0', 'Content-Type: text/plain; charset=UTF-8', 'Content-Transfer-Encoding: base64'];
    if ($reply !== '') $h[] = 'Reply-To: <' . $clean($reply) . '>';
    $ok = $cmd(null, '220') && $cmd('EHLO itgovernanceturkey.com', '250') && $cmd('AUTH LOGIN', '334') && $cmd(base64_encode($user), '334') && $cmd(base64_encode($cfg['pass']), '235')
        && $cmd('MAIL FROM:<' . $user . '>', '250') && $cmd('RCPT TO:<' . $clean($to) . '>', '25') && $cmd('DATA', '354')
        && $cmd(implode("\r\n", $h) . "\r\n\r\n" . chunk_split(base64_encode($body)) . '.', '250');
    @fwrite($s, "QUIT\r\n"); fclose($s);
    return $ok;
}
/* true: sent or safely queued */
function itgt_mail(string $to, string $subject, string $body, string $reply = '', string $fromName = 'ITGT Website'): bool {
    if (getenv('ITGT_MAIL_LOG')) return (bool)file_put_contents((string)getenv('ITGT_MAIL_LOG'), "TO $to\nSUBJ $subject\nREPLY $reply\n\n$body\n=====\n", FILE_APPEND);
    $q = itgt_data_dir(); $q = $q ? $q . '/queue' : '';
    if (itgt_smtp($to, $subject, $body, $reply, $fromName)) {
        $GLOBALS['itgt_sent'] = true;
        foreach (array_slice($q ? (glob($q . '/*.json') ?: []) : [], 0, 5) as $f) {
            $lock = $f . '.busy';
            if (!@rename($f, $lock)) continue;
            $m = json_decode((string)@file_get_contents($lock), true);
            if (is_array($m) && itgt_smtp(...$m)) @unlink($lock); else @rename($lock, $f);
        }
        return true;
    }
    if ($q === '') return false;
    if (!is_dir($q)) @mkdir($q, 0750, true);
    if (count(glob($q . '/*.json') ?: []) >= 500) return false;
    return @file_put_contents($q . '/' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.json', json_encode([$to, $subject, $body, $reply, $fromName], JSON_UNESCAPED_UNICODE), LOCK_EX) !== false;
}
