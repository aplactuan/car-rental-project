<?php

use App\Models\Customer;
use App\Models\Program;
use App\Models\PurchaseOrder;
use App\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use OwenIt\Auditing\Models\Audit;

use function Pest\Laravel\artisan;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->keep = Customer::factory()->create(['name' => 'Acme', 'contact_person' => 'Kept Person']);
    $this->duplicate = Customer::factory()->create([
        'name' => 'Acme',
        'contact_person' => 'Other Person',
        'contact_email' => 'acme@example.com',
    ]);
    $this->mergeArguments = ['keep' => $this->keep->id, 'duplicate' => $this->duplicate->id];
});

function auditForCustomer(Customer $customer): Audit
{
    $audit = new Audit;
    $audit->forceFill([
        'event' => 'created',
        'auditable_type' => PurchaseOrder::class,
        'auditable_id' => (string) Str::uuid(),
        'customer_id' => $customer->id,
        'old_values' => [],
        'new_values' => [],
    ])->save();

    return $audit;
}

test('it moves all related records and deletes the duplicate', function () {
    $transaction = Transaction::factory()->create(['customer_id' => $this->duplicate->id]);
    $program = Program::factory()->forCustomer($this->duplicate)->create();
    $purchaseOrder = PurchaseOrder::factory()->forCustomer($this->duplicate)->forProgram($program)->create();
    $child = Customer::factory()->forParent($this->duplicate)->create();
    $audit = auditForCustomer($this->duplicate);
    $unrelated = Transaction::factory()->create();

    artisan('customers:merge', [...$this->mergeArguments, '--force' => true])->assertSuccessful();

    expect(Customer::query()->find($this->duplicate->id))->toBeNull()
        ->and($transaction->fresh()->customer_id)->toBe($this->keep->id)
        ->and($program->fresh()->customer_id)->toBe($this->keep->id)
        ->and($purchaseOrder->fresh()->customer_id)->toBe($this->keep->id)
        ->and($purchaseOrder->fresh()->program_id)->toBe($program->id)
        ->and($child->fresh()->parent_id)->toBe($this->keep->id)
        ->and($audit->fresh()->customer_id)->toBe($this->keep->id)
        ->and($unrelated->fresh()->customer_id)->toBe($unrelated->customer_id);
});

test('it only fills blank contact details on the kept customer', function () {
    artisan('customers:merge', [...$this->mergeArguments, '--force' => true])->assertSuccessful();

    expect($this->keep->fresh())
        ->contact_person->toBe('Kept Person')
        ->contact_email->toBe('acme@example.com');
});

test('dry run reports the changes without saving them', function () {
    $transaction = Transaction::factory()->create(['customer_id' => $this->duplicate->id]);

    artisan('customers:merge', [...$this->mergeArguments, '--dry-run' => true, '--force' => true])
        ->expectsTable(['Records to move', 'Count'], [
            ['Transactions', 1],
            ['Purchase orders', 0],
            ['Programs', 0],
            ['Sub-accounts', 0],
            ['Audit entries', 0],
        ])
        ->expectsOutputToContain('nothing was changed')
        ->assertSuccessful();

    expect($this->duplicate->fresh())->not->toBeNull()
        ->and($transaction->fresh()->customer_id)->toBe($this->duplicate->id)
        ->and($this->keep->fresh()->contact_email)->toBeNull();
});

test('it asks for confirmation', function (string $answer, bool $isMerged) {
    artisan('customers:merge', $this->mergeArguments)
        ->expectsConfirmation('Merge these customers and delete the duplicate?', $answer)
        ->assertExitCode($isMerged ? 0 : 1);

    expect(Customer::query()->whereKey($this->duplicate->id)->doesntExist())->toBe($isMerged);
})->with([
    'accepted' => ['yes', true],
    'declined' => ['no', false],
]);

test('it moves the kept customer up when the duplicate is its parent', function () {
    $grandparent = Customer::factory()->create();
    $this->duplicate->update(['parent_id' => $grandparent->id]);
    $this->keep->update(['parent_id' => $this->duplicate->id]);
    $sibling = Customer::factory()->forParent($this->duplicate)->create();

    artisan('customers:merge', [...$this->mergeArguments, '--force' => true])->assertSuccessful();

    expect($this->keep->fresh()->parent_id)->toBe($grandparent->id)
        ->and($sibling->fresh()->parent_id)->toBe($this->keep->id);
});

test('it refuses to merge when the kept customer is nested deeper below the duplicate', function () {
    $middle = Customer::factory()->forParent($this->duplicate)->create();
    $this->keep->update(['parent_id' => $middle->id]);

    artisan('customers:merge', [...$this->mergeArguments, '--force' => true])->assertFailed();

    expect($this->duplicate->fresh())->not->toBeNull()
        ->and($middle->fresh()->parent_id)->toBe($this->duplicate->id);
});

test('it rolls everything back when the merge fails partway', function () {
    $transaction = Transaction::factory()->create(['customer_id' => $this->duplicate->id]);
    Customer::deleting(fn () => throw new RuntimeException('Delete failed.'));

    artisan('customers:merge', [...$this->mergeArguments, '--force' => true])
        ->expectsOutputToContain('Delete failed.')
        ->assertFailed();

    expect($transaction->fresh()->customer_id)->toBe($this->duplicate->id)
        ->and($this->keep->fresh()->contact_email)->toBeNull();
});

test('it rejects merging a customer into itself', function () {
    artisan('customers:merge', ['keep' => $this->keep->id, 'duplicate' => $this->keep->id, '--force' => true])
        ->assertFailed();

    expect($this->keep->fresh())->not->toBeNull();
});

test('it fails when either customer does not exist', function (string $missing) {
    artisan('customers:merge', [...$this->mergeArguments, $missing => (string) Str::uuid(), '--force' => true])
        ->expectsOutputToContain('was not found')
        ->assertFailed();

    expect(Customer::query()->count())->toBe(2);
})->with(['keep', 'duplicate']);

test('it warns about different names and programs both customers have', function () {
    $this->duplicate->update(['name' => 'Acme Branch']);
    Program::factory()->forCustomer($this->keep)->create(['name' => 'Shuttle']);
    Program::factory()->forCustomer($this->duplicate)->create(['name' => 'Shuttle']);

    artisan('customers:merge', [...$this->mergeArguments, '--dry-run' => true])
        ->expectsOutputToContain('different names')
        ->expectsOutputToContain('Shuttle')
        ->assertSuccessful();
});
