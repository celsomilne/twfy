<?php

/**
 * @file
 * Starts Sentry from conf/general. Lives in its own file, like SentryScrubber.php, so artisan can require it without
 * loading init.php.
 */

require_once __DIR__.'/SentryScrubber.php';

/**
 * Starts Sentry when conf/general sets SENTRY_DSN.
 *
 * This is the canonical OAF Sentry configuration (see wiki page operations/monitoring in the infrastructure repo;
 * change it there first, then update every copy). Sentry::init() registers its own error, exception and shutdown
 * handlers, and by default chains to whatever was already registered, so it adds reporting without replacing them.
 *
 * @return bool
 *              Whether Sentry was started.
 */
function sentry_init_from_conf(): bool
{
    if (! defined('SENTRY_DSN') || ! SENTRY_DSN) {
        return false;
    }
    // The full git SHA of the deployed umbrella openaustralia repo, from the REVISION file Capistrano writes at the
    // deploy root (one level above this twfy submodule). Absent in local development.
    $revision_file = dirname(__DIR__, 3).'/REVISION';
    $release = is_readable($revision_file) ? trim(file_get_contents($revision_file)) : null;

    \Sentry\init([
        'dsn' => SENTRY_DSN,
        // The Sentry environment is always the stage name, templated into conf/general by the infrastructure repo.
        'environment' => defined('SENTRY_ENVIRONMENT') ? SENTRY_ENVIRONMENT : 'development',
        'release' => $release,
        // send_email() samples its own transactions in full, whatever this is.
        'traces_sample_rate' => 0.1,
        // Include IP addresses and request headers for debugging context. sentry_scrub_event() drops cookies and
        // credential headers, and scrubs email addresses from the rest.
        'send_default_pii' => true,
        'max_request_body_size' => 'never',
        'before_send' => 'sentry_scrub_event',
        'before_send_transaction' => 'sentry_scrub_event',
    ]);

    return true;
}
