<?php

namespace App\Models;

use Database\Factories\UserInvitationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A single-use, expiring link an admin hands to someone so they can create their own account.
 * Only a SHA-256 hash of the link's token is stored.
 */
class UserInvitation extends Model
{
    /** @use HasFactory<UserInvitationFactory> */
    use HasFactory;

    public const VALID_FOR_DAYS = 7;

    protected $fillable = [
        'token_hash',
        'role',
        'name',
        'email',
        'platform',
        'created_by',
        'expires_at',
        'accepted_at',
        'accepted_user_id',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
        ];
    }

    /**
     * Create an invitation and return it with the plain token, which is never stored.
     *
     * @param  array{role: string, name?: ?string, email?: ?string, platform?: ?string}  $attributes
     * @return array{0: self, 1: string}
     */
    public static function issue(array $attributes, User $createdBy): array
    {
        $plainToken = Str::random(48);

        $invitation = static::query()->create([
            ...$attributes,
            'token_hash' => static::hashToken($plainToken),
            'created_by' => $createdBy->id,
            'expires_at' => now()->addDays(self::VALID_FOR_DAYS),
        ]);

        return [$invitation, $plainToken];
    }

    public static function hashToken(string $plainToken): string
    {
        return hash('sha256', $plainToken);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopePending(Builder $query): void
    {
        $query->whereNull('accepted_at')->where('expires_at', '>', now());
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeWithToken(Builder $query, string $plainToken): void
    {
        $query->where('token_hash', static::hashToken($plainToken));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
