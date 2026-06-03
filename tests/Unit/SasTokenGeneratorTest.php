<?php

use PaulEmich\AzureServiceBus\Auth\SasTokenGenerator;

it('builds a SharedAccessSignature token with all components', function () {
    $generator = new SasTokenGenerator('RootManageSharedAccessKey', 'secret-key');

    $token = $generator->generate('https://my-ns.servicebus.windows.net/orders', expiresAt: 2000000000);

    expect($token)->toStartWith('SharedAccessSignature ')
        ->and($token)->toContain('se=2000000000')
        ->and($token)->toContain('skn=RootManageSharedAccessKey')
        ->and($token)->toContain('sr=https%3a%2f%2fmy-ns.servicebus.windows.net%2forders');
});

it('signs the encoded resource uri and expiry with HMAC-SHA256', function () {
    $generator = new SasTokenGenerator('keyName', 'topsecret');

    $uri = 'https://my-ns.servicebus.windows.net/orders';
    $expiry = 1700000000;

    $token = $generator->generate($uri, expiresAt: $expiry);

    $encodedUri = strtolower(rawurlencode(strtolower($uri)));
    $expectedSig = rawurlencode(base64_encode(
        hash_hmac('sha256', $encodedUri."\n".$expiry, 'topsecret', true)
    ));

    expect($token)->toContain('sig='.$expectedSig);
});

it('defaults the expiry to now plus the configured ttl', function () {
    $generator = new SasTokenGenerator('keyName', 'topsecret', tokenTtl: 600);

    $token = $generator->generate('https://my-ns.servicebus.windows.net/orders');

    preg_match('/se=(\d+)/', $token, $matches);

    expect((int) $matches[1])->toBeGreaterThanOrEqual(time() + 599)
        ->and((int) $matches[1])->toBeLessThanOrEqual(time() + 601);
});
