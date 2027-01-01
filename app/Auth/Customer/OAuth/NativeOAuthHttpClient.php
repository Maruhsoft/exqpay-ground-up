<?php
declare(strict_types=1);
namespace Exqpay\Auth\Customer\OAuth;
use RuntimeException;
final class NativeOAuthHttpClient implements OAuthHttpClient
{
    private const HOSTS = ['oauth2.googleapis.com', 'www.googleapis.com'];
    public function postForm(string $url, array $form, array $headers = []): array
    {
        return $this->request($url, 'POST', http_build_query($form, '', '&', PHP_QUERY_RFC3986), $headers + ['Content-Type' => 'application/x-www-form-urlencoded']);
    }
    public function getJson(string $url, array $headers = []): array { return $this->request($url, 'GET', null, $headers); }
    private function request(string $url, string $method, ?string $body, array $headers): array
    {
        $p = parse_url($url);
        if (!is_array($p) || ($p['scheme'] ?? '') !== 'https' || !in_array(strtolower((string)($p['host'] ?? '')), self::HOSTS, true) || isset($p['user']) || isset($p['pass']) || isset($p['port'])) throw new RuntimeException('OAuth HTTP destination is not allowed.');
        if (!function_exists('curl_init')) throw new RuntimeException('The PHP cURL extension is required for OAuth.');
        $ch = curl_init($url); if ($ch === false) throw new RuntimeException('Unable to initialize OAuth HTTP request.');
        $response = '';
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => array_map(static fn($k,$v) => $k . ': ' . $v, array_keys($headers), array_values($headers)),
            CURLOPT_RETURNTRANSFER => false, CURLOPT_FOLLOWLOCATION => false, CURLOPT_MAXREDIRS => 0,
            CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 12, CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_WRITEFUNCTION => static function($curl, string $chunk) use (&$response): int {
                if (strlen($response) + strlen($chunk) > 1048576) return 0;
                $response .= $chunk; return strlen($chunk);
            },
        ]);
        $ok = curl_exec($ch); $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $error = curl_error($ch); curl_close($ch);
        if ($ok === false || $status < 200 || $status >= 300) throw new RuntimeException('OAuth provider request failed' . ($error !== '' ? ': ' . $error : '.'));
        try { $data = json_decode($response, true, 32, JSON_THROW_ON_ERROR); } catch (\JsonException) { throw new RuntimeException('OAuth provider returned invalid JSON.'); }
        if (!is_array($data)) throw new RuntimeException('OAuth provider returned an invalid response.');
        return $data;
    }
}
