<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\StoreCustomerRequest;
use App\Http\Requests\Api\UpdateCustomerRequest;
use App\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * عملاء API (v1.9).
 * القراءة تحت `sales.view`، والكتابة تحت `sales.manage` — نفس صلاحيات الويب.
 */
class CustomersApiController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $query = Customer::with('priceList')->withCount('invoices');

        if ($q = $request->query('q')) {
            $query->where(function ($w) use ($q) {
                $w->where('name', 'like', '%'.$q.'%')
                    ->orWhere('phone', 'like', '%'.$q.'%')
                    ->orWhere('email', 'like', '%'.$q.'%');
            });
        }

        if ($request->query('is_active') !== null) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        return $this->paginated(
            $query->orderBy('name')->paginate($this->perPage($request)),
            fn (Customer $c) => $this->resource($c),
        );
    }

    public function show(Customer $customer): JsonResponse
    {
        $customer->load('priceList')->loadCount('invoices');

        return $this->ok($this->resource($customer));
    }

    public function store(StoreCustomerRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['is_active'] = $request->boolean('is_active', true);

        $customer = Customer::create($data);
        $customer->load('priceList')->loadCount('invoices');

        return $this->ok($this->resource($customer), 201);
    }

    public function update(UpdateCustomerRequest $request, Customer $customer): JsonResponse
    {
        $customer->update($request->validated());
        $customer->load('priceList')->loadCount('invoices');

        return $this->ok($this->resource($customer));
    }

    public static function resource(Customer $customer): array
    {
        return [
            'id' => $customer->id,
            'name' => $customer->name,
            'phone' => $customer->phone,
            'email' => $customer->email,
            'city' => $customer->city,
            'vat_number' => $customer->vat_number,
            'price_list_id' => $customer->price_list_id,
            'price_list_name' => $customer->priceList?->name,
            'is_active' => (bool) $customer->is_active,
            'balance' => round($customer->balance(), 2),
            'invoices_count' => $customer->invoices_count ?? $customer->invoices()->count(),
            'created_at' => $customer->created_at?->toIso8601String(),
            'updated_at' => $customer->updated_at?->toIso8601String(),
        ];
    }
}
