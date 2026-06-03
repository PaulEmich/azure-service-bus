<?php

namespace PaulEmich\AzureServiceBus;

/**
 * An immutable representation of a message received under a peek-lock.
 *
 * @see https://learn.microsoft.com/rest/api/servicebus/peek-lock-message-non-destructive-read
 */
readonly class ReceivedMessage
{
    /**
     * @param  string  $body  The raw message body.
     * @param  array<string, mixed>  $brokerProperties  Decoded BrokerProperties header.
     * @param  string|null  $lockLocation  Absolute URI of the lock, used to complete/abandon.
     * @param  array<string, string>  $properties  Custom application properties (HTTP headers).
     */
    public function __construct(
        public string $body,
        public array $brokerProperties = [],
        public ?string $lockLocation = null,
        public array $properties = [],
    ) {}

    public function messageId(): ?string
    {
        return $this->brokerProperties['MessageId'] ?? null;
    }

    public function lockToken(): ?string
    {
        return $this->brokerProperties['LockToken'] ?? null;
    }

    public function sequenceNumber(): ?int
    {
        return isset($this->brokerProperties['SequenceNumber'])
            ? (int) $this->brokerProperties['SequenceNumber']
            : null;
    }

    /**
     * The number of times this message has been delivered. Service Bus
     * increments this each time the message is received or abandoned.
     */
    public function deliveryCount(): int
    {
        return (int) ($this->brokerProperties['DeliveryCount'] ?? 1);
    }

    /**
     * Read a custom application property by (case-insensitive) name.
     */
    public function property(string $name, mixed $default = null): mixed
    {
        foreach ($this->properties as $key => $value) {
            if (strcasecmp($key, $name) === 0) {
                return $value;
            }
        }

        return $default;
    }
}
