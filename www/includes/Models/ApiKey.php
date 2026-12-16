<?php

namespace OpenAustralia\TWFY\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * ApiKey Eloquent model.
 *
 * @property int $id
 * @property int $user_id
 * @property string $api_key
 * @property string|null $name
 * @property int $commercial
 * @property string $created
 * @property string|null $disabled
 * @property string|null $expires_at
 * @property string|null $deleted_at
 * @property string $reason
 */
class ApiKey extends Model {

    protected $table = 'api_key';

    protected $fillable = [
        'user_id',
        'api_key',
        'name',
        'commercial',
        'created',
        'disabled',
        'expires_at',
        'deleted_at',
        'reason',
    ];

    protected $casts = [
        'commercial' => 'bool',
    ];

    /**
     * Keys that haven't been disabled, deleted or expired.
     *
     * The expiry is compared with the database's clock, which wrote it.
     *
     * @param \Illuminate\Database\Eloquent\Builder<ApiKey> $query
     *   The query to narrow.
     *
     * @return \Illuminate\Database\Eloquent\Builder<ApiKey>
     *   The same query, limited to keys that work.
     */
    public function scopeActive(Builder $query): Builder {
        return $query->whereNull('disabled')
          ->whereNull('deleted_at')
          ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', DB::raw('NOW()')));
    }

    /**
     * Keys their owner hasn't deleted, which their owner still sees.
     *
     * Deleted keys stay in the table, so staff usage reports still name them.
     *
     * @param \Illuminate\Database\Eloquent\Builder<ApiKey> $query
     *   The query to narrow.
     *
     * @return \Illuminate\Database\Eloquent\Builder<ApiKey>
     *   The same query, without deleted keys.
     */
    public function scopeNotDeleted(Builder $query): Builder {
        return $query->whereNull('deleted_at');
    }

    /**
     * Why a key that doesn't work was refused, in the API's words.
     *
     * A disabled key is refused as unknown, as before.
     */
    public function refusal(): string {
        if ($this->disabled === null && $this->deleted_at !== null) {
            return 'API key deleted.';
        }
        if ($this->disabled === null && $this->expires_at !== null) {
            return 'API key expired.';
        }
        return 'Invalid API key.';
    }

    /**
     * The person the key belongs to.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<User, ApiKey>
     *   The relationship.
     */
    public function user(): BelongsTo {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

}
