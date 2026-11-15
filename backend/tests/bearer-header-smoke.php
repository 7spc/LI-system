<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

use App\Security\BearerAuthorizationHeader;

$parser = new BearerAuthorizationHeader();
$token = 'abc.DEF_123.xyz-9';
if ($parser->extract('Bearer '.$token) !== $token) {
    throw new RuntimeException('Valid bearer token rejected');
}

foreach ([
    null,
    '',
    'bearer '.$token,
    'Bearer  '.$token,
    'Bearer '.$token.' ',
    'Basic '.$token,
    'Bearer '.$token.', Bearer '.$token,
    'Bearer '.$token."\r\nX-Injected: yes",
    'Bearer '.$token."\n",
    'Bearer abc.def',
    'Bearer abc.def.ghi.extra',
    'Bearer abc.def.ghi=',
    'Bearer '.str_repeat('a', 16385).'.b.c',
] as $untrusted) {
    try {
        $parser->extract($untrusted);
        throw new RuntimeException('Invalid Authorization header accepted');
    } catch (DomainException $expected) {
    }
}

echo "Bearer header boundary: PASS\n";
