<?php

namespace PaulEmich\AzureServiceBus\Auth;

/**
 * Generates Azure Service Bus "SharedAccessSignature" authorization tokens.
 *
 * @see https://learn.microsoft.com/azure/service-bus-messaging/service-bus-sas
 */
readonly class SasTokenGenerator
{
    public function __construct(
        protected string $keyName,
        protected string $key,
        protected int $tokenTtl = 3600,
    ) {}

    /**
     * Build a SAS token authorizing requests against the given resource URI.
     *
     * The resource URI must be a prefix of the request URI (query string excluded).
     *
     * @param  string  $resourceUri  The fully-qualified entity/resource URI.
     * @param  int|null  $expiresAt  Unix expiry timestamp; defaults to now + token TTL.
     */
    public function generate(string $resourceUri, ?int $expiresAt = null): string
    {
        $encodedUri = strtolower(rawurlencode(strtolower($resourceUri)));
        $expiry = $expiresAt ?? (time() + $this->tokenTtl);

        $signature = base64_encode(
            hash_hmac('sha256', $encodedUri."\n".$expiry, $this->key, true)
        );

        return sprintf(
            'SharedAccessSignature sr=%s&sig=%s&se=%d&skn=%s',
            $encodedUri,
            rawurlencode($signature),
            $expiry,
            rawurlencode($this->keyName),
        );
    }
}
