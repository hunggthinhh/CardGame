<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'username' => fake()->unique()->regexify('[a-z][a-z0-9_]{6,14}'),
            'password_hash' => static::$password ??= Hash::make('password123'),
            'display_name' => fake()->name(),
            'coins' => 100000,
            'role' => 'user',
            'status' => 'active',
        ];
    }

    public function admin(): static
    {
        return $this->state(fn () => [
            'role' => 'admin',
            'coins' => 1000000,
        ]);
    }

    public function locked(): static
    {
        return $this->state(fn () => [
            'status' => 'locked',
        ]);
    }
}
