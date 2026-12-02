<?php

namespace App\Http\Resources\V1;

use App\Models\User;
use DateTimeInterface;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * The token's owner, with the permissions that decide which endpoints they can call.
 *
 * @mixin User
 */
class UserResource extends ApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $token = $this->currentAccessToken();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'roles' => $this->getRoleNames()->values(),
            'is_super_admin' => $this->isSuperAdmin(),
            'permissions' => $this->getAllPermissions()->pluck('name')->sort()->values(),
            'token' => $token instanceof PersonalAccessToken ? [
                'name' => $token->name,
                'abilities' => $token->abilities,
                'last_used_at' => $token->last_used_at instanceof DateTimeInterface ? $this->timestamp($token->last_used_at) : null,
            ] : null,
        ];
    }
}
