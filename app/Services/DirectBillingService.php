<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Models\CustomerWorksite;
use App\Models\DirectBillingDocument;
use App\Models\Expense;
use App\Models\Material;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class DirectBillingService
{
    public function __construct(
        private readonly CodeGeneratorService $codeGenerator,
        private readonly CustomerInvoiceService $customerInvoiceService,
        private readonly MaterialService $materialService,
        private readonly ExpenseService $expenseService,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<DirectBillingDocument>
     */
    public function listDocuments(array $filters = []): Builder
    {
        $query = DirectBillingDocument::query()
            ->with([
                'customer.user',
                'worksite',
                'technician.user',
                'materials',
                'expenses',
                'customerInvoice',
            ]);

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $term = "%{$search}%";
            $query->where(function (Builder $q) use ($term): void {
                $q->where('title', 'like', $term)
                    ->orWhere('customer_name', 'like', $term)
                    ->orWhere('customer_phone', 'like', $term)
                    ->orWhere('quotation_number', 'like', $term)
                    ->orWhere('invoice_number', 'like', $term);
            });
        }

        $docType = trim((string) ($filters['document_type'] ?? ''));
        if ($docType === 'quotation') {
            $query->whereNotNull('quotation_number');
        } elseif ($docType === 'invoice') {
            $query->whereNotNull('invoice_number');
        }

        $customerMode = trim((string) ($filters['customer_mode'] ?? ''));
        if (in_array($customerMode, ['walk_in', 'existing'], true)) {
            $query->where('customer_mode', $customerMode);
        }

        if (! empty($filters['customer_id'])) {
            $query->where('customer_id', (int) $filters['customer_id']);
        }

        return $query->orderByDesc('issued_at')->orderByDesc('id');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createDocument(array $data, User $actor): DirectBillingDocument
    {
        $materials = $this->normalizeMaterials($data['materials'] ?? []);
        $expenses = $this->normalizeExpenses($data['expenses'] ?? []);

        if ($materials === [] && $expenses === []) {
            throw new DomainException(
                'Add at least one material or service charge / expense item.',
                'EMPTY_BILLING_ITEMS',
                422
            );
        }

        $documentType = strtolower(trim((string) ($data['document_type'] ?? 'invoice')));
        if (! in_array($documentType, ['quotation', 'invoice'], true)) {
            throw new DomainException(
                'Invalid document type. Must be quotation or invoice.',
                'INVALID_BILLING_TYPE',
                422
            );
        }

        $tz = config('app.timezone', 'Asia/Colombo');

        return DB::transaction(function () use ($data, $materials, $expenses, $documentType, $actor, $tz): DirectBillingDocument {
            $now = now($tz);
            $customerData = $this->resolveCustomerSnapshot($data);

            $quotationNumber = null;
            $quotationGeneratedAt = null;
            $invoiceNumber = null;
            $invoiceGeneratedAt = null;

            if ($documentType === 'quotation') {
                $quotationNumber = $this->codeGenerator->nextQuotationCode();
                $quotationGeneratedAt = $now;
            } else {
                $invoiceNumber = $this->codeGenerator->nextInvoiceCode();
                $invoiceGeneratedAt = $now;
            }

            $document = DirectBillingDocument::query()->create([
                'technician_id' => $actor->technicianProfile?->id,
                'created_by_user_id' => $actor->id,
                'customer_id' => $customerData['customer_id'],
                'worksite_id' => $customerData['worksite_id'],
                'customer_mode' => $customerData['customer_mode'],
                'customer_name' => $customerData['customer_name'],
                'customer_phone' => $customerData['customer_phone'],
                'customer_email' => $customerData['customer_email'],
                'customer_address' => $customerData['customer_address'],
                'title' => trim((string) ($data['title'] ?? '')) ?: ($documentType === 'quotation' ? 'Direct Quotation' : 'Direct Sale / Repair'),
                'notes' => $this->nullableTrim($data['notes'] ?? null),
                'document_type' => $documentType,
                'quotation_number' => $quotationNumber,
                'quotation_generated_at' => $quotationGeneratedAt,
                'invoice_number' => $invoiceNumber,
                'invoice_generated_at' => $invoiceGeneratedAt,
                'materials_subtotal' => 0,
                'expenses_subtotal' => 0,
                'grand_total' => 0,
                'issued_at' => $now,
            ]);

            $totals = $this->syncItems($document, $materials, $expenses, $actor);

            $document->update([
                'materials_subtotal' => $totals['materials_subtotal'],
                'expenses_subtotal' => $totals['expenses_subtotal'],
                'grand_total' => $totals['grand_total'],
            ]);

            if ($document->hasInvoice() && $document->customer_id !== null) {
                $this->customerInvoiceService->syncFromDirectBillingDocument($document->fresh(), $actor);
            }

            return $document->fresh([
                'customer.user',
                'worksite',
                'technician.user',
                'materials',
                'expenses',
                'customerInvoice',
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateDocument(DirectBillingDocument $document, array $data, User $actor): DirectBillingDocument
    {
        $materials = $this->normalizeMaterials($data['materials'] ?? []);
        $expenses = $this->normalizeExpenses($data['expenses'] ?? []);

        if ($materials === [] && $expenses === []) {
            throw new DomainException(
                'Add at least one material or service charge / expense item.',
                'EMPTY_BILLING_ITEMS',
                422
            );
        }

        return DB::transaction(function () use ($document, $data, $materials, $expenses, $actor): DirectBillingDocument {
            /** @var DirectBillingDocument $locked */
            $locked = DirectBillingDocument::query()
                ->whereKey($document->id)
                ->lockForUpdate()
                ->firstOrFail();

            $customerData = $this->resolveCustomerSnapshot($data);

            /** @var CustomerInvoice|null $existingInvoice */
            $existingInvoice = CustomerInvoice::query()
                ->where('direct_billing_document_id', $locked->id)
                ->lockForUpdate()
                ->first();

            if ($existingInvoice !== null && (float) $existingInvoice->paid_amount > 0) {
                if ((int) ($customerData['customer_id'] ?? 0) !== (int) $existingInvoice->customer_id) {
                    throw new DomainException(
                        'Cannot change the customer or switch to walk-in after payments have been recorded on this invoice.',
                        'INVOICE_HAS_PAYMENTS',
                        422
                    );
                }
            }

            $totals = $this->syncItems($locked, $materials, $expenses, $actor);

            if ($existingInvoice !== null && (float) $existingInvoice->paid_amount > $totals['grand_total']) {
                throw new DomainException(
                    'Invoice total cannot be reduced below the amount already paid ('.number_format((float) $existingInvoice->paid_amount, 2).').',
                    'TOTAL_BELOW_PAID_AMOUNT',
                    422
                );
            }

            $locked->update([
                'customer_id' => $customerData['customer_id'],
                'worksite_id' => $customerData['worksite_id'],
                'customer_mode' => $customerData['customer_mode'],
                'customer_name' => $customerData['customer_name'],
                'customer_phone' => $customerData['customer_phone'],
                'customer_email' => $customerData['customer_email'],
                'customer_address' => $customerData['customer_address'],
                'title' => trim((string) ($data['title'] ?? '')) ?: $locked->title,
                'notes' => array_key_exists('notes', $data) ? $this->nullableTrim($data['notes']) : $locked->notes,
                'materials_subtotal' => $totals['materials_subtotal'],
                'expenses_subtotal' => $totals['expenses_subtotal'],
                'grand_total' => $totals['grand_total'],
            ]);

            if ($locked->hasInvoice()) {
                if ($locked->customer_id !== null) {
                    $this->customerInvoiceService->syncFromDirectBillingDocument($locked->fresh(), $actor);
                } elseif ($existingInvoice !== null && (float) $existingInvoice->paid_amount <= 0) {
                    $existingInvoice->delete();
                }
            }

            return $locked->fresh([
                'customer.user',
                'worksite',
                'technician.user',
                'materials',
                'expenses',
                'customerInvoice',
            ]);
        });
    }

    public function generateDocumentType(DirectBillingDocument $document, string $type, User $actor): DirectBillingDocument
    {
        $normalized = strtolower(trim($type));
        if (! in_array($normalized, ['quotation', 'invoice'], true)) {
            throw new DomainException(
                'Invalid document type. Must be quotation or invoice.',
                'INVALID_BILLING_TYPE',
                422
            );
        }

        $tz = config('app.timezone', 'Asia/Colombo');

        return DB::transaction(function () use ($document, $normalized, $actor, $tz): DirectBillingDocument {
            /** @var DirectBillingDocument $locked */
            $locked = DirectBillingDocument::query()
                ->whereKey($document->id)
                ->lockForUpdate()
                ->firstOrFail();

            $now = now($tz);
            $updates = [];

            if ($normalized === 'quotation' && $locked->hasInvoice() && ! $locked->hasQuotation()) {
                throw new DomainException(
                    'Cannot create a quotation after an invoice has already been generated.',
                    'QUOTATION_BLOCKED_AFTER_INVOICE',
                    422
                );
            }

            if ($normalized === 'quotation' && ! $locked->hasQuotation()) {
                $updates['quotation_number'] = $this->codeGenerator->nextQuotationCode();
                $updates['quotation_generated_at'] = $now;
                if (! $locked->hasInvoice()) {
                    $updates['document_type'] = 'quotation';
                }
            } elseif ($normalized === 'invoice' && ! $locked->hasInvoice()) {
                $updates['invoice_number'] = $this->codeGenerator->nextInvoiceCode();
                $updates['invoice_generated_at'] = $now;
                $updates['document_type'] = 'invoice';
            }

            if ($updates !== []) {
                $locked->update($updates);
            }

            if ($normalized === 'invoice' && $locked->customer_id !== null) {
                $this->customerInvoiceService->syncFromDirectBillingDocument($locked->fresh(), $actor);
            }

            return $locked->fresh([
                'customer.user',
                'worksite',
                'technician.user',
                'materials',
                'expenses',
                'customerInvoice',
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{customer_mode: string, customer_id: ?int, worksite_id: ?int, customer_name: string, customer_phone: ?string, customer_email: ?string, customer_address: ?string}
     */
    private function resolveCustomerSnapshot(array $data): array
    {
        $mode = strtolower(trim((string) ($data['customer_mode'] ?? 'walk_in')));
        if ($mode === 'existing') {
            $customerId = (int) ($data['customer_id'] ?? 0);
            if ($customerId <= 0) {
                throw new DomainException(
                    'Select an existing customer for this document.',
                    'CUSTOMER_REQUIRED',
                    422
                );
            }

            $customer = Customer::query()->with('user')->findOrFail($customerId);
            $worksite = null;
            if (! empty($data['worksite_id'])) {
                $worksite = CustomerWorksite::query()
                    ->where('customer_id', $customer->id)
                    ->whereKey((int) $data['worksite_id'])
                    ->first();
            }

            return [
                'customer_mode' => 'existing',
                'customer_id' => $customer->id,
                'worksite_id' => $worksite?->id,
                'customer_name' => $customer->user?->name ?? 'Customer',
                'customer_phone' => $customer->user?->phone,
                'customer_email' => $customer->user?->email,
                'customer_address' => $worksite?->address_line_1 ?: $customer->billing_address,
            ];
        }

        $name = trim((string) ($data['customer_name'] ?? ''));

        return [
            'customer_mode' => 'walk_in',
            'customer_id' => null,
            'worksite_id' => null,
            'customer_name' => $name !== '' ? $name : 'Walk-in Customer',
            'customer_phone' => $this->nullableTrim($data['customer_phone'] ?? null),
            'customer_email' => $this->nullableTrim($data['customer_email'] ?? null),
            'customer_address' => $this->nullableTrim($data['customer_address'] ?? null),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $materials
     * @param  list<array<string, mixed>>  $expenses
     * @return array{materials_subtotal: float, expenses_subtotal: float, grand_total: float}
     */
    private function syncItems(
        DirectBillingDocument $document,
        array $materials,
        array $expenses,
        User $actor
    ): array {
        $document->materials()->delete();
        $document->expenses()->delete();

        $materialsSubtotal = 0.0;

        foreach ($materials as $row) {
            $materialId = ! empty($row['material_id']) ? (int) $row['material_id'] : null;
            $materialName = trim((string) ($row['material_name'] ?? ''));
            $partCode = $this->nullableTrim($row['part_code'] ?? null);
            $unit = trim((string) ($row['unit'] ?? '')) ?: 'pcs';
            $quantity = round(max(0.01, (float) ($row['quantity'] ?? 1)), 2);
            $unitCost = array_key_exists('unit_cost', $row) && $row['unit_cost'] !== null && $row['unit_cost'] !== ''
                ? round(max(0.0, (float) $row['unit_cost']), 2)
                : null;

            if ($materialId !== null) {
                $catalogMaterial = Material::query()->findOrFail($materialId);
                if ($materialName === '') {
                    $materialName = $catalogMaterial->name;
                }
                $partCode ??= $catalogMaterial->part_code;
                if (empty($row['unit'])) {
                    $unit = $catalogMaterial->default_unit ?: 'pcs';
                }
                $unitCost ??= round((float) ($catalogMaterial->default_unit_cost ?? 0), 2);
            } elseif (! empty($row['save_to_catalog']) && $materialName !== '') {
                $catalogMaterial = $this->materialService->findOrCreateByName([
                    'name' => $materialName,
                    'part_code' => $partCode,
                    'default_unit' => $unit,
                    'default_unit_cost' => $unitCost ?? 0.0,
                ], $actor);
                $materialId = $catalogMaterial->id;
                $materialName = $catalogMaterial->name;
                $partCode ??= $catalogMaterial->part_code;
            }

            if ($materialName === '') {
                continue;
            }

            $finalUnitCost = $unitCost ?? 0.0;
            $lineTotal = round($quantity * $finalUnitCost, 2);
            $materialsSubtotal += $lineTotal;

            $document->materials()->create([
                'material_id' => $materialId,
                'material_name' => $materialName,
                'part_code' => $partCode,
                'quantity' => $quantity,
                'unit' => $unit,
                'unit_cost' => $finalUnitCost,
                'line_total' => $lineTotal,
                'notes' => $this->nullableTrim($row['notes'] ?? null),
            ]);
        }

        $expensesSubtotal = 0.0;

        foreach ($expenses as $row) {
            $expenseId = ! empty($row['expense_id']) ? (int) $row['expense_id'] : null;
            $expenseName = trim((string) ($row['expense_name'] ?? ''));
            $price = array_key_exists('price', $row) && $row['price'] !== null && $row['price'] !== ''
                ? round(max(0.0, (float) $row['price']), 2)
                : null;

            if ($expenseId !== null) {
                $catalogExpense = Expense::query()->findOrFail($expenseId);
                if ($expenseName === '') {
                    $expenseName = $catalogExpense->name;
                }
                $price ??= round((float) ($catalogExpense->default_price ?? 0), 2);
            } elseif (! empty($row['save_to_catalog']) && $expenseName !== '') {
                $catalogExpense = $this->expenseService->findOrCreateByName([
                    'name' => $expenseName,
                    'default_price' => $price ?? 0.0,
                ], $actor);
                $expenseId = $catalogExpense->id;
                $expenseName = $catalogExpense->name;
            }

            if ($expenseName === '') {
                continue;
            }

            $finalPrice = $price ?? 0.0;
            $expensesSubtotal += $finalPrice;

            $document->expenses()->create([
                'expense_id' => $expenseId,
                'expense_name' => $expenseName,
                'price' => $finalPrice,
                'notes' => $this->nullableTrim($row['notes'] ?? null),
            ]);
        }

        $materialsSubtotal = round($materialsSubtotal, 2);
        $expensesSubtotal = round($expensesSubtotal, 2);

        return [
            'materials_subtotal' => $materialsSubtotal,
            'expenses_subtotal' => $expensesSubtotal,
            'grand_total' => round($materialsSubtotal + $expensesSubtotal, 2),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function normalizeMaterials(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $items = [];
        foreach ($raw as $row) {
            if (! is_array($row)) {
                continue;
            }
            $hasId = ! empty($row['material_id']);
            $hasName = trim((string) ($row['material_name'] ?? '')) !== '';
            if (! $hasId && ! $hasName) {
                continue;
            }
            $items[] = $row;
        }

        return $items;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function normalizeExpenses(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $items = [];
        foreach ($raw as $row) {
            if (! is_array($row)) {
                continue;
            }
            $hasId = ! empty($row['expense_id']);
            $hasName = trim((string) ($row['expense_name'] ?? '')) !== '';
            if (! $hasId && ! $hasName) {
                continue;
            }
            $items[] = $row;
        }

        return $items;
    }

    private function nullableTrim(mixed $value): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed === '' ? null : $trimmed;
    }
}
