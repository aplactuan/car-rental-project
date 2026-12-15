<?php

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;

uses(RefreshDatabase::class);

describe('guest user', function () {
    test('it cannot list customers if user is not logged in', function () {
        getJson('/api/v1/customers')->assertStatus(401);
    });
});

describe('authenticated user', function () {
    beforeEach(function () {
        $this->user = User::factory()->create();
        Sanctum::actingAs($this->user);
    });

    test('it can list customers with default pagination', function () {
        Customer::factory()->count(3)->create();

        $response = getJson('/api/v1/customers');

        $response
            ->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'type',
                        'id',
                        'createdAt',
                        'attributes' => [
                            'name',
                            'type',
                        ],
                    ],
                ],
                'links',
                'meta',
            ])
            ->assertJsonPath('data.0.type', 'customer');
    });

    test('it respects per_page pagination parameter', function () {
        Customer::factory()->count(5)->create();

        $response = getJson('/api/v1/customers?per_page=2');

        $response
            ->assertStatus(200)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.per_page', 2);
    });

    test('it validates per_page parameter', function () {
        $response = getJson('/api/v1/customers?per_page=0');

        $response
            ->assertStatus(422)
            ->assertJsonPath('errors.0.source.pointer', '/data/attributes/per_page');
    });

    test('it sorts customers alphabetically by name', function () {
        foreach (['Charlie', 'Alpha', 'Delta', 'Bravo'] as $name) {
            Customer::factory()->create(['name' => $name]);
        }

        getJson('/api/v1/customers')
            ->assertStatus(200)
            ->assertJsonPath('data.0.attributes.name', 'Alpha')
            ->assertJsonPath('data.1.attributes.name', 'Bravo')
            ->assertJsonPath('data.2.attributes.name', 'Charlie')
            ->assertJsonPath('data.3.attributes.name', 'Delta');
    });

    test('it keeps alphabetical order across pages without duplicates', function () {
        foreach (range(1, 7) as $number) {
            Customer::factory()->create(['name' => 'Same Name']);
            Customer::factory()->create(['name' => 'Name '.$number]);
        }

        $ids = collect([1, 2, 3, 4])
            ->flatMap(fn (int $page) => getJson("/api/v1/customers?per_page=4&page={$page}")->json('data'))
            ->pluck('id');

        expect($ids)->toHaveCount(14)->and($ids->unique())->toHaveCount(14);
    });

    test('it runs a constant number of queries regardless of customer count', function () {
        Customer::factory()->count(2)->create();
        DB::enableQueryLog();
        getJson('/api/v1/customers');
        $smallCount = count(DB::getQueryLog());

        Customer::factory()->count(30)->create();
        DB::flushQueryLog();
        getJson('/api/v1/customers?per_page=50');
        $largeCount = count(DB::getQueryLog());

        expect($largeCount)->toBe($smallCount);
    });

    test('it has an index on the customer name column', function () {
        expect(collect(Schema::getIndexes('customers'))->pluck('columns')->contains(['name']))->toBeTrue();
    });

    test('it filters customers by name case-insensitively', function () {
        Customer::factory()->create(['name' => 'Bank of the Philippine Islands (BPI)']);
        Customer::factory()->create(['name' => 'Concentrix']);

        $response = getJson('/api/v1/customers?filter=bpi');

        $response
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.attributes.name', 'Bank of the Philippine Islands (BPI)')
            ->assertJsonPath('meta.total', 1);
    });

    test('it filters customers by contact person, email and mobile number', function () {
        Customer::factory()->create([
            'name' => 'Alpha Corp',
            'contact_person' => 'Quennie Hernandez',
            'contact_email' => 'qmg@bpi.com.ph',
            'contact_mobile_number' => '09300404521',
        ]);
        Customer::factory()->create(['name' => 'Beta Corp', 'contact_person' => null, 'contact_email' => null, 'contact_mobile_number' => null]);

        foreach (['quennie', 'bpi.com.ph', '0404521'] as $term) {
            getJson('/api/v1/customers?filter='.$term)
                ->assertStatus(200)
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.attributes.name', 'Alpha Corp');
        }
    });

    test('it treats like wildcards in the filter literally', function () {
        Customer::factory()->create(['name' => 'Alpha Corp']);

        getJson('/api/v1/customers?filter=%25')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');
    });

    test('it returns paginated totals for filtered results', function () {
        Customer::factory()->count(3)->create(['name' => 'Sun Life Branch']);
        Customer::factory()->count(2)->create(['name' => 'Other']);

        getJson('/api/v1/customers?filter=sun&per_page=2')
            ->assertStatus(200)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.last_page', 2);
    });

    test('it validates the filter parameter length', function () {
        getJson('/api/v1/customers?filter='.str_repeat('a', 101))->assertStatus(422);
    });

    test('it does not include parent name on list responses', function () {
        $parent = Customer::factory()->business()->create([
            'name' => 'Iligan City Local Government Unit',
        ]);
        Customer::factory()->business()->forParent($parent)->create([
            'name' => 'Iligan City Engineers Office',
        ]);

        $response = getJson('/api/v1/customers');

        $subAccount = collect($response->json('data'))
            ->firstWhere('attributes.name', 'Iligan City Engineers Office');

        expect($subAccount)->not->toBeNull();
        expect($subAccount['relationships']['parent']['data']['id'])->toBe($parent->id);
        expect($subAccount['relationships']['parent']['data'])->not->toHaveKey('attributes');
    });
});
