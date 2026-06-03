<?php

namespace PaulEmich\AzureServiceBus;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\RequestOptions;
use PaulEmich\AzureServiceBus\Auth\ConnectionString;
use PaulEmich\AzureServiceBus\Auth\SasTokenGenerator;
use PaulEmich\AzureServiceBus\Exceptions\ServiceBusException;
use Psr\Http\Message\ResponseInterface;

/**
 * A thin client over the Azure Service Bus REST API.
 *
 * Supports sending (incl. scheduled delivery), peek-lock receive, completing
 * and abandoning locked messages, destructive receive, purging, and reading
 * message counts. Authentication uses SAS tokens regenerated per request.
 */
class ServiceBusClient
{
    /**
     * Response headers that are never treated as custom application properties.
     *
     * @var array<int, string>
     */
    private const RESERVED_HEADERS = [
        'content-type', 'content-length', 'location', 'brokerproperties',
        'date', 'server', 'transfer-encoding', 'connection', 'cache-control',
        'etag', 'last-modified', 'strict-transport-security', 'retry-after',
    ];

    protected string $endpoint;

    public function __construct(
        string $endpoint,
        protected SasTokenGenerator $tokenGenerator,
        protected ClientInterface $http,
    ) {
        $this->endpoint = rtrim($endpoint, '/');
    }

    /**
     * Build a client with a default Guzzle HTTP client.
     *
     * @param  array<string, mixed>  $httpOptions  Extra Guzzle config (merged over defaults).
     */
    public static function make(string $endpoint, SasTokenGenerator $tokenGenerator, array $httpOptions = []): self
    {
        return new self(
            $endpoint,
            $tokenGenerator,
            new Client(array_merge(['timeout' => 60, 'connect_timeout' => 10], $httpOptions)),
        );
    }

    /**
     * Build a client directly from a Service Bus connection string.
     *
     * @param  array<string, mixed>  $httpOptions
     */
    public static function fromConnectionString(string $connectionString, int $tokenTtl = 3600, array $httpOptions = []): self
    {
        $parsed = ConnectionString::parse($connectionString);

        return self::make(
            $parsed->endpoint,
            new SasTokenGenerator($parsed->sharedAccessKeyName, $parsed->sharedAccessKey, $tokenTtl),
            $httpOptions,
        );
    }

    /**
     * Send a message to the given queue.
     *
     * @param  array<string, mixed>  $brokerProperties  e.g. MessageId, ScheduledEnqueueTimeUtc, TimeToLive.
     * @param  array<string, mixed>  $properties  Custom application properties.
     * @return string|null The MessageId, when one was supplied in $brokerProperties.
     */
    public function send(string $queue, string $body, array $brokerProperties = [], array $properties = []): ?string
    {
        $uri = $this->entityUri($queue).'/messages';

        $headers = $this->authHeaders($this->entityUri($queue));
        $headers['Content-Type'] = 'application/atom+xml;type=entry;charset=utf-8';

        if ($brokerProperties !== []) {
            $headers['BrokerProperties'] = json_encode($brokerProperties);
        }

        foreach ($properties as $name => $value) {
            $headers[$name] = $this->formatProperty($value);
        }

        $this->request('POST', $uri, [
            RequestOptions::HEADERS => $headers,
            RequestOptions::BODY => $body,
        ]);

        return $brokerProperties['MessageId'] ?? null;
    }

    /**
     * Atomically retrieve and lock the next message (peek-lock).
     *
     * @param  int  $waitSeconds  Server-side long-poll duration.
     * @return ReceivedMessage|null Null when no message is available.
     */
    public function receive(string $queue, int $waitSeconds = 30): ?ReceivedMessage
    {
        $resource = $this->entityUri($queue);

        $response = $this->request('POST', $resource.'/messages/head?timeout='.$waitSeconds, [
            RequestOptions::HEADERS => $this->authHeaders($resource),
        ]);

        return $this->toReceivedMessage($response);
    }

    /**
     * Destructively read the next message (receive-and-delete). Used for purging.
     *
     * @return ReceivedMessage|null Null when no message is available.
     */
    public function receiveAndDelete(string $queue, int $waitSeconds = 0): ?ReceivedMessage
    {
        $resource = $this->entityUri($queue);

        $response = $this->request('DELETE', $resource.'/messages/head?timeout='.$waitSeconds, [
            RequestOptions::HEADERS => $this->authHeaders($resource),
        ]);

        return $this->toReceivedMessage($response);
    }

    /**
     * Complete (delete) a locked message, removing it from the queue.
     */
    public function complete(ReceivedMessage $message): void
    {
        $location = $this->requireLock($message);

        $this->request('DELETE', $location, [
            RequestOptions::HEADERS => $this->authHeaders($location),
        ]);
    }

    /**
     * Abandon (unlock) a locked message, making it immediately available again
     * and incrementing its delivery count.
     */
    public function abandon(ReceivedMessage $message): void
    {
        $location = $this->requireLock($message);

        $this->request('PUT', $location, [
            RequestOptions::HEADERS => $this->authHeaders($location),
        ]);
    }

    /**
     * Read the message counts for a queue.
     *
     * @return array{active: int, scheduled: int, deadLetter: int, total: int}
     */
    public function countMessages(string $queue): array
    {
        $uri = $this->entityUri($queue);

        $response = $this->request('GET', $uri, [
            RequestOptions::HEADERS => $this->authHeaders($uri),
        ]);

        return $this->parseCountDetails((string) $response->getBody());
    }

    public function endpoint(): string
    {
        return $this->endpoint;
    }

    protected function entityUri(string $queue): string
    {
        return $this->endpoint.'/'.ltrim($queue, '/');
    }

    /**
     * @return array<string, string>
     */
    protected function authHeaders(string $resourceUri): array
    {
        return ['Authorization' => $this->tokenGenerator->generate($resourceUri)];
    }

    protected function requireLock(ReceivedMessage $message): string
    {
        if ($message->lockLocation === null) {
            throw new ServiceBusException('The message has no lock location; it was not received under a peek-lock.');
        }

        return $message->lockLocation;
    }

    /**
     * @param  array<string, mixed>  $options
     */
    protected function request(string $method, string $uri, array $options = []): ResponseInterface
    {
        try {
            return $this->http->request($method, $uri, $options);
        } catch (GuzzleException $e) {
            throw new ServiceBusException(
                sprintf('Azure Service Bus request [%s %s] failed: %s', $method, $uri, $e->getMessage()),
                (int) $e->getCode(),
                $e,
            );
        }
    }

    protected function toReceivedMessage(ResponseInterface $response): ?ReceivedMessage
    {
        // 204 No Content => no message available within the long-poll window.
        if ($response->getStatusCode() === 204) {
            return null;
        }

        $brokerProperties = json_decode($response->getHeaderLine('BrokerProperties') ?: '{}', true);

        return new ReceivedMessage(
            body: (string) $response->getBody(),
            brokerProperties: is_array($brokerProperties) ? $brokerProperties : [],
            lockLocation: $response->getHeaderLine('Location') ?: null,
            properties: $this->extractProperties($response),
        );
    }

    /**
     * Collect custom application properties from non-reserved response headers.
     *
     * @return array<string, mixed>
     */
    protected function extractProperties(ResponseInterface $response): array
    {
        $properties = [];

        foreach ($response->getHeaders() as $name => $values) {
            $lower = strtolower($name);

            if (in_array($lower, self::RESERVED_HEADERS, true) || str_starts_with($lower, 'x-ms')) {
                continue;
            }

            $properties[$name] = $this->parseProperty($response->getHeaderLine($name));
        }

        return $properties;
    }

    protected function formatProperty(mixed $value): string
    {
        return json_encode($value);
    }

    protected function parseProperty(string $raw): mixed
    {
        $decoded = json_decode($raw, true);

        return json_last_error() === JSON_ERROR_NONE ? $decoded : $raw;
    }

    /**
     * @return array{active: int, scheduled: int, deadLetter: int, total: int}
     */
    protected function parseCountDetails(string $xml): array
    {
        $read = static function (string $element) use ($xml): int {
            if (preg_match('/<(?:\w+:)?'.$element.'>(\d+)<\/(?:\w+:)?'.$element.'>/', $xml, $matches)) {
                return (int) $matches[1];
            }

            return 0;
        };

        return [
            'active' => $read('ActiveMessageCount'),
            'scheduled' => $read('ScheduledMessageCount'),
            'deadLetter' => $read('DeadLetterMessageCount'),
            'total' => $read('MessageCount'),
        ];
    }
}
