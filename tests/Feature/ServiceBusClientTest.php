<?php

use GuzzleHttp\Psr7\Response;
use PaulEmich\AzureServiceBus\Exceptions\ServiceBusException;
use PaulEmich\AzureServiceBus\ReceivedMessage;

it('sends a message with broker and custom properties', function () {
    $history = [];
    $client = fakeServiceBusClient([new Response(201)], $history);

    $id = $client->send(
        'orders',
        '{"uuid":"abc"}',
        ['MessageId' => 'abc', 'ScheduledEnqueueTimeUtc' => 'Wed, 02 Jul 2014 01:32:27 GMT'],
        ['LaravelAttempts' => 2],
    );

    expect($id)->toBe('abc');

    $request = $history[0]['request'];

    expect((string) $request->getMethod())->toBe('POST')
        ->and((string) $request->getUri())->toBe('https://my-ns.servicebus.windows.net/orders/messages')
        ->and($request->getHeaderLine('Authorization'))->toStartWith('SharedAccessSignature ')
        ->and($request->getHeaderLine('BrokerProperties'))->toBe('{"MessageId":"abc","ScheduledEnqueueTimeUtc":"Wed, 02 Jul 2014 01:32:27 GMT"}')
        ->and($request->getHeaderLine('LaravelAttempts'))->toBe('2')
        ->and((string) $request->getBody())->toBe('{"uuid":"abc"}');
});

it('peek-lock receives and parses a message', function () {
    $history = [];
    $response = new Response(201, [
        'BrokerProperties' => '{"MessageId":"m1","DeliveryCount":3,"LockToken":"tok","SequenceNumber":42}',
        'Location' => 'https://my-ns.servicebus.windows.net/orders/messages/42/tok',
        'Content-Type' => 'application/atom+xml',
        'LaravelAttempts' => '5',
    ], 'the-body');

    $client = fakeServiceBusClient([$response], $history);

    $message = $client->receive('orders', 30);

    expect($message)->toBeInstanceOf(ReceivedMessage::class)
        ->and($message->body)->toBe('the-body')
        ->and($message->messageId())->toBe('m1')
        ->and($message->deliveryCount())->toBe(3)
        ->and($message->lockToken())->toBe('tok')
        ->and($message->sequenceNumber())->toBe(42)
        ->and($message->lockLocation)->toBe('https://my-ns.servicebus.windows.net/orders/messages/42/tok')
        ->and($message->property('LaravelAttempts'))->toBe(5);

    expect((string) $history[0]['request']->getUri())
        ->toBe('https://my-ns.servicebus.windows.net/orders/messages/head?timeout=30');
});

it('returns null when no message is available', function () {
    $client = fakeServiceBusClient([new Response(204)]);

    expect($client->receive('orders'))->toBeNull();
});

it('completes a locked message via DELETE on the lock location', function () {
    $history = [];
    $client = fakeServiceBusClient([new Response(200)], $history);

    $message = new ReceivedMessage('b', [], 'https://my-ns.servicebus.windows.net/orders/messages/42/tok');
    $client->complete($message);

    expect($history[0]['request']->getMethod())->toBe('DELETE')
        ->and((string) $history[0]['request']->getUri())
        ->toBe('https://my-ns.servicebus.windows.net/orders/messages/42/tok');
});

it('abandons a locked message via PUT on the lock location', function () {
    $history = [];
    $client = fakeServiceBusClient([new Response(200)], $history);

    $message = new ReceivedMessage('b', [], 'https://my-ns.servicebus.windows.net/orders/messages/42/tok');
    $client->abandon($message);

    expect($history[0]['request']->getMethod())->toBe('PUT');
});

it('throws when completing a message that has no lock', function () {
    $client = fakeServiceBusClient([new Response(200)]);

    $client->complete(new ReceivedMessage('b'));
})->throws(ServiceBusException::class);

it('reads message counts from the queue description xml', function () {
    $xml = <<<'XML'
    <entry><content><QueueDescription>
        <MessageCount>7</MessageCount>
        <CountDetails xmlns:d2p1="http://schemas.microsoft.com/netservices/2011/06/servicebus">
            <d2p1:ActiveMessageCount>5</d2p1:ActiveMessageCount>
            <d2p1:DeadLetterMessageCount>1</d2p1:DeadLetterMessageCount>
            <d2p1:ScheduledMessageCount>2</d2p1:ScheduledMessageCount>
        </CountDetails>
    </QueueDescription></content></entry>
    XML;

    $client = fakeServiceBusClient([new Response(200, [], $xml)]);

    expect($client->countMessages('orders'))->toBe([
        'active' => 5,
        'scheduled' => 2,
        'deadLetter' => 1,
        'total' => 7,
    ]);
});

it('wraps transport errors in a ServiceBusException', function () {
    $client = fakeServiceBusClient([new Response(401)]);

    $client->send('orders', 'body');
})->throws(ServiceBusException::class);
