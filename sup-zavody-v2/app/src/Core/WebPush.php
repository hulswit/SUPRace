<?php
declare(strict_types=1);

namespace Sup\Core;

/**
 * Web Push bez knihoven (převzato z 0.21 WebPush): klíče VAPID (ECDSA P-256, RFC 8292), šifrování obsahu aes128gcm (RFC 8291 + RFC 8188),
 * odeslání přes cURL (paralelně), jinak přes HTTP stream. Obsah vidí jen prohlížeč příjemce – push služba (Google, Mozilla, Apple, Microsoft)
 * jen zašifrovaná data. Zařízení smí posílat jen na známé push služby (https), aby adresa ze zařízení nešla zneužít k požadavkům jinam.
 * Soukromý klíč VAPID je v nastavení zašifrovaný (sodium, klíč odvozený z tajného klíče instalace).
 */
final class WebPush
{
    private const SPKI = '3059301306072a8648ce3d020106082a8648ce3d030107034200';
    /** Povolené push služby (přípona hostitele). */
    private const HOSTS = ['fcm.googleapis.com', 'android.googleapis.com', 'push.services.mozilla.com', 'push.apple.com', 'notify.windows.com'];

    public static function b64u(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    public static function unb64u(string $s): string
    {
        $r = base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4), true);
        return $r === false ? '' : $r;
    }

    public static function supported(): bool
    {
        return function_exists('openssl_pkey_derive') && function_exists('openssl_pkey_new') && in_array('aes-128-gcm', openssl_get_cipher_methods(), true);
    }

    private static function key(): string { return hash('sha256', 'vapid:' . Config::secret(), true); }

    /** Klíče VAPID instalace (vytvoří se při prvním použití): ['public' => base64url nekomprimovaného bodu, 'pem' => soukromý klíč]. */
    public static function vapid(): array
    {
        $v = (array)Config::get('vapid', []);
        $pem = '';
        if (!empty($v['private']) && str_starts_with((string)$v['private'], 'v1:')) {
            $raw = base64_decode(substr((string)$v['private'], 3), true) ?: '';
            $n = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
            if (strlen($raw) > $n) $pem = (string)(sodium_crypto_secretbox_open(substr($raw, $n), substr($raw, 0, $n), self::key()) ?: '');
        }
        if ($pem === '' || empty($v['public'])) {
            $k = self::newKey();
            openssl_pkey_export($k, $pem);
            $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            $v = ['public' => self::b64u(self::rawPub($k)), 'private' => 'v1:' . base64_encode($nonce . sodium_crypto_secretbox($pem, $nonce, self::key()))];
            Config::set('vapid', $v);
        }
        return ['public' => (string)$v['public'], 'pem' => $pem];
    }

    public static function newKey(): \OpenSSLAsymmetricKey
    {
        $k = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        if (!$k) throw new \RuntimeException('Nelze vytvořit klíč EC (OpenSSL).');
        return $k;
    }

    /** Veřejný klíč jako nekomprimovaný bod (65 bajtů). */
    public static function rawPub(\OpenSSLAsymmetricKey $k): string
    {
        $d = openssl_pkey_get_details($k)['ec'];
        return "\x04" . str_pad($d['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['y'], 32, "\0", STR_PAD_LEFT);
    }

    public static function pubFromRaw(string $raw): \OpenSSLAsymmetricKey
    {
        if (strlen($raw) !== 65 || $raw[0] !== "\x04") throw new \InvalidArgumentException('Neplatný veřejný klíč zařízení.');
        $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(hex2bin(self::SPKI) . $raw), 64, "\n") . "-----END PUBLIC KEY-----\n";
        $k = openssl_pkey_get_public($pem);
        if (!$k) throw new \InvalidArgumentException('Neplatný veřejný klíč zařízení.');
        return $k;
    }

    private static function hkdf(string $salt, string $ikm, string $info, int $len): string
    {
        $prk = hash_hmac('sha256', $ikm, $salt, true);
        return substr(hash_hmac('sha256', $info . "\x01", $prk, true), 0, $len);
    }

    /**
     * Zašifruje obsah pro zařízení (RFC 8291, jeden záznam aes128gcm). $salt a $as (klíč odesílatele) jen pro testy.
     * @return string tělo požadavku: hlavička (sůl, velikost záznamu, klíč odesílatele) + šifrovaný text se značkou
     */
    public static function encrypt(string $payload, string $p256dh, string $auth, ?string $salt = null, ?\OpenSSLAsymmetricKey $as = null): string
    {
        $uaPub = self::unb64u($p256dh);
        $secret = self::unb64u($auth);
        if (strlen($secret) !== 16) throw new \InvalidArgumentException('Neplatný klíč auth zařízení.');
        if (strlen($payload) > 3800) throw new \InvalidArgumentException('Obsah upozornění je příliš dlouhý.');
        $as ??= self::newKey();
        $asPub = self::rawPub($as);
        $ecdh = openssl_pkey_derive(self::pubFromRaw($uaPub), $as, 32);
        if ($ecdh === false) throw new \RuntimeException('Výpočet ECDH se nezdařil.');
        $ikm = self::hkdf($secret, $ecdh, "WebPush: info\0" . $uaPub . $asPub, 32);
        $salt ??= random_bytes(16);
        $cek = self::hkdf($salt, $ikm, "Content-Encoding: aes128gcm\0", 16);
        $nonce = self::hkdf($salt, $ikm, "Content-Encoding: nonce\0", 12);
        $tag = '';
        $ct = openssl_encrypt($payload . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
        if ($ct === false) throw new \RuntimeException('Šifrování se nezdařilo.');
        return $salt . pack('N', 4096) . chr(65) . $asPub . $ct . $tag;
    }

    /** Dešifrování na straně zařízení – jen pro testy (ověření, že prohlížeč obsah přečte). */
    public static function decrypt(string $body, \OpenSSLAsymmetricKey $ua, string $auth): string
    {
        $salt = substr($body, 0, 16);
        $idlen = ord($body[20]);
        $asPub = substr($body, 21, $idlen);
        $rest = substr($body, 21 + $idlen);
        $uaPub = self::rawPub($ua);
        $ecdh = openssl_pkey_derive(self::pubFromRaw($asPub), $ua, 32);
        $ikm = self::hkdf(self::unb64u($auth), $ecdh, "WebPush: info\0" . $uaPub . $asPub, 32);
        $cek = self::hkdf($salt, $ikm, "Content-Encoding: aes128gcm\0", 16);
        $nonce = self::hkdf($salt, $ikm, "Content-Encoding: nonce\0", 12);
        $pt = openssl_decrypt(substr($rest, 0, -16), 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, substr($rest, -16));
        if ($pt === false) throw new \RuntimeException('Dešifrování se nezdařilo.');
        $pt = rtrim($pt, "\0");   // za obsahem je oddělovač 0x02 a případná výplň nulami
        return substr($pt, 0, -1);
    }

    /** Podpis VAPID (JWT ES256) pro push službu. */
    public static function jwt(string $aud, string $sub, ?string $pem = null): string
    {
        $pem ??= self::vapid()['pem'];
        $h = self::b64u(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
        $c = self::b64u(json_encode(['aud' => $aud, 'exp' => time() + 12 * 3600, 'sub' => $sub], JSON_UNESCAPED_SLASHES));
        $der = '';
        if (!openssl_sign("$h.$c", $der, $pem, OPENSSL_ALGO_SHA256)) throw new \RuntimeException('Podpis VAPID se nezdařil.');
        return "$h.$c." . self::b64u(self::derToRaw($der));
    }

    /** ECDSA podpis DER (SEQUENCE r, s) → r ‖ s po 32 bajtech. */
    public static function derToRaw(string $der): string
    {
        $o = 2 + (ord($der[1]) & 0x80 ? (ord($der[1]) & 0x7f) : 0);
        $out = '';
        for ($i = 0; $i < 2; $i++) {
            $len = ord($der[$o + 1]);
            $v = ltrim(substr($der, $o + 2, $len), "\0");
            $out .= str_pad($v, 32, "\0", STR_PAD_LEFT);
            $o += 2 + $len;
        }
        return $out;
    }

    /** Je adresa zařízení na známé push službě? (testy: SUP_PUSH_TEST = host:port povolí i http) */
    public static function endpointOk(string $url): bool
    {
        $p = parse_url($url);
        if (!$p || empty($p['host'])) return false;
        $test = (string)getenv('SUP_PUSH_TEST');
        if ($test !== '' && ($p['host'] . ':' . ($p['port'] ?? '')) === $test) return true;
        if (($p['scheme'] ?? '') !== 'https' || isset($p['user'])) return false;
        $h = strtolower($p['host']);
        foreach (self::HOSTS as $ok) if ($h === $ok || str_ends_with($h, '.' . $ok)) return true;
        return false;
    }

    /**
     * Odešle upozornění. $items: [klíč => ['endpoint', 'p256dh', 'auth', 'payload' (JSON), 'ttl', 'urgency', 'topic'?]].
     * @return array<string|int, array{status: int, error: string}> status 201 = doručeno push službě, 404/410 = zařízení už neexistuje
     */
    public static function send(array $items, string $contact): array
    {
        $v = self::vapid();
        $sub = 'mailto:' . ($contact !== '' ? $contact : 'noreply@example.com');
        $reqs = [];
        $out = [];
        foreach ($items as $k => $it) {
            if (!self::endpointOk($it['endpoint'])) { $out[$k] = ['status' => 0, 'error' => 'nepovolená push služba']; continue; }
            try {
                $p = parse_url($it['endpoint']);
                $aud = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
                $body = self::encrypt((string)$it['payload'], $it['p256dh'], $it['auth']);
                $hdr = ['Content-Type: application/octet-stream', 'Content-Encoding: aes128gcm', 'TTL: ' . (int)($it['ttl'] ?? 86400),
                    'Urgency: ' . ($it['urgency'] ?? 'normal'), 'Authorization: vapid t=' . self::jwt($aud, $sub, $v['pem']) . ', k=' . $v['public']];
                if (!empty($it['topic'])) $hdr[] = 'Topic: ' . substr((string)preg_replace('/[^A-Za-z0-9_-]/', '', (string)$it['topic']), 0, 32);
                $reqs[$k] = [$it['endpoint'], $hdr, $body];
            } catch (\Throwable $e) {
                $out[$k] = ['status' => 0, 'error' => mb_substr($e->getMessage(), 0, 200)];
            }
        }
        if (!$reqs) return $out;
        if (function_exists('curl_multi_init')) {
            $mh = curl_multi_init();
            $hs = [];
            foreach ($reqs as $k => [$url, $hdr, $body]) {
                $ch = curl_init($url);
                curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $hdr, CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_FOLLOWLOCATION => false]);
                curl_multi_add_handle($mh, $ch);
                $hs[$k] = $ch;
            }
            do { $st = curl_multi_exec($mh, $run); if ($run) curl_multi_select($mh, 1.0); } while ($run && $st === CURLM_OK);
            foreach ($hs as $k => $ch) {
                $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
                $out[$k] = ['status' => $code, 'error' => $code >= 200 && $code < 300 ? '' : mb_substr(trim(curl_error($ch) . ' ' . (string)curl_multi_getcontent($ch)), 0, 200)];
                curl_multi_remove_handle($mh, $ch);
            }
            curl_multi_close($mh);
            return $out;
        }
        foreach ($reqs as $k => [$url, $hdr, $body]) {
            $ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => implode("\r\n", $hdr), 'content' => $body, 'ignore_errors' => true, 'timeout' => 15, 'follow_location' => 0]]);
            $res = @file_get_contents($url, false, $ctx);
            $code = 0;
            foreach ($http_response_header ?? [] as $h) if (preg_match('~^HTTP/\S+ (\d+)~', $h, $m)) $code = (int)$m[1];
            $out[$k] = ['status' => $code, 'error' => $code >= 200 && $code < 300 ? '' : mb_substr((string)$res, 0, 200)];
        }
        return $out;
    }
}
