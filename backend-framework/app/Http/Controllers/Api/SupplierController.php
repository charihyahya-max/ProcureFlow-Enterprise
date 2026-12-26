<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SupplierController extends Controller
{
    private function organizationId(Request $request): int
    {
        return (int) $request->attributes->get('organization_id');
    }

    private function query(Request $request)
    {
        return Supplier::where('organization_id', $this->organizationId($request));
    }

    private function snapshot(Supplier $supplier): array
    {
        return $supplier->only([
            'supplier_code', 'name', 'contact_name', 'email', 'phone',
            'tax_identifier', 'address', 'city', 'country',
            'payment_terms', 'status', 'notes',
        ]);
    }

    private function audit(
        Request $request,
        Supplier $supplier,
        string $event,
        ?array $old,
        ?array $new
    ): void {
        AuditLog::create([
            'organization_id' => $this->organizationId($request),
            'user_id' => $request->user()->id,
            'event' => $event,
            'auditable_type' => Supplier::class,
            'auditable_id' => $supplier->id,
            'old_values' => $old,
            'new_values' => $new,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);
    }

    public function index(Request $request)
    {
        $query = $this->query($request);

        if ($request->filled('search')) {
            $search = trim($request->input('search'));

            $query->where(function ($q) use ($search) {
                $q->where('supplier_code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhere('contact_name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('tax_identifier', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        return response()->json($query->latest()->paginate(20));
    }

    public function store(Request $request)
    {
        $orgId = $this->organizationId($request);

        $data = $request->validate([
            'supplier_code' => [
                'required', 'string', 'max:40',
                Rule::unique('suppliers', 'supplier_code')
                    ->where(fn ($q) => $q->where('organization_id', $orgId)),
            ],
            'name' => ['required', 'string', 'max:180'],
            'contact_name' => ['nullable', 'string', 'max:180'],
            'email' => ['nullable', 'email', 'max:180'],
            'phone' => ['nullable', 'string', 'max:40'],
            'tax_identifier' => ['nullable', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'country' => ['nullable', 'string', 'max:100'],
            'payment_terms' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'notes' => ['nullable', 'string'],
        ]);

        $supplier = DB::transaction(function () use ($request, $data, $orgId) {
            $supplier = Supplier::create(array_merge($data, [
                'organization_id' => $orgId,
                'country' => $data['country'] ?? 'Morocco',
                'status' => $data['status'] ?? 'active',
            ]));

            $this->audit($request, $supplier, 'supplier.created', null, $this->snapshot($supplier));

            return $supplier;
        });

        return response()->json([
            'message' => 'Supplier created successfully.',
            'data' => $supplier,
        ], 201);
    }

    public function show(Request $request, string $id)
    {
        return response()->json([
            'data' => $this->query($request)->findOrFail($id),
        ]);
    }

    public function update(Request $request, string $id)
    {
        $supplier = $this->query($request)->findOrFail($id);
        $orgId = $this->organizationId($request);

        $data = $request->validate([
            'supplier_code' => [
                'sometimes', 'required', 'string', 'max:40',
                Rule::unique('suppliers', 'supplier_code')
                    ->where(fn ($q) => $q->where('organization_id', $orgId))
                    ->ignore($supplier->id),
            ],
            'name' => ['sometimes', 'required', 'string', 'max:180'],
            'contact_name' => ['sometimes', 'nullable', 'string', 'max:180'],
            'email' => ['sometimes', 'nullable', 'email', 'max:180'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'tax_identifier' => ['sometimes', 'nullable', 'string', 'max:80'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'city' => ['sometimes', 'nullable', 'string', 'max:100'],
            'country' => ['sometimes', 'nullable', 'string', 'max:100'],
            'payment_terms' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => ['sometimes', 'required', Rule::in(['active', 'inactive'])],
            'notes' => ['sometimes', 'nullable', 'string'],
        ]);

        $supplier = DB::transaction(function () use ($request, $supplier, $data) {
            $old = $this->snapshot($supplier);
            $supplier->update($data);
            $supplier->refresh();

            $this->audit($request, $supplier, 'supplier.updated', $old, $this->snapshot($supplier));

            return $supplier;
        });

        return response()->json([
            'message' => 'Supplier updated successfully.',
            'data' => $supplier,
        ]);
    }

    public function destroy(Request $request, string $id)
    {
        $supplier = $this->query($request)->findOrFail($id);

        DB::transaction(function () use ($request, $supplier) {
            $this->audit(
                $request,
                $supplier,
                'supplier.deleted',
                $this->snapshot($supplier),
                null
            );

            $supplier->delete();
        });

        return response()->noContent();
    }
}