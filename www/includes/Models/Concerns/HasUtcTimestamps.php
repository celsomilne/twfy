<?php

namespace OpenAustralia\TWFY\Models\Concerns;

use Illuminate\Support\Carbon;

/**
 * Stamps created_at and updated_at in UTC, as the database's own clock does. PHP's clock is set to Sydney time.
 */
trait HasUtcTimestamps
{
    /**
     * The time now, in UTC.
     */
    public function freshTimestamp(): Carbon
    {
        return Carbon::now('UTC');
    }
}
