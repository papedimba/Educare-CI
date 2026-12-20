<?php
declare(strict_types=1);

namespace App\Services\WhatsApp;

/** WhatsApp Business Cloud API (Meta). Le jeton n'apparaît dans aucun message d'erreur ni journal. */
final class CloudApiTransport implements WhatsAppTransport
{
    /** @var callable(string,list<string>,string):array{0:int,1:string} */
    private $http;

    /** @param (callable(string,list<string>,string):array{0:int,1:string})|null $http (url, en-têtes, corps JSON) → [statut HTTP, corps] ; injectable pour les tests */
    public function __construct(private readonly string $phoneNumberId, private readonly string $token, private readonly string $version = 'v21.0', ?callable $http = null)
    {
        $this->http = $http ?? self::curl(...);
    }

    public function sendTemplate(string $toDigits, string $template, string $language, array $bodyParams = [], bool $otpButton = false): string
    {
        if ($this->phoneNumberId === '' || $this->token === '') {
            throw new WhatsAppException('Prestataire non configuré.', true);
        }
        $components = [];
        if ($bodyParams !== []) {
            $components[] = ['type' => 'body', 'parameters' => array_map(static fn (string $t): array => ['type' => 'text', 'text' => $t], $bodyParams)];
        }
        if ($otpButton && $bodyParams !== []) {
            $components[] = ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => $bodyParams[0]]]];
        }
        $payload = ['messaging_product' => 'whatsapp', 'to' => $toDigits, 'type' => 'template', 'template' => ['name' => $template, 'language' => ['code' => $language]] + ($components === [] ? [] : ['components' => $components])];
        [$status, $body] = ($this->http)(
            'https://graph.facebook.com/' . rawurlencode($this->version) . '/' . rawurlencode($this->phoneNumberId) . '/messages',
            ['Authorization: Bearer ' . $this->token, 'Content-Type: application/json'],
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
        );
        $data = json_decode($body, true);
        if ($status >= 200 && $status < 300 && is_array($data) && isset($data['messages'][0]['id']) && is_string($data['messages'][0]['id'])) {
            return $data['messages'][0]['id'];
        }
        $code = is_array($data) && isset($data['error']['code']) ? (string) (int) $data['error']['code'] : '';
        $transient = $status === 0 || $status === 429 || $status >= 500;
        throw new WhatsAppException('Prestataire : HTTP ' . $status . ($code !== '' ? ' (code ' . $code . ')' : ''), !$transient);
    }

    /** @return array{0:int,1:string} */
    private static function curl(string $url, array $headers, string $body): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS]);
        $out = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        return [$out === false ? 0 : $status, $out === false ? '' : (string) $out];
    }
}
