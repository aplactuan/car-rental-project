<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\Program;
use App\Models\PurchaseOrder;
use App\Models\Transaction;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use OwenIt\Auditing\Models\Audit;
use Throwable;

class MergeCustomersCommand extends Command
{
    private const CONTACT_FIELDS = ['contact_person', 'contact_mobile_number', 'contact_email'];

    protected $signature = 'customers:merge
        {keep : The ID of the customer to keep}
        {duplicate : The ID of the customer to merge and delete}
        {--dry-run : Show what would change without saving anything}
        {--force : Merge without asking for confirmation}';

    protected $description = 'Move everything from a duplicate customer to another customer, then delete the duplicate';

    public function handle(): int
    {
        $keepId = (string) $this->argument('keep');
        $duplicateId = (string) $this->argument('duplicate');

        try {
            [$keep, $duplicate] = $this->resolveCustomers($keepId, $duplicateId);
            $this->showPreview($keep, $duplicate);

            if ($this->option('dry-run')) {
                $this->components->info('Dry run: nothing was changed.');

                return self::SUCCESS;
            }

            if (! $this->option('force') && ! $this->components->confirm('Merge these customers and delete the duplicate?')) {
                $this->components->warn('Merge cancelled: nothing was changed.');

                return self::FAILURE;
            }

            DB::transaction(fn () => $this->merge($keepId, $duplicateId));
        } catch (Throwable $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info("Merged customer {$duplicateId} into {$keepId}.");

        return self::SUCCESS;
    }

    /**
     * @return array{0: Customer, 1: Customer}
     */
    private function resolveCustomers(string $keepId, string $duplicateId, bool $lock = false): array
    {
        if ($keepId === $duplicateId) {
            throw new InvalidArgumentException('The customer to keep and the duplicate must be different.');
        }

        $customers = Customer::query()
            ->whereKey([$keepId, $duplicateId])
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())
            ->get()
            ->keyBy('id');

        foreach ([$keepId, $duplicateId] as $customerId) {
            if (! $customers->has($customerId)) {
                throw new InvalidArgumentException("Customer {$customerId} was not found.");
            }
        }

        $keep = $customers->get($keepId);
        $duplicate = $customers->get($duplicateId);

        if ($keep->parent_id !== $duplicate->id && $duplicate->hasDescendant($keep->id)) {
            throw new InvalidArgumentException('The customer to keep is nested more than one level below the duplicate. Change its parent first.');
        }

        return [$keep, $duplicate];
    }

    private function merge(string $keepId, string $duplicateId): void
    {
        [$keep, $duplicate] = $this->resolveCustomers($keepId, $duplicateId, lock: true);

        $keep->update($this->customerChanges($keep, $duplicate));

        foreach ($this->relatedRecords($keep, $duplicate) as $related) {
            $related['query']->update([$related['column'] => $keep->id]);
        }

        $duplicate->delete();
    }

    /**
     * Attributes the kept customer takes from the duplicate.
     *
     * @return array<string, string|null>
     */
    private function customerChanges(Customer $keep, Customer $duplicate): array
    {
        $changes = [];

        foreach (self::CONTACT_FIELDS as $field) {
            if (blank($keep->{$field}) && filled($duplicate->{$field})) {
                $changes[$field] = $duplicate->{$field};
            }
        }

        if ($keep->parent_id === $duplicate->id) {
            $changes['parent_id'] = $duplicate->parent_id;
        }

        return $changes;
    }

    /**
     * Records that reference the duplicate and must move to the kept customer.
     *
     * @return array<string, array{query: Builder, column: string}>
     */
    private function relatedRecords(Customer $keep, Customer $duplicate): array
    {
        return [
            'Transactions' => [
                'query' => Transaction::query()->where('customer_id', $duplicate->id),
                'column' => 'customer_id',
            ],
            'Purchase orders' => [
                'query' => PurchaseOrder::query()->where('customer_id', $duplicate->id),
                'column' => 'customer_id',
            ],
            'Programs' => [
                'query' => Program::query()->where('customer_id', $duplicate->id),
                'column' => 'customer_id',
            ],
            'Sub-accounts' => [
                'query' => Customer::query()->where('parent_id', $duplicate->id)->whereKeyNot($keep->id),
                'column' => 'parent_id',
            ],
            'Audit entries' => [
                'query' => Audit::query()->where('customer_id', $duplicate->id),
                'column' => 'customer_id',
            ],
        ];
    }

    private function showPreview(Customer $keep, Customer $duplicate): void
    {
        $this->table(
            ['', 'Keep', 'Duplicate (will be deleted)'],
            collect(['id', 'name', 'type', 'parent_id', ...self::CONTACT_FIELDS])
                ->map(fn (string $field): array => [$field, $keep->{$field} ?? '-', $duplicate->{$field} ?? '-'])
                ->all(),
        );

        if (mb_strtolower(trim($keep->name)) !== mb_strtolower(trim($duplicate->name))) {
            $this->components->warn('These customers have different names.');
        }

        $this->table(
            ['Records to move', 'Count'],
            collect($this->relatedRecords($keep, $duplicate))
                ->map(fn (array $related, string $label): array => [$label, $related['query']->count()])
                ->values()
                ->all(),
        );

        foreach ($this->customerChanges($keep, $duplicate) as $field => $value) {
            $this->line("  Kept customer's {$field} will become: ".($value ?? 'none'));
        }

        $sharedPrograms = $duplicate->programs()
            ->whereIn('name', $keep->programs()->select('name'))
            ->pluck('name')
            ->unique();

        if ($sharedPrograms->isNotEmpty()) {
            $this->components->warn('Both customers have these programs, which will not be merged: '.$sharedPrograms->implode(', '));
        }
    }
}
