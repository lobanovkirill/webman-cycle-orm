<?php

declare(strict_types=1);

// The Bootstrap logger() call is wrapped in a try/catch and falls back to a
// NullLogger — an empty channel config is enough for the integration fixture.
return [
    'default' => [
        'handlers' => [],
        'processors' => [],
    ],
];
