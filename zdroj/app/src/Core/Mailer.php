<?php
declare(strict_types=1);

namespace Sup\Core;

use Sup\Api\ApiError;

/**
 * Odesílání e-mailů (2.9.1, jako 0.21): vlastní SMTP (STARTTLS / SSL, přihlášení), funkce mail() hostingu, nebo „log“
 * (zápis do DATA_DIR/mail.log – zkoušení a testy, nic se neodešle). Nastavení v settings 'mail'; heslo SMTP je uložené
 * zašifrované klíčem odvozeným z tajného klíče instalace (config.json) – v databázi ani v záloze není čitelné.
 */
final class Mailer
{
    public const TRANSPORTS = ['off', 'smtp', 'mail', 'log'];
    public const DEFAULTS = ['transport' => 'off', 'host' => '', 'port' => 587, 'secure' => 'tls', 'user' => '', 'pass' => '', 'from' => '', 'from_name' => ''];

    /** Nastavení (heslo zašifrované). */
    public static function cfg(): array
    {
        return array_merge(self::DEFAULTS, array_intersect_key((array)Config::get('mail', []), self::DEFAULTS));
    }

    /** Nastavení pro administraci – bez hesla. */
    public static function view(): array
    {
        $c = self::cfg();
        $has = $c['pass'] !== '';
        unset($c['pass']);
        return $c + ['has_pass' => $has, 'ready' => self::ready()];
    }

    /** Jsou e-maily zapnuté a vyplněné? */
    public static function ready(): bool
    {
        $c = self::cfg();
        return match ($c['transport']) {
            'smtp' => $c['host'] !== '' && self::from($c) !== '',
            'mail', 'log' => true,
            default => false,
        };
    }

    private static function key(): string { return hash('sha256', 'mail-pass:' . Config::secret(), true); }

    public static function seal(string $plain): string
    {
        if ($plain === '') return '';
        $n = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return 'v1:' . base64_encode($n . sodium_crypto_secretbox($plain, $n, self::key()));
    }

    public static function open(string $sealed): string
    {
        if (!str_starts_with($sealed, 'v1:')) return '';
        $raw = base64_decode(substr($sealed, 3), true);
        if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) return '';
        $p = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), self::key());
        return $p === false ? '' : $p;
    }

    /** Uloží nastavení; pass: null = beze změny, '' = smazat. */
    public static function save(array $in, ?string $pass): array
    {
        $c = self::cfg();
        foreach (['transport', 'host', 'port', 'secure', 'user', 'from', 'from_name'] as $k) if (array_key_exists($k, $in)) $c[$k] = $in[$k];
        if ($pass !== null) $c['pass'] = self::seal($pass);
        Config::set('mail', $c);
        return self::view();
    }

    private static function from(array $c): string
    {
        $f = trim((string)$c['from']);
        if ($f === '' && filter_var($c['user'], FILTER_VALIDATE_EMAIL)) $f = $c['user'];   // SMTP obvykle chce odesílatele = přihlašovací jméno
        return $f;
    }

    /**
     * Odešle textový e-mail, volitelně s přílohami ($files = [{name, mime, data}], 2.9.15 – QR platby).
     * Chyba = ApiError VALIDATION s popisem (zobrazí se uživateli).
     */
    public static function send(string $to, string $subject, string $text, array $files = []): void
    {
        $c = self::cfg();
        if (!self::ready()) throw new ApiError('VALIDATION', I18n::t('mail.off'));
        $org = (array)Config::get('org', []);
        $from = self::from($c) ?: 'noreply@' . preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
        $fromName = trim((string)($c['from_name'] ?: ($org['name'] ?? '')));
        $to = trim($to);
        if (!filter_var($to, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $to . $subject)) throw new ApiError('VALIDATION', I18n::t('mail.bad_to'));

        if ($c['transport'] === 'log') {
            $entry = json_encode(['at' => date('c'), 'to' => $to, 'subject' => $subject, 'text' => $text] + ($files ? ['files' => array_map(fn($f) => ['name' => $f['name'], 'mime' => $f['mime'], 'size' => strlen($f['data'])], $files)] : []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (@file_put_contents(DATA_DIR . '/mail.log', $entry . "\n", FILE_APPEND | LOCK_EX) === false) throw new ApiError('VALIDATION', I18n::t('mail.log_fail'));
            return;
        }
        $headers = [
            'From' => self::addr($from, $fromName),
            'Reply-To' => $from,
            'MIME-Version' => '1.0',
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Transfer-Encoding' => 'base64',
            'X-Mailer' => 'SUP zavody ' . APP_VERSION,
        ];
        $body = rtrim(chunk_split(base64_encode(str_replace("\n", "\r\n", str_replace("\r\n", "\n", $text))), 76, "\r\n"));
        if ($files) {   // multipart/mixed: text + přílohy
            $b = 'sup-' . bin2hex(random_bytes(12));
            $parts = "--$b\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n$body\r\n";
            foreach ($files as $f) {
                $fn = preg_replace('/[^A-Za-z0-9._-]+/', '_', (string)$f['name']) ?: 'priloha';
                $mime = preg_match('~^[\w.+-]+/[\w.+-]+$~', (string)$f['mime']) ? $f['mime'] : 'application/octet-stream';
                $parts .= "--$b\r\nContent-Type: $mime; name=\"$fn\"\r\nContent-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"$fn\"\r\n\r\n"
                    . rtrim(chunk_split(base64_encode((string)$f['data']), 76, "\r\n")) . "\r\n";
            }
            $body = $parts . "--$b--";
            $headers['Content-Type'] = "multipart/mixed; boundary=\"$b\"";
            unset($headers['Content-Transfer-Encoding']);
        }
        $subj = self::hdr($subject);
        if ($c['transport'] === 'smtp') { self::smtp($c, $from, $to, $subj, $headers, $body); return; }
        $h = '';
        foreach ($headers as $k => $v) $h .= "$k: $v\r\n";
        if (!@mail($to, $subj, $body, rtrim($h), '-f' . $from) && !@mail($to, $subj, $body, rtrim($h))) throw new ApiError('VALIDATION', I18n::t('mail.php_fail'));
    }

    private static function hdr(string $s): string { return preg_match('/[^\x20-\x7E]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s; }

    private static function addr(string $email, string $name): string
    {
        $name = trim(str_replace(['"', "\r", "\n"], '', $name));
        return $name === '' ? $email : self::hdr($name) . " <$email>";
    }

    private static function smtp(array $c, string $from, string $to, string $subject, array $headers, string $body): void
    {
        $host = trim($c['host']);
        $port = (int)($c['port'] ?: 587);
        $secure = $c['secure'];
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true]]);
        $fp = @stream_socket_client(($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port, $errno, $errstr, 8, STREAM_CLIENT_CONNECT, $ctx);
        if (!$fp) throw new ApiError('VALIDATION', I18n::t('mail.connect', ['h' => "$host:$port", 'e' => $errstr]));
        stream_set_timeout($fp, 10);
        $read = function () use ($fp): array {
            $data = '';
            while (($line = fgets($fp, 515)) !== false) { $data .= $line; if (strlen($line) < 4 || $line[3] === ' ') break; }
            return [(int)substr($data, 0, 3), trim($data)];
        };
        $cmd = function (string $cm, array $ok) use ($fp, $read): void {
            if ($cm !== '') fwrite($fp, $cm . "\r\n");
            [$code, $msg] = $read();
            if (!in_array($code, $ok, true)) {
                $shown = str_starts_with($cm, 'AUTH') || strlen($cm) > 60 ? (string)strtok($cm, ' ') : $cm;
                if ($code === 535 || $code === 534) throw new ApiError('VALIDATION', I18n::t('mail.auth'));
                throw new ApiError('VALIDATION', I18n::t('mail.refused', ['c' => $shown, 'm' => mb_substr($msg, 0, 200)]));
            }
        };
        $ehlo = preg_replace('/[^A-Za-z0-9.-]/', '', (string)($_SERVER['SERVER_NAME'] ?? 'localhost')) ?: 'localhost';
        try {
            $cmd('', [220]);
            $cmd("EHLO $ehlo", [250]);
            if ($secure === 'tls') {
                $cmd('STARTTLS', [220]);
                if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) throw new ApiError('VALIDATION', I18n::t('mail.tls'));
                $cmd("EHLO $ehlo", [250]);
            }
            if ($c['user'] !== '') {
                $cmd('AUTH LOGIN', [334]);
                $cmd(base64_encode($c['user']), [334]);
                $cmd(base64_encode(self::open($c['pass'])), [235]);
            }
            $cmd("MAIL FROM:<$from>", [250]);
            $cmd("RCPT TO:<$to>", [250, 251]);
            $cmd('DATA', [354]);
            $msg = 'Date: ' . date('r') . "\r\nTo: <$to>\r\nSubject: $subject\r\nMessage-ID: <" . bin2hex(random_bytes(12)) . '@' . $ehlo . ">\r\n";
            foreach ($headers as $k => $v) $msg .= "$k: $v\r\n";
            // tečka na začátku řádku se v DATA zdvojuje (base64 tělo ji nemá, záhlaví ano jen výjimečně)
            $msg .= "\r\n" . $body . "\r\n.";
            $cmd($msg, [250]);
            $cmd('QUIT', [221, 250]);
        } finally {
            fclose($fp);
        }
    }
}
