<?php

namespace LinnoSDK\Telemetry\Drivers;

use LinnoSDK\Telemetry\Helpers\Utils;
use PostHog\PostHog;

class PostHogDriver implements DriverInterface
{
    protected $host;
    protected $apiKey;
    protected $lastError;

    public function __construct(string $host)
    {
        $this->host = $host;
    }

    public function send(string $event, array $properties): bool
    {
        try {
            PostHog::init($this->apiKey, ['host' => $this->host]);

            $identify = $properties['__identify'] ?? [];
            unset($properties['__identify']);

            $distinctId = !empty($properties['unique_id']) && is_string($properties['unique_id'])
                ? $properties['unique_id']
                : Utils::getSiteProfileId();

            PostHog::capture([
                'distinctId' => $distinctId,
                'event' => $event,
                'properties' => $properties,
                '$set' => $identify,
            ]);

            PostHog::flush();

            return true;
        } catch (\Exception $e) {
            $this->lastError = $e->getMessage();
            return false;
        }
    }

    public function setApiKey(string $apiKey): void
    {
        $this->apiKey = $apiKey;
    }

    public function getLastError(): ?string
    {
        return $this->lastError;
    }
}
