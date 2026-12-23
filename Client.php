<?php

namespace Piwik\Plugins\InternetData;

use Piwik\Http;

/** The InternetData API, by Matomo's own HTTP client, which knows your server's proxy. */
class Client
{
    const USER_AGENT = 'internetdata-matomo/1.0.0';
    const URL = 'https://api.internetdata.io';
    /** How long a visit's first request may wait, in seconds, which no one sees: Matomo tracks in the background. */
    const TIMEOUT = 3;

    /** @var string */
    private $apiKey;

    /** @var string */
    private $url;

    public function __construct(string $apiKey, string $url = self::URL)
    {
        $this->apiKey = $apiKey;
        $this->url = rtrim($url, '/');
    }

    /** Tells keys apart, whose plans can answer differently, without being one. */
    public function fingerprint(): string
    {
        return hash('sha256', $this->url . ' ' . $this->apiKey);
    }

    /** @throws Failure */
    public function find(string $ip): Record
    {
        $answer = $this->ask($ip);
        $record = new Record();
        foreach (['country', 'region_code', 'region', 'city', 'postal_code', 'latitude', 'longitude'] as $field) {
            $record->text[$field] = (string) ($answer['location'][$field] ?? '');
        }
        $record->text['as_name'] = (string) ($answer['asn']['name'] ?? '');
        $record->text['company'] = (string) ($answer['company']['name'] ?? '');
        foreach (array_merge(['vpn', 'tor', 'relay', 'hosting'], Record::PROXIES) as $signal) {
            if (is_bool($answer['is_' . $signal] ?? null)) {
                $record->flags[$signal] = $answer['is_' . $signal];
            }
        }
        return $record;
    }

    /** @throws Failure */
    private function ask(string $ip): array
    {
        // Matomo's client passes on the Via header of whoever it is serving, and that is the visitor's here.
        $via = $_SERVER['HTTP_VIA'] ?? null;
        unset($_SERVER['HTTP_VIA']);
        try {
            $reply = Http::sendHttpRequestBy(
                Http::getTransportMethod(),
                $this->url . '/' . rawurlencode($ip),
                self::TIMEOUT,
                self::USER_AGENT,
                null,
                null,
                0,
                false,
                false,
                false,
                true,
                'GET',
                null,
                null,
                null,
                ['Authorization: Bearer ' . $this->apiKey, 'Accept: application/json']
            );
        } catch (\Exception $e) {
            throw new Failure('unreachable', $e->getMessage());
        } finally {
            if ($via !== null) {
                $_SERVER['HTTP_VIA'] = $via;
            }
        }
        $status = (int) ($reply['status'] ?? 0);
        $answer = json_decode((string) ($reply['data'] ?? ''), true);
        if ($status === 200 && is_array($answer) && isset($answer['ip'], $answer['location'])) {
            return $answer;
        }
        $headers = array_change_key_case((array) ($reply['headers'] ?? []), CASE_LOWER);
        if ($status === 429 && !isset($headers['retry-after'])) {
            throw new Failure('quota', "your organization's quota is used up");
        }
        if ($status === 401) {
            throw new Failure('key', "the API doesn't know this key");
        }
        $said = (string) ($answer['error'] ?? '') ?: 'the API answered ' . $status;
        throw new Failure($status >= 500 || $status === 200 ? 'unreachable' : 'refused', $said);
    }
}
