<?php

namespace Database\Factories;

use App\Domains\Team\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            // Most tests act as the owner; member() gives an invited account (ADR 0026).
            'role' => UserRole::Owner,
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * A member: only sees the projects shared with them (ADR 0026).
     */
    public function member(): static
    {
        return $this->state(fn (array $attributes) => ['role' => UserRole::Member]);
    }

    /**
     * A builder: an AI builder's own account, reaches its projects only through MCP (ADR 0026).
     */
    public function builder(): static
    {
        return $this->state(fn (array $attributes) => ['role' => UserRole::Builder]);
    }

    /**
     * A recipes account: only reads recipes in the mobile app (ADR 0061).
     */
    public function recipes(): static
    {
        return $this->state(fn (array $attributes) => ['role' => UserRole::Recipes]);
    }

    /**
     * Owner with confirmed TOTP 2FA, required for every API route except /api/me and /api/status (RequireConfirmedTwoFactor).
     */
    public function withTwoFactor(): static
    {
        return $this->state(fn (array $attributes) => [
            'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'),
            'two_factor_recovery_codes' => encrypt((string) json_encode(['code-one-1234', 'code-two-5678'])),
            'two_factor_confirmed_at' => now(),
        ]);
    }
}
