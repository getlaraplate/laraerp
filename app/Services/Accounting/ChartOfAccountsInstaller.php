<?php

declare(strict_types=1);

namespace Laraplate\ERP\Services\Accounting;

use InvalidArgumentException;
use Laraplate\ERP\Contracts\ChartOfAccountsProvider;
use Laraplate\ERP\Models\Account;
use Laraplate\ERP\Models\Company;
use Laraplate\ERP\Support\ConnectionScopedModels;
use Laraplate\ERP\Support\ConnectionScopedTransaction;

/**
 * Idempotent loader that materialises a {@see ChartOfAccountsProvider} definition set
 * under a {@see Company}.
 */
final readonly class ChartOfAccountsInstaller
{
    public function __construct(private ChartOfAccountsProvider $provider) {}

    /**
     * Insert all accounts for the company when the chart is still empty.
     */
    public function installWhenEmpty(Company $company): void
    {
        $company_id = is_int($company->id) ? $company->id : (int) $company->id;

        $models = ConnectionScopedModels::for($company);

        if ($models->query(Account::class)->withoutGlobalScopes()->where('company_id', $company_id)->exists()) {
            return;
        }

        $definitions = $this->topologicallySortedDefinitions($this->provider->definitions());

        ConnectionScopedTransaction::run($company, function (ConnectionScopedModels $models) use ($company_id, $definitions): void {
            /** @var array<string, int> $id_by_code */
            $id_by_code = [];

            foreach ($definitions as $row) {
                $parent_id = null;

                if ($row['parent_code'] !== null) {
                    $parent_id = $id_by_code[$row['parent_code']] ?? null;

                    if ($parent_id === null) {
                        throw new InvalidArgumentException(
                            'Parent code "' . $row['parent_code'] . '" not found for account "' . $row['code'] . '".',
                        );
                    }
                }

                $account = $models->model(Account::class)->fill([
                    'company_id' => $company_id,
                    'code' => $row['code'],
                    'name' => $row['name'],
                    'kind' => $row['kind'],
                    'parent_id' => $parent_id,
                    'meta' => $row['meta'] ?? null,
                    'is_active' => true,
                ]);
                $account->setSkipValidation(true);
                $account->save();

                $id_by_code[$row['code']] = is_int($account->id) ? $account->id : (int) $account->id;
            }
        });
    }

    /**
     * @param  list<array{code: string, name: string, kind: \Laraplate\ERP\Casts\AccountKind, parent_code: string|null, meta?: array<string, mixed>}>  $definitions
     * @return list<array{code: string, name: string, kind: \Laraplate\ERP\Casts\AccountKind, parent_code: string|null, meta?: array<string, mixed>}>
     */
    private function topologicallySortedDefinitions(array $definitions): array
    {
        /** @var array<string, array{code: string, name: string, kind: \Laraplate\ERP\Casts\AccountKind, parent_code: string|null, meta?: array<string, mixed>}> $by_code */
        $by_code = [];

        foreach ($definitions as $row) {
            if (isset($by_code[$row['code']])) {
                throw new InvalidArgumentException('Duplicate account code in chart definitions: ' . $row['code']);
            }

            $by_code[$row['code']] = $row;
        }

        $sorted = [];
        $queue = [];

        foreach ($definitions as $row) {
            if ($row['parent_code'] === null) {
                $queue[] = $row['code'];
            }
        }

        throw_if($queue === [], InvalidArgumentException::class, 'Chart definitions must contain at least one root account (parent_code null).');

        while ($queue !== []) {
            /** @var string $code */
            $code = array_shift($queue);
            $sorted[] = $by_code[$code];

            foreach ($definitions as $child) {
                if ($child['parent_code'] === $code) {
                    $queue[] = $child['code'];
                }
            }
        }

        throw_if(count($sorted) !== count($definitions), InvalidArgumentException::class, 'Chart definitions contain a cycle or a missing parent_code reference.');

        return $sorted;
    }
}
