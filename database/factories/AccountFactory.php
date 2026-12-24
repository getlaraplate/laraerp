<?php

declare(strict_types=1);

namespace Laraplate\ERP\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Laraplate\ERP\Casts\AccountKind;
use Laraplate\ERP\Models\Account;
use Laraplate\ERP\Models\Company;

/**
 * @extends Factory<Account>
 */
final class AccountFactory extends Factory
{
    /**
     * @var class-string<Account>
     */
    protected $model = Account::class;

    /**
     * @return array<model-property<Account>, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'code' => (string) $this->faker->unique()->numerify('######'),
            'name' => mb_ucfirst($this->faker->unique()->words(2, true)),
            'kind' => AccountKind::Asset->value,
            'parent_id' => null,
            'is_active' => true,
        ];
    }

    public function kind(AccountKind $kind): self
    {
        return $this->state(fn (array $attributes): array => ['kind' => $kind->value]);
    }
}
