<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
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
            'employee_code' => 'EMP'.Str::upper(Str::random(10)),
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create($attributes = [], ?Model $parent = null)
    {
        $privilegedKeys = ['role', 'permissions', 'salary', 'tenant_id'];
        $privileged = [];
        foreach ($privilegedKeys as $key) {
            if (array_key_exists($key, $attributes)) {
                $privileged[$key] = $attributes[$key];
                unset($attributes[$key]);
            }
        }

        $model = parent::create($attributes, $parent);
        if ($privileged !== []) {
            if ($model instanceof \Illuminate\Database\Eloquent\Collection) {
                $model->each(function (Model $item) use ($privileged): void {
                    $item->forceFill($privileged)->save();
                });
            } else {
                $model->forceFill($privileged)->save();
            }
        }

        return $model;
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
}
