<?php

return [
    // CLI PHP binary used to spawn the detached catalogue sync. The web SAPI's
    // PHP_BINARY can be the FPM/LSAPI binary rather than a CLI one, so on
    // Hostinger set PHP_CLI_BINARY to the php84 CLI path
    // (e.g. /opt/alt/php84/usr/bin/php).
    'php_cli_binary' => env('PHP_CLI_BINARY', PHP_BINARY),
];
