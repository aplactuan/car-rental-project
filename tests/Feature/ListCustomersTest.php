<?php

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
