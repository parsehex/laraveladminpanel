<?php

namespace Database\Factories;

use App\Models\UserInvitation;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<UserInvitation>
 */
class UserInvitationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'token_hash' => UserInvitation::hashToken(Str::random(48)),
            'role' => 'technician',
            'expires_at' => now()->addDays(UserInvitation::VALID_FOR_DAYS),
        ];
    }

    public function forToken(string $plainToken): static
    {
        return $this->state(fn (array $attributes) => [
            'token_hash' => UserInvitation::hashToken($plainToken),
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'expires_at' => now()->subMinute(),
        ]);
    }

    public function accepted(): static
    {
        return $this->state(fn (array $attributes) => [
            'accepted_at' => now(),
        ]);
    }
}
