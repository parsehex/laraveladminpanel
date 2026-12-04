<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Where the current change is coming from, so activity and status history can show changes made through the API.
 *
 * Changes made in the admin site (or from the console) leave the columns null.
 */
class ActionSource
{
    public const API = 'api';

    /**
     * @return array{source: ?string, api_token_name: ?string}
     */
    public static function current(): array
    {
        $user = Auth::user();
        $token = $user instanceof User ? $user->currentAccessToken() : null;

        if ($token instanceof PersonalAccessToken) {
            return ['source' => self::API, 'api_token_name' => $token->name];
        }

        return ['source' => null, 'api_token_name' => null];
    }

    /**
     * Fill `source` / `api_token_name` on a record being created, unless the caller already set them.
     */
    public static function stamp(Model $record): void
    {
        if ($record->getAttribute('source') !== null) {
            return;
        }

        foreach (self::current() as $attribute => $value) {
            $record->setAttribute($attribute, $value);
        }
    }

    public static function label(?string $source): string
    {
        return $source === self::API ? 'API' : 'Admin site';
    }
}
