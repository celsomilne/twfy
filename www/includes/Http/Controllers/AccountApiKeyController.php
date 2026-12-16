<?php

namespace OpenAustralia\TWFY\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use OpenAustralia\TWFY\Models\ApiKey;
use OpenAustralia\TWFY\Models\ApiStat;

/**
 * Someone's own API keys: making, naming and deleting them, and how much each is used.
 */
class AccountApiKeyController {

    /**
     * How long a new key lasts, in days, and what the form calls it.
     */
    public const EXPIRIES = [30 => '30 days', 90 => '90 days', 365 => '1 year'];

    /**
     * The keys, each with its calls in the last day, week, month and all time.
     */
    public function index(Request $request): View {
        $keys = $request->user()->apiKeys()->notDeleted()->orderBy('created')->get();
        // One query for every key. The times are compared with the database's clock, which wrote them.
        $usage = ApiStat::whereIn('api_key', $keys->pluck('api_key'))
          ->groupBy('api_key')
          ->selectRaw('api_key, SUM(query_time > NOW() - INTERVAL 1 DAY) AS day, SUM(query_time > NOW() - INTERVAL 1 WEEK) AS week, SUM(query_time > NOW() - INTERVAL 1 MONTH) AS month, COUNT(*) AS total')
          ->get()
          ->keyBy('api_key');

        return view('account.api-keys', ['page' => 'api_key', 'keys' => $keys, 'usage' => $usage, 'expiries' => self::EXPIRIES]);
    }

    /**
     * Makes a key that lasts as long as they chose.
     */
    public function store(Request $request): RedirectResponse {
        $input = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'commercial' => ['required', 'boolean'],
            'reason' => ['required', 'string', 'max:2000'],
            'expiry' => ['required', 'integer', Rule::in(array_keys(self::EXPIRIES))],
        ], [
            'name.required' => 'Give the key a name',
            'commercial.required' => 'Say whether the key is for commercial use',
            'reason.required' => "Say what you're going to use the key for",
        ]);

        $request->user()->apiKeys()->forceCreate([
            // api_key is char(24).
            'api_key' => Str::random(24),
            'name' => $input['name'],
            'commercial' => $input['commercial'],
            'reason' => $input['reason'],
            'created' => DB::raw('NOW()'),
            'expires_at' => DB::raw('NOW() + INTERVAL ' . (int) $input['expiry'] . ' DAY'),
        ]);

        return redirect()->route('account.api-keys.index')->with('status', "Your new key \"{$input['name']}\" is ready.");
    }

    /**
     * Renames one of their keys.
     */
    public function update(Request $request, int $key): RedirectResponse {
        $input = $request->validate(['name' => ['required', 'string', 'max:100']], ['name.required' => 'Give the key a name']);
        $this->own($request, $key)->update(['name' => $input['name']]);

        return redirect()->route('account.api-keys.index')->with('status', 'Your key has been renamed.');
    }

    /**
     * Deletes one of their keys, which stops it working at once.
     *
     * The row stays, so staff usage reports still name the key.
     */
    public function destroy(Request $request, int $key): RedirectResponse {
        $this->own($request, $key)->update(['deleted_at' => DB::raw('NOW()')]);

        return redirect()->route('account.api-keys.index')->with('status', 'Your key has been deleted. It no longer works.');
    }

    /**
     * One of the signed-in user's keys, or a 404 for anyone else's or one already deleted.
     */
    private function own(Request $request, int $key): ApiKey {
        return $request->user()->apiKeys()->notDeleted()->findOrFail($key);
    }

}
