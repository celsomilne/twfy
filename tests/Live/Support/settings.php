<?php

/**
 * @file
 * The live suite's settings (tests/Live/run.sh), read before conf/general.
 *
 * The suite's site has a database and search index of its own, so it takes these
 * few settings from the environment and the rest from conf/general. conf/general
 * defines them again, which PHP ignores with a warning, so it is read quietly
 * here. Including it now also stops init.php and artisan including it again.
 */

foreach (['DB_HOST', 'XAPIANDB', 'DOMAIN'] as $name) {
    $value = getenv('LIVE_' . $name);
    if ($value !== false) {
        define($name, $value);
    }
}
@include_once __DIR__ . '/../../../conf/general';
