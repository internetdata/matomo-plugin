<?php

namespace Piwik\Plugins\InternetData;

use Piwik\Cache;
use Piwik\Common;
use Piwik\SettingsPiwik;

/** Looks an address up where the settings say, once for all who ask: the location provider, and the visit's column. */
class Lookup
{
    /** How long an answer of the API is kept, how long a failure, and the rest lookups take after three of those. */
    const KEEP = 86400;
    const KEEP_FAILURE = 60;
    const REST_AFTER = 3;
    const REST = 30;

    /** @var self|null */
    private static $instance;

    /** @var Databases|null */
    private $databases;

    /** @var Client|null */
    private $client;

    /** @var array each address's answer in this request, null being none */
    private $found = [];

    public function __construct(SystemSettings $settings)
    {
        if ($settings->source->getValue() === SystemSettings::DATABASES) {
            $this->databases = new Databases((string) $settings->databases->getValue());
        } elseif ($settings->apiKey->getValue() !== '') {
            $url = \Piwik\Config::getInstance()->InternetData['apiUrl'] ?? Client::URL;
            $this->client = new Client((string) $settings->apiKey->getValue(), $url);
        }
    }

    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self(new SystemSettings());
        }
        return self::$instance;
    }

    /** Whether there is a key, or a folder with one of our databases in it. */
    public function isSetUp(): bool
    {
        return $this->client !== null || ($this->databases !== null && $this->databases->names() !== []);
    }

    /** What is known of a visitor's address, or null: a private one, or one whose lookup failed. */
    public function find(string $ip): ?Record
    {
        if (!array_key_exists($ip, $this->found)) {
            try {
                $this->found[$ip] = $this->ask($ip);
            } catch (Failure $e) {
                Common::printDebug("InternetData: a lookup failed ({$e->kind}): " . $e->getMessage());
                $this->found[$ip] = null;
            }
        }
        return $this->found[$ip];
    }

    /**
     * The same, saying what went wrong.
     *
     * @throws Failure
     */
    public function ask(string $ip): ?Record
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return null;
        }
        if ($this->databases !== null) {
            try {
                return $this->databases->find($ip);
            } catch (\Exception $e) {
                throw new Failure('unreachable', $e->getMessage());
            }
        }
        if ($this->client === null) {
            throw new Failure('key', 'no API key is set');
        }
        $cache = Cache::getLazyCache();
        // Never the address itself, which a cache on disk would keep past what your privacy settings allow.
        $key = 'InternetData.' . hash_hmac('sha256', $ip, SettingsPiwik::getSalt() . $this->client->fingerprint());
        $kept = $cache->fetch($key) ?: $cache->fetch('InternetData.rest');
        if (!is_array($kept)) {
            $kept = $this->askApi($ip);
            $cache->save($key, $kept, isset($kept['failure']) ? self::KEEP_FAILURE : self::KEEP);
        }
        if (isset($kept['failure'])) {
            throw new Failure($kept['failure'][0], $kept['failure'][1]);
        }
        $record = new Record();
        $record->text = $kept['text'];
        $record->flags = $kept['flags'];
        return $record;
    }

    /** An answer or a failure, as the cache keeps it. */
    private function askApi(string $ip): array
    {
        $cache = Cache::getLazyCache();
        try {
            $record = $this->client->find($ip);
            if ($cache->contains('InternetData.failures')) {
                $cache->delete('InternetData.failures');
            }
            return ['text' => array_filter($record->text, 'strlen'), 'flags' => $record->flags];
        } catch (Failure $e) {
            $kept = ['failure' => [$e->kind, $e->getMessage()]];
            if ($e->kind === 'unreachable') {
                $failures = 1 + (int) $cache->fetch('InternetData.failures');
                $cache->save('InternetData.failures', $failures, self::KEEP_FAILURE);
                if ($failures >= self::REST_AFTER) {
                    $cache->save('InternetData.rest', $kept, self::REST);
                }
            }
            return $kept;
        }
    }

    /** @return string[] what the source answers, by ID of a database, or empty for the API */
    public function databases(): array
    {
        return $this->databases === null ? [] : $this->databases->names();
    }
}
