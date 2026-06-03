<?php

namespace PaulEmich\AzureServiceBus\Auth;

use PaulEmich\AzureServiceBus\Exceptions\ServiceBusException;

/**
 * Parses an Azure Service Bus connection string into its components.
 *
 * Example:
 *   Endpoint=sb://my-ns.servicebus.windows.net/;SharedAccessKeyName=RootManageSharedAccessKey;SharedAccessKey=abc123==
 */
readonly class ConnectionString
{
    public function __construct(
        public string $namespace,
        public string $endpoint,
        public string $sharedAccessKeyName,
        public string $sharedAccessKey,
        public ?string $entityPath = null,
    ) {}

    public static function parse(string $connectionString): self
    {
        $parts = [];

        foreach (explode(';', trim($connectionString)) as $segment) {
            if (trim($segment) === '') {
                continue;
            }

            [$key, $value] = array_pad(explode('=', $segment, 2), 2, '');
            $parts[strtolower(trim($key))] = trim($value);
        }

        $endpoint = $parts['endpoint'] ?? null;
        $keyName = $parts['sharedaccesskeyname'] ?? null;
        $key = $parts['sharedaccesskey'] ?? null;

        if ($endpoint === null || $keyName === null || $key === null || $endpoint === '' || $keyName === '' || $key === '') {
            throw new ServiceBusException(
                'Invalid Azure Service Bus connection string: missing Endpoint, SharedAccessKeyName or SharedAccessKey.'
            );
        }

        $host = preg_replace('#^sb://#i', '', rtrim($endpoint, '/'));

        return new self(
            namespace: explode('.', $host)[0],
            endpoint: 'https://'.$host,
            sharedAccessKeyName: $keyName,
            sharedAccessKey: $key,
            entityPath: $parts['entitypath'] ?? null,
        );
    }
}
