<?php

namespace App\Repositories\Eloquent;

use App\Models\Customer;
use App\Repositories\BaseRepository;
use App\Repositories\Contracts\CustomerRepositoryInterface;

class CustomerRepository extends BaseRepository implements CustomerRepositoryInterface
{
    public function __construct(Customer $model)
    {
        parent::__construct($model);
    }

    public function paginate(int $perPage = 15, array $filters = [])
    {
        return $this->applyFilters($this->model->newQuery(), $filters)
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($perPage);
    }

    protected function applyFilters($query, array $filters)
    {
        return $this->applySearchFilter($query, $filters['filter'] ?? null);
    }

    /**
     * Case-insensitive partial match on name and contact details.
     */
    protected function applySearchFilter($query, ?string $filter)
    {
        if ($filter === null || trim($filter) === '') {
            return $query;
        }

        $escaped = addcslashes(mb_strtolower(trim($filter)), '%_\\');
        $pattern = "%{$escaped}%";

        return $query->where(function ($customerQuery) use ($pattern) {
            $customerQuery
                ->whereRaw('LOWER(name) LIKE ?', [$pattern])
                ->orWhereRaw('LOWER(contact_person) LIKE ?', [$pattern])
                ->orWhereRaw('LOWER(contact_email) LIKE ?', [$pattern])
                ->orWhereRaw('LOWER(contact_mobile_number) LIKE ?', [$pattern]);
        });
    }

    public function find($id)
    {
        return $this->model->with('parent')->findOrFail($id);
    }

    public function create(array $data)
    {
        $customer = $this->model->create($data);
        $customer->load('parent');

        return $customer;
    }

    public function update($id, array $data)
    {
        $customer = $this->find($id);
        $customer->update($data);
        $customer->load('parent');

        return $customer;
    }
}
