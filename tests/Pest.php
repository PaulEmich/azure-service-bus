<?php

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PaulEmich\AzureServiceBus\Auth\SasTokenGenerator;
use PaulEmich\AzureServiceBus\ServiceBusClient;

/**
 * Build a ServiceBusClient backed by a Guzzle MockHandler.
 *
 * @param  array<int, Response>  $responses
 * @param  array<int, array<string, mixed>>  $history  Filled by reference with sent requests.
 */
function fakeServiceBusClient(array $responses, array &$history = [], string $endpoint = 'https://my-ns.servicebus.windows.net'): ServiceBusClient
{
    $mock = new MockHandler($responses);
    $stack = HandlerStack::create($mock);
    $stack->push(Middleware::history($history));

    return new ServiceBusClient(
        $endpoint,
        new SasTokenGenerator('RootManageSharedAccessKey', 'secret-key', 3600),
        new Client(['handler' => $stack]),
    );
}

/**
 * Convenience for an empty 204 receive response.
 */
function emptyReceiveResponse(): Response
{
    return new Response(204);
}
