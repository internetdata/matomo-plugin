<?php

namespace Piwik\Plugins\InternetData;

use Matomo\Network\IP;
use Matomo\Network\IPv6;
use Piwik\Common;
use Piwik\SettingsPiwik;

/** Looks an address up where the settings say, once for all who ask: the location provider, and the visit's column. */
class Lookup
{
    /** How long an answer of the API is kept, in seconds, and how long a failure. */
    const KEEP = 86400;
    const KEEP_FAILURE = 30;
    /** After so many failures in a row, lookups rest for as long as a failure is kept. */
    const REST_AFTER = 3;
    /** The longest rest the API can ask for. */
    const REST_MOST = 3600;

    /** @var self|null */
    private static $instance;

    /** @var Databases|null */
    private $databases;

    /** @var Client|null */
    private $client;

    /** @var string the address asked about last, which a visit's location and its connection type both ask for */
    private $asked = '';

    /** @var Record|Failure|null what came of it */
    private $found;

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

    /** @return string[] the databases answers come from, by ID, or empty for the API */
    public function databases(): array
    {
        return $this->databases === null ? [] : $this->databases->names();
    }

    /**
     * What is known of an address, or null for one no one has: a private one, say.
     *
     * @throws Failure
     */
    public function ask(string $ip): ?Record
    {
        $address = IP::fromStringIP($ip);
        // A server that listens on IPv6 alone has its IPv4 visitors as ::ffff:192.0.2.1.
        $ip = $address instanceof IPv6 && $address->isMappedIPv4() ? $address->toIPv4String() : $address->toString();
        if ($ip !== $this->asked) {
            $this->found = $this->find($ip);
            $this->asked = $ip;
        }
        if ($this->found instanceof Failure) {
            throw $this->found;
        }
        return $this->found;
    }

    /** @return Record|Failure|null */
    private function find(string $ip)
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return null;
        }
        if ($this->databases !== null) {
            return $this->databases->find($ip);
        }
        if ($this->client === null) {
            return new Failure('no API key is set');
        }
        // Never the address itself, which would be kept past what your privacy settings allow.
        $address = hash_hmac('sha256', $ip, SettingsPiwik::getSalt() . $this->client->fingerprint());
        $kept = Answers::of($address) ?? $this->rest();
        if ($kept === null) {
            $kept = $this->askApi($ip);
            Answers::add($address, $kept, isset($kept['failure']) ? self::KEEP_FAILURE : self::KEEP);
        }
        if (isset($kept['failure'])) {
            Common::printDebug('InternetData: a lookup failed: ' . $kept['failure']);
            return new Failure($kept['failure']);
        }
        $record = new Record();
        $record->text = $kept['text'];
        $record->flags = $kept['flags'];
        return $record;
    }

    /** The newest failure, while no more are asked after it: the API said when, or as many as REST_AFTER failed. */
    private function rest(): ?array
    {
        $newest = Answers::newest(self::REST_AFTER);
        $failures = array_filter($newest, function (array $kept): bool {
            // A key that was put right owes nothing to the one before.
            return isset($kept['failure']) && $kept['client'] === $this->client->fingerprint();
        });
        $last = $failures[0] ?? null;
        $rests = $last !== null && ($last['asked'] || count($failures) === self::REST_AFTER);
        return $rests && $last['until'] > time() ? $last : null;
    }

    /** An answer or a failure, as it is kept. */
    private function askApi(string $ip): array
    {
        try {
            $record = $this->client->find($ip);
        } catch (Failure $e) {
            return [
                'failure' => $e->getMessage(),
                'client' => $this->client->fingerprint(),
                'asked' => $e->retryAfter > 0,
                'until' => time() + ($e->retryAfter > 0 ? min($e->retryAfter, self::REST_MOST) : self::KEEP_FAILURE),
            ];
        }
        return ['text' => array_filter($record->text, 'strlen'), 'flags' => $record->flags];
    }
}
