<?php

use PaulEmich\AzureServiceBus\Auth\ConnectionString;
use PaulEmich\AzureServiceBus\Exceptions\ServiceBusException;

it('parses a full connection string', function () {
    $parsed = ConnectionString::parse(
        'Endpoint=sb://my-ns.servicebus.windows.net/;SharedAccessKeyName=RootManageSharedAccessKey;SharedAccessKey=abc123=='
    );

    expect($parsed->namespace)->toBe('my-ns')
        ->and($parsed->endpoint)->toBe('https://my-ns.servicebus.windows.net')
        ->and($parsed->sharedAccessKeyName)->toBe('RootManageSharedAccessKey')
        ->and($parsed->sharedAccessKey)->toBe('abc123==')
        ->and($parsed->entityPath)->toBeNull();
});

it('parses an entity path when present', function () {
    $parsed = ConnectionString::parse(
        'Endpoint=sb://my-ns.servicebus.windows.net/;SharedAccessKeyName=send;SharedAccessKey=k;EntityPath=orders'
    );

    expect($parsed->entityPath)->toBe('orders');
});

it('throws when required parts are missing', function () {
    ConnectionString::parse('Endpoint=sb://my-ns.servicebus.windows.net/');
})->throws(ServiceBusException::class);
