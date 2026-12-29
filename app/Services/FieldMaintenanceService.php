<?php

namespace App\Services;

use App\Enums\ComplaintStatus;
use App\Enums\NotificationEventType;
use App\Enums\ServiceVisitStatus;
use App\Enums\TechnicianDutyStatus;
use App\Exceptions\DomainException;
use App\Models\Complaint;
use App\Models\ComplaintMaterial;
use App\Models\Expense;
use App\Models\Material;
use App\Models\ServiceReport;
use App\Models\ServiceReportAttachment;
use App\Models\ServiceReportExpense;
use App\Models\ServiceReportMaterial;
use App\Models\ServiceVisit;
use App\Models\Technician;
use App\Models\User;
use App\Notifications\ComplaintActivityNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FieldMaintenanceService
{
    public function __construct(
        private readonly CodeGeneratorService $codeGenerator,
        private readonly StorageService $storageService,
        private readonly ComplaintService $complaintService,
        private readonly LocationTrackingService $trackingService,
        private readonly NotificationDispatchService $notifier,
        private readonly MaterialService $materialService,
        private readonly ExpenseService $expenseService,
        private readonly CustomerInvoiceService $customerInvoiceService,
    ) {}

    public function markEnRoute(
        ServiceVisit $visit,
        User $actor,
        ?float $latitude = null,
        ?float $longitude = null
    ): ServiceVisit {
        $tz = config('app.timezone', 'Asia/Colombo');

        return DB::transaction(function () use ($visit, $actor, $tz): ServiceVisit {
            /** @var ServiceVisit $locked */
            $locked = ServiceVisit::query()->with(['complaint.customer.user', 'technician'])->whereKey($visit->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== ServiceVisitStatus::Scheduled) {
                throw new DomainException(
                    'Only scheduled visits can be marked as On The Way.',
                    'INVALID_VISIT_TRANSITION',
                    422
                );
            }

            $now = now($tz);
            $locked->update([
                'status' => ServiceVisitStatus::EnRoute,
                'en_route_at' => $now,
            ]);

            $this->appendProgressEntry($locked, $actor, 'Technician marked On The Way to worksite.');

            if ($locked->complaint?->customer?->user) {
                $this->notifier->sendToUser(
                    $locked->complaint->customer->user,
                    NotificationEventType::TechnicianOnTheWay,
                    "Technician On The Way: {$locked->visit_number}",
                    "{$actor->name} is now en route to {$locked->worksite?->site_name} for {$locked->complaint->complaint_number}.",
                    ['complaint_id' => $locked->complaint->id, 'complaint_number' => $locked->complaint->complaint_number, 'service_visit_id' => $locked->id],
                    "tech_en_route:{$locked->id}"
                );
            }

            return $locked->fresh(['complaint', 'worksite', 'technician.user']);
        });
    }

    public function markArrived(
        ServiceVisit $visit,
        User $actor,
        ?float $latitude = null,
        ?float $longitude = null
    ): ServiceVisit {
        $tz = config('app.timezone', 'Asia/Colombo');

        return DB::transaction(function () use ($visit, $actor, $latitude, $longitude, $tz): ServiceVisit {
            /** @var ServiceVisit $locked */
            $locked = ServiceVisit::query()->with(['complaint.customer.user'])->whereKey($visit->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [ServiceVisitStatus::Scheduled, ServiceVisitStatus::EnRoute], true)) {
                throw new DomainException(
                    'Visit cannot be marked as Arrived from '.$locked->status->label().'.',
                    'INVALID_VISIT_TRANSITION',
                    422
                );
            }

            $now = now($tz);
            $locked->update([
                'status' => ServiceVisitStatus::Arrived,
                'en_route_at' => $locked->en_route_at ?? $now,
                'arrived_at' => $now,
                'check_in_latitude' => $latitude ?? $locked->check_in_latitude,
                'check_in_longitude' => $longitude ?? $locked->check_in_longitude,
            ]);

            $this->appendProgressEntry($locked, $actor, 'Technician arrived at worksite.');

            if ($locked->complaint?->customer?->user) {
                $this->notifier->sendToUser(
                    $locked->complaint->customer->user,
                    NotificationEventType::TechnicianArrived,
                    "Technician Arrived: {$locked->visit_number}",
                    "{$actor->name} arrived at {$locked->worksite?->site_name}.",
                    ['complaint_id' => $locked->complaint->id, 'complaint_number' => $locked->complaint->complaint_number, 'service_visit_id' => $locked->id],
                    "tech_arrived:{$locked->id}"
                );
            }

            return $locked->fresh(['complaint', 'worksite', 'technician.user']);
        });
    }

    public function startJob(ServiceVisit $visit, User $actor): ServiceVisit
    {
        $tz = config('app.timezone', 'Asia/Colombo');

        return DB::transaction(function () use ($visit, $actor, $tz): ServiceVisit {
            /** @var ServiceVisit $locked */
            $locked = ServiceVisit::query()->with(['complaint', 'technician'])->whereKey($visit->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [ServiceVisitStatus::Arrived, ServiceVisitStatus::EnRoute, ServiceVisitStatus::Scheduled], true)) {
                throw new DomainException(
                    'Job cannot be started from status '.$locked->status->label().'.',
                    'INVALID_VISIT_TRANSITION',
                    422
                );
            }

            $now = now($tz);
            $locked->update([
                'status' => ServiceVisitStatus::InProgress,
                'en_route_at' => $locked->en_route_at ?? $now,
                'arrived_at' => $locked->arrived_at ?? $now,
                'started_at' => $now,
            ]);

            if ($locked->technician) {
                $locked->technician->update(['duty_status' => TechnicianDutyStatus::Busy]);
            }

            $this->appendProgressEntry($locked, $actor, 'Field maintenance work started.');

            if (
                $locked->complaint
                && $locked->complaint->current_status !== ComplaintStatus::InProgress
                && $locked->complaint->current_status?->canTransitionTo(ComplaintStatus::InProgress)
            ) {
                $this->complaintService->transitionStatus(
                    $locked->complaint,
                    ComplaintStatus::InProgress,
                    $actor,
                    "Field work started under visit {$locked->visit_number}."
                );
            }

            if ($locked->complaint?->customer?->user) {
                $this->notifier->sendToUser(
                    $locked->complaint->customer->user,
                    NotificationEventType::MaintenanceStarted,
                    "Maintenance Started: {$locked->visit_number}",
                    "{$actor->name} started field maintenance for {$locked->complaint->complaint_number}.",
                    ['complaint_id' => $locked->complaint->id, 'complaint_number' => $locked->complaint->complaint_number, 'service_visit_id' => $locked->id],
                    "maint_started:{$locked->id}"
                );
            }

            return $locked->fresh(['complaint', 'worksite', 'technician.user']);
        });
    }

    public function addProgressUpdate(ServiceVisit $visit, User $actor, string $note): ServiceVisit
    {
        return DB::transaction(function () use ($visit, $actor, $note): ServiceVisit {
            /** @var ServiceVisit $locked */
            $locked = ServiceVisit::query()->whereKey($visit->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [ServiceVisitStatus::Arrived, ServiceVisitStatus::InProgress], true)) {
                throw new DomainException(
                    'Progress updates can only be recorded after arrival or while the job is in progress.',
                    'INVALID_VISIT_STATE',
                    422
                );
            }

            $this->appendProgressEntry($locked, $actor, trim($note));

            return $locked->fresh();
        });
    }

    /**
     * @param  array<int, UploadedFile>  $files
     * @return Collection<int, ServiceReportAttachment>
     */
    public function uploadPhotos(
        ServiceVisit $visit,
        User $uploader,
        string $category,
        array $files,
        ?string $caption = null
    ): Collection {
        if (! in_array($category, ['before', 'after', 'other'], true)) {
            throw new DomainException('Invalid photo category.', 'INVALID_PHOTO_CATEGORY', 422);
        }

        if ($visit->status === ServiceVisitStatus::Cancelled) {
            throw new DomainException('Cannot upload photos to a cancelled visit.', 'VISIT_CANCELLED', 422);
        }

        $reportId = $visit->report?->id;
        $created = collect();

        foreach ($files as $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }

            $ext = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: '');
            if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                throw new DomainException('Only image files (JPG, PNG, WEBP) are allowed for visit photos.', 'INVALID_PHOTO_TYPE', 422);
            }

            $meta = $this->storageService->storePrivate($file, "service-reports/{$visit->id}/{$category}");

            $created->push(ServiceReportAttachment::query()->create([
                'service_visit_id' => $visit->id,
                'service_report_id' => $reportId,
                'uploaded_by_user_id' => $uploader->id,
                'photo_category' => $category,
                'disk' => $meta['disk'],
                'file_path' => $meta['file_path'],
                'original_name' => $meta['original_name'],
                'mime_type' => $meta['mime_type'],
                'file_size_bytes' => $meta['file_size_bytes'],
                'caption' => $caption,
            ]));
        }

        return $created;
    }

    public function streamPhoto(ServiceReportAttachment $attachment): StreamedResponse
    {
        return $this->storageService->streamPrivate($attachment->file_path, $attachment->original_name);
    }

    public function deletePhoto(ServiceReportAttachment $attachment): void
    {
        $this->storageService->delete($attachment->disk, $attachment->file_path);
        $attachment->delete();
    }

    public function addMaterial(ServiceVisit $visit, array $data, ?User $actor = null): ServiceReportMaterial
    {
        if (in_array($visit->status, [ServiceVisitStatus::Cancelled, ServiceVisitStatus::NoShow], true)) {
            throw new DomainException('Cannot add materials to a cancelled or no-show visit.', 'INVALID_VISIT_STATE', 422);
        }

        return DB::transaction(function () use ($visit, $data, $actor): ServiceReportMaterial {
            $materialId = ! empty($data['material_id']) ? (int) $data['material_id'] : null;
            $materialName = isset($data['material_name']) ? trim((string) $data['material_name']) : '';
            $partCode = isset($data['part_code']) && trim((string) $data['part_code']) !== '' ? trim((string) $data['part_code']) : null;
            $unit = isset($data['unit']) && trim((string) $data['unit']) !== '' ? trim((string) $data['unit']) : null;
            $hasExplicitUnitCost = array_key_exists('unit_cost', $data) && $data['unit_cost'] !== null && $data['unit_cost'] !== '';
            $unitCost = $hasExplicitUnitCost ? (float) $data['unit_cost'] : null;

            if ($materialId !== null) {
                $catalogMaterial = Material::query()->findOrFail($materialId);
                $materialName = $catalogMaterial->name;
                $partCode ??= $catalogMaterial->part_code;
                $unit ??= $catalogMaterial->default_unit ?: 'pcs';
                $unitCost ??= $catalogMaterial->default_unit_cost !== null ? (float) $catalogMaterial->default_unit_cost : 0.0;
            } elseif (! empty($data['save_to_catalog']) && $materialName !== '') {
                $catalogMaterial = $this->materialService->findOrCreateByName([
                    'name' => $materialName,
                    'part_code' => $partCode,
                    'default_unit' => $unit ?? 'pcs',
                    'default_unit_cost' => $unitCost ?? 0.0,
                ], $actor);

                $materialId = $catalogMaterial->id;
                $materialName = $catalogMaterial->name;
                $partCode ??= $catalogMaterial->part_code;
                $unit ??= $catalogMaterial->default_unit ?: 'pcs';
            }

            $quantity = (float) ($data['quantity'] ?? 1);
            $resolvedUnit = $unit ?? 'pcs';
            $resolvedUnitCost = $unitCost ?? 0.0;
            $totalCost = round($quantity * $resolvedUnitCost, 2);
            $notes = isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null;

            $reportMaterial = ServiceReportMaterial::query()->create([
                'service_visit_id' => $visit->id,
                'service_report_id' => $visit->report?->id,
                'material_id' => $materialId,
                'material_name' => $materialName,
                'part_code' => $partCode,
                'quantity' => $quantity,
                'unit' => $resolvedUnit,
                'unit_cost' => $resolvedUnitCost,
                'notes' => $notes,
            ]);

            if ($visit->complaint_id !== null) {
                ComplaintMaterial::query()->create([
                    'complaint_id' => $visit->complaint_id,
                    'service_visit_id' => $visit->id,
                    'service_report_id' => $visit->report?->id,
                    'service_report_material_id' => $reportMaterial->id,
                    'material_id' => $materialId,
                    'material_name' => $materialName,
                    'part_code' => $partCode,
                    'quantity' => $quantity,
                    'unit' => $resolvedUnit,
                    'unit_cost' => $resolvedUnitCost,
                    'total_cost' => $totalCost,
                    'notes' => $notes,
                    'created_by_user_id' => $actor?->id,
                ]);
            }

            if ($visit->report !== null) {
                $visit->report->touch();
                if ($visit->report->hasInvoice()) {
                    $this->customerInvoiceService->syncFromServiceReport($visit->report, $actor);
                }
            }

            return $reportMaterial;
        });
    }

    public function updateMaterial(ServiceReportMaterial $material, array $data, ?User $actor = null): ServiceReportMaterial
    {
        return DB::transaction(function () use ($material, $data, $actor): ServiceReportMaterial {
            $materialId = array_key_exists('material_id', $data)
                ? (! empty($data['material_id']) ? (int) $data['material_id'] : null)
                : $material->material_id;
            $materialName = array_key_exists('material_name', $data)
                ? trim((string) $data['material_name'])
                : (string) $material->material_name;
            $partCode = array_key_exists('part_code', $data)
                ? (trim((string) $data['part_code']) !== '' ? trim((string) $data['part_code']) : null)
                : $material->part_code;
            $unit = array_key_exists('unit', $data)
                ? (trim((string) $data['unit']) !== '' ? trim((string) $data['unit']) : null)
                : $material->unit;
            $hasExplicitUnitCost = array_key_exists('unit_cost', $data) && $data['unit_cost'] !== null && $data['unit_cost'] !== '';
            $unitCost = $hasExplicitUnitCost ? (float) $data['unit_cost'] : null;

            if ($materialId !== null && ($materialName === '' || $materialId !== $material->material_id)) {
                $catalogMaterial = Material::query()->findOrFail($materialId);
                if ($materialName === '' || ! array_key_exists('material_name', $data)) {
                    $materialName = $catalogMaterial->name;
                }
                $partCode ??= $catalogMaterial->part_code;
                $unit ??= $catalogMaterial->default_unit ?: 'pcs';
                $unitCost ??= $catalogMaterial->default_unit_cost !== null ? (float) $catalogMaterial->default_unit_cost : 0.0;
            } elseif (! empty($data['save_to_catalog']) && $materialName !== '') {
                $catalogMaterial = $this->materialService->findOrCreateByName([
                    'name' => $materialName,
                    'part_code' => $partCode,
                    'default_unit' => $unit ?? 'pcs',
                    'default_unit_cost' => $unitCost ?? (float) ($material->unit_cost ?? 0.0),
                ], $actor);

                $materialId = $catalogMaterial->id;
                $materialName = $catalogMaterial->name;
                $partCode ??= $catalogMaterial->part_code;
                $unit ??= $catalogMaterial->default_unit ?: 'pcs';
            }

            if ($materialName === '') {
                throw new DomainException('Material name is required.', 'MATERIAL_NAME_REQUIRED', 422);
            }

            $quantity = array_key_exists('quantity', $data) && $data['quantity'] !== null && $data['quantity'] !== ''
                ? (float) $data['quantity']
                : (float) $material->quantity;
            $resolvedUnit = $unit ?? $material->unit ?? 'pcs';
            $resolvedUnitCost = $unitCost ?? (float) ($material->unit_cost ?? 0.0);
            $totalCost = round($quantity * $resolvedUnitCost, 2);
            $notes = array_key_exists('notes', $data)
                ? (trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null)
                : $material->notes;

            $material->update([
                'material_id' => $materialId,
                'material_name' => $materialName,
                'part_code' => $partCode,
                'quantity' => $quantity,
                'unit' => $resolvedUnit,
                'unit_cost' => $resolvedUnitCost,
                'notes' => $notes,
            ]);

            ComplaintMaterial::query()
                ->where('service_report_material_id', $material->id)
                ->update([
                    'material_id' => $materialId,
                    'material_name' => $materialName,
                    'part_code' => $partCode,
                    'quantity' => $quantity,
                    'unit' => $resolvedUnit,
                    'unit_cost' => $resolvedUnitCost,
                    'total_cost' => $totalCost,
                    'notes' => $notes,
                ]);

            if ($material->serviceReport !== null) {
                $material->serviceReport->touch();
                if ($material->serviceReport->hasInvoice()) {
                    $this->customerInvoiceService->syncFromServiceReport($material->serviceReport, $actor);
                }
            }

            return $material->fresh();
        });
    }

    public function removeMaterial(ServiceReportMaterial $material): void
    {
        DB::transaction(function () use ($material): void {
            $report = $material->serviceReport;
            ComplaintMaterial::query()
                ->where('service_report_material_id', $material->id)
                ->delete();
            $material->delete();
            if ($report !== null) {
                $report->touch();
                if ($report->hasInvoice()) {
                    $this->customerInvoiceService->syncFromServiceReport($report);
                }
            }
        });
    }

    public function addExpense(ServiceVisit $visit, array $data, ?User $actor = null): ServiceReportExpense
    {
        if (in_array($visit->status, [ServiceVisitStatus::Cancelled, ServiceVisitStatus::NoShow], true)) {
            throw new DomainException('Cannot add expenses to a cancelled or no-show visit.', 'INVALID_VISIT_STATE', 422);
        }

        return DB::transaction(function () use ($visit, $data, $actor): ServiceReportExpense {
            $expenseId = ! empty($data['expense_id']) ? (int) $data['expense_id'] : null;
            $expenseName = isset($data['expense_name']) ? trim((string) $data['expense_name']) : '';
            $hasExplicitPrice = array_key_exists('price', $data) && $data['price'] !== null && $data['price'] !== '';
            $price = $hasExplicitPrice ? (float) $data['price'] : null;

            if ($expenseId !== null) {
                $catalogExpense = Expense::query()->findOrFail($expenseId);
                $expenseName = $catalogExpense->name;
                $price ??= $catalogExpense->default_price !== null ? (float) $catalogExpense->default_price : 0.0;
            } elseif (! empty($data['save_to_catalog']) && $expenseName !== '') {
                $catalogExpense = $this->expenseService->findOrCreateByName([
                    'name' => $expenseName,
                    'default_price' => $price ?? 0.0,
                ], $actor);

                $expenseId = $catalogExpense->id;
                $expenseName = $catalogExpense->name;
            }

            if ($expenseName === '') {
                throw new DomainException('Expense name is required.', 'EXPENSE_NAME_REQUIRED', 422);
            }

            $notes = isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null;

            $expense = ServiceReportExpense::query()->create([
                'service_visit_id' => $visit->id,
                'service_report_id' => $visit->report?->id,
                'expense_id' => $expenseId,
                'expense_name' => $expenseName,
                'price' => round($price ?? 0.0, 2),
                'notes' => $notes,
            ]);

            if ($visit->report !== null) {
                $visit->report->touch();
                if ($visit->report->hasInvoice()) {
                    $this->customerInvoiceService->syncFromServiceReport($visit->report, $actor);
                }
            }

            return $expense;
        });
    }

    public function updateExpense(ServiceReportExpense $expense, array $data, ?User $actor = null): ServiceReportExpense
    {
        return DB::transaction(function () use ($expense, $data, $actor): ServiceReportExpense {
            $expenseId = array_key_exists('expense_id', $data)
                ? (! empty($data['expense_id']) ? (int) $data['expense_id'] : null)
                : $expense->expense_id;
            $expenseName = array_key_exists('expense_name', $data)
                ? trim((string) $data['expense_name'])
                : (string) $expense->expense_name;
            $hasExplicitPrice = array_key_exists('price', $data) && $data['price'] !== null && $data['price'] !== '';
            $price = $hasExplicitPrice ? (float) $data['price'] : null;

            if ($expenseId !== null && ($expenseName === '' || $expenseId !== $expense->expense_id)) {
                $catalogExpense = Expense::query()->findOrFail($expenseId);
                if ($expenseName === '' || ! array_key_exists('expense_name', $data)) {
                    $expenseName = $catalogExpense->name;
                }
                $price ??= $catalogExpense->default_price !== null ? (float) $catalogExpense->default_price : 0.0;
            } elseif (! empty($data['save_to_catalog']) && $expenseName !== '') {
                $catalogExpense = $this->expenseService->findOrCreateByName([
                    'name' => $expenseName,
                    'default_price' => $price ?? (float) $expense->price,
                ], $actor);

                $expenseId = $catalogExpense->id;
                $expenseName = $catalogExpense->name;
            }

            if ($expenseName === '') {
                throw new DomainException('Expense name is required.', 'EXPENSE_NAME_REQUIRED', 422);
            }

            $notes = array_key_exists('notes', $data)
                ? (trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null)
                : $expense->notes;

            $expense->update([
                'expense_id' => $expenseId,
                'expense_name' => $expenseName,
                'price' => round($price ?? (float) $expense->price, 2),
                'notes' => $notes,
            ]);

            if ($expense->serviceReport !== null) {
                $expense->serviceReport->touch();
                if ($expense->serviceReport->hasInvoice()) {
                    $this->customerInvoiceService->syncFromServiceReport($expense->serviceReport, $actor);
                }
            }

            return $expense->fresh();
        });
    }

    public function removeExpense(ServiceReportExpense $expense): void
    {
        $report = $expense->serviceReport;
        $expense->delete();
        if ($report !== null) {
            $report->touch();
            if ($report->hasInvoice()) {
                $this->customerInvoiceService->syncFromServiceReport($report);
            }
        }
    }

    public function generateBillingDocument(ServiceReport $report, string $type, User $actor): ServiceReport
    {
        $normalized = strtolower(trim($type));
        if (! in_array($normalized, ['quotation', 'invoice'], true)) {
            throw new DomainException('Invalid billing document type. Must be quotation or invoice.', 'INVALID_BILLING_TYPE', 422);
        }

        $tz = config('app.timezone', 'Asia/Colombo');

        return DB::transaction(function () use ($report, $normalized, $actor, $tz): ServiceReport {
            /** @var ServiceReport $locked */
            $locked = ServiceReport::query()
                ->whereKey($report->id)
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
                $quotationNumber = $this->codeGenerator->nextQuotationCode();
                $updates['quotation_number'] = $quotationNumber;
                $updates['quotation_generated_at'] = $now;
                if (! $locked->hasInvoice()) {
                    $updates['billing_document_type'] = 'quotation';
                    $updates['billing_document_number'] = $quotationNumber;
                    $updates['billing_document_generated_at'] = $now;
                }
            } elseif ($normalized === 'invoice' && ! $locked->hasInvoice()) {
                $invoiceNumber = $this->codeGenerator->nextInvoiceCode();
                $updates['invoice_number'] = $invoiceNumber;
                $updates['invoice_generated_at'] = $now;
                // Keep legacy single-document columns aligned with invoice when both exist
                $updates['billing_document_type'] = 'invoice';
                $updates['billing_document_number'] = $invoiceNumber;
                $updates['billing_document_generated_at'] = $now;
            }

            if ($updates !== []) {
                $locked->update($updates);
            }

            if ($normalized === 'invoice') {
                $this->customerInvoiceService->syncFromServiceReport($locked->fresh(), $actor);
            }

            return $locked->fresh([
                'serviceVisit.worksite',
                'serviceVisit.complaint.customer.user',
                'technician.user',
                'attachments',
                'materials',
                'expenses',
            ]);
        });
    }

    /**
     * Atomically replace/sync a ServiceReport's used materials and other expenses.
     *
     * @param  array<int, array<string, mixed>>  $materials
     * @param  array<int, array<string, mixed>>  $expenses
     */
    public function syncBillingItems(
        ServiceReport $report,
        array $materials,
        array $expenses,
        ?User $actor = null
    ): ServiceReport {
        return DB::transaction(function () use ($report, $materials, $expenses, $actor): ServiceReport {
            /** @var ServiceReport $lockedReport */
            $lockedReport = ServiceReport::query()
                ->with(['serviceVisit'])
                ->whereKey($report->id)
                ->lockForUpdate()
                ->firstOrFail();

            $visit = $lockedReport->serviceVisit;
            if ($visit === null) {
                throw new DomainException('Service visit not found for this report.', 'VISIT_NOT_FOUND', 404);
            }

            $existingMaterials = ServiceReportMaterial::query()
                ->where(function ($q) use ($lockedReport, $visit): void {
                    $q->where('service_report_id', $lockedReport->id)
                        ->orWhere('service_visit_id', $visit->id);
                })
                ->get()
                ->keyBy('id');

            $keptMaterialIds = [];
            foreach ($materials as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $hasIdentity = ! empty($row['material_id']) || (isset($row['material_name']) && trim((string) $row['material_name']) !== '');
                if (! $hasIdentity) {
                    continue;
                }

                $rowId = ! empty($row['id']) ? (int) $row['id'] : null;
                if ($rowId !== null && $existingMaterials->has($rowId)) {
                    $updated = $this->updateMaterial($existingMaterials->get($rowId), $row, $actor);
                    if ($updated->service_report_id !== $lockedReport->id) {
                        $updated->update(['service_report_id' => $lockedReport->id]);
                    }
                    $keptMaterialIds[] = $updated->id;
                } else {
                    $created = $this->addMaterial($visit, $row, $actor);
                    if ($created->service_report_id !== $lockedReport->id) {
                        $created->update(['service_report_id' => $lockedReport->id]);
                        ComplaintMaterial::query()
                            ->where('service_report_material_id', $created->id)
                            ->update(['service_report_id' => $lockedReport->id]);
                    }
                    $keptMaterialIds[] = $created->id;
                }
            }

            foreach ($existingMaterials as $existing) {
                if (! in_array($existing->id, $keptMaterialIds, true)) {
                    $this->removeMaterial($existing);
                }
            }

            $existingExpenses = ServiceReportExpense::query()
                ->where(function ($q) use ($lockedReport, $visit): void {
                    $q->where('service_report_id', $lockedReport->id)
                        ->orWhere('service_visit_id', $visit->id);
                })
                ->get()
                ->keyBy('id');

            $keptExpenseIds = [];
            foreach ($expenses as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $hasIdentity = ! empty($row['expense_id']) || (isset($row['expense_name']) && trim((string) $row['expense_name']) !== '');
                if (! $hasIdentity) {
                    continue;
                }

                $rowId = ! empty($row['id']) ? (int) $row['id'] : null;
                if ($rowId !== null && $existingExpenses->has($rowId)) {
                    $updated = $this->updateExpense($existingExpenses->get($rowId), $row, $actor);
                    if ($updated->service_report_id !== $lockedReport->id) {
                        $updated->update(['service_report_id' => $lockedReport->id]);
                    }
                    $keptExpenseIds[] = $updated->id;
                } else {
                    $created = $this->addExpense($visit, $row, $actor);
                    if ($created->service_report_id !== $lockedReport->id) {
                        $created->update(['service_report_id' => $lockedReport->id]);
                    }
                    $keptExpenseIds[] = $created->id;
                }
            }

            foreach ($existingExpenses as $existing) {
                if (! in_array($existing->id, $keptExpenseIds, true)) {
                    $this->removeExpense($existing);
                }
            }

            $lockedReport->touch();

            $freshReport = $lockedReport->fresh([
                'serviceVisit.worksite',
                'serviceVisit.complaint.customer.user',
                'technician.user',
                'attachments',
                'materials',
                'expenses',
            ]);

            if ($freshReport->hasInvoice()) {
                $this->customerInvoiceService->syncFromServiceReport($freshReport, $actor);
            }

            return $freshReport;
        });
    }

    /**
     * Complete the field job and persist the structured Service Report.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, UploadedFile>  $beforePhotos
     * @param  array<int, UploadedFile>  $afterPhotos
     */
    public function completeJobAndSubmitReport(
        ServiceVisit $visit,
        User $actor,
        array $data,
        array $beforePhotos = [],
        array $afterPhotos = [],
        ?UploadedFile $signatureFile = null
    ): ServiceReport {
        $tz = config('app.timezone', 'Asia/Colombo');

        return DB::transaction(function () use ($visit, $actor, $data, $beforePhotos, $afterPhotos, $signatureFile, $tz): ServiceReport {
            /** @var ServiceVisit $lockedVisit */
            $lockedVisit = ServiceVisit::query()
                ->with(['complaint.customer.user', 'technician', 'report'])
                ->whereKey($visit->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedVisit->status !== ServiceVisitStatus::InProgress) {
                throw new DomainException(
                    'Job must be In Progress before completing and submitting the service report.',
                    'VISIT_NOT_IN_PROGRESS',
                    422
                );
            }

            if ($lockedVisit->report !== null) {
                throw new DomainException(
                    'A service report has already been submitted for this visit.',
                    'REPORT_ALREADY_SUBMITTED',
                    422
                );
            }

            $now = now($tz);

            if ($beforePhotos !== []) {
                $this->uploadPhotos($lockedVisit, $actor, 'before', $beforePhotos);
            }

            if ($afterPhotos !== []) {
                $this->uploadPhotos($lockedVisit, $actor, 'after', $afterPhotos);
            }

            if (! empty($data['materials']) && is_array($data['materials'])) {
                foreach ($data['materials'] as $materialRow) {
                    if (! empty($materialRow['material_name'])) {
                        $this->addMaterial($lockedVisit, $materialRow, $actor);
                    }
                }
            }

            if (! empty($data['expenses']) && is_array($data['expenses'])) {
                foreach ($data['expenses'] as $expenseRow) {
                    if (! empty($expenseRow['expense_name']) && isset($expenseRow['price']) && $expenseRow['price'] !== '') {
                        $this->addExpense($lockedVisit, $expenseRow, $actor);
                    }
                }
            }

            $signaturePath = $this->storeCustomerSignature($lockedVisit, $signatureFile, $data['customer_signature_data'] ?? null);

            $rawDocType = strtolower(trim((string) ($data['billing_document_type'] ?? '')));
            $billingDocumentType = in_array($rawDocType, ['quotation', 'invoice'], true) ? $rawDocType : null;

            if ($billingDocumentType !== null) {
                $hasMaterials = ServiceReportMaterial::query()->where('service_visit_id', $lockedVisit->id)->exists();
                $hasExpenses = ServiceReportExpense::query()->where('service_visit_id', $lockedVisit->id)->exists();
                if (! $hasMaterials && ! $hasExpenses) {
                    throw new DomainException(
                        'Add at least one material or expense before generating a quotation or invoice.',
                        'BILLING_ITEMS_REQUIRED',
                        422
                    );
                }
            }

            $billingDocumentNumber = match ($billingDocumentType) {
                'quotation' => $this->codeGenerator->nextQuotationCode(),
                'invoice' => $this->codeGenerator->nextInvoiceCode(),
                default => null,
            };

            $report = ServiceReport::query()->create([
                'report_number' => $this->codeGenerator->nextReportCode(),
                'service_visit_id' => $lockedVisit->id,
                'technician_id' => $lockedVisit->technician_id,
                'technician_name_snapshot' => $lockedVisit->technician?->user?->name ?? $actor->name,
                'problem_description' => trim((string) ($data['problem_description'] ?? $lockedVisit->complaint?->description ?? '')),
                'diagnosis' => isset($data['diagnosis']) ? trim((string) $data['diagnosis']) : null,
                'work_performed' => trim((string) $data['work_performed']),
                'problems_identified' => isset($data['problems_identified']) ? trim((string) $data['problems_identified']) : null,
                'replaced_equipment' => isset($data['replaced_equipment']) ? trim((string) $data['replaced_equipment']) : null,
                'recommendations' => isset($data['recommendations']) ? trim((string) $data['recommendations']) : null,
                'additional_notes' => isset($data['additional_notes']) ? trim((string) $data['additional_notes']) : null,
                'resolution_outcome' => $data['resolution_outcome'] ?? 'resolved',
                'requires_follow_up' => (bool) ($data['requires_follow_up'] ?? false),
                'customer_representative_name' => $data['customer_representative_name'] ?? null,
                'customer_representative_phone' => $data['customer_representative_phone'] ?? null,
                'customer_signature_path' => $signaturePath,
                'signed_at' => $signaturePath ? $now : null,
                'submitted_at' => $now,
                'billing_document_type' => $billingDocumentType,
                'billing_document_number' => $billingDocumentNumber,
                'billing_document_generated_at' => $billingDocumentType ? $now : null,
                'quotation_number' => $billingDocumentType === 'quotation' ? $billingDocumentNumber : null,
                'quotation_generated_at' => $billingDocumentType === 'quotation' ? $now : null,
                'invoice_number' => $billingDocumentType === 'invoice' ? $billingDocumentNumber : null,
                'invoice_generated_at' => $billingDocumentType === 'invoice' ? $now : null,
            ]);

            ServiceReportAttachment::query()
                ->where('service_visit_id', $lockedVisit->id)
                ->update(['service_report_id' => $report->id]);

            ServiceReportMaterial::query()
                ->where('service_visit_id', $lockedVisit->id)
                ->update(['service_report_id' => $report->id]);

            ServiceReportExpense::query()
                ->where('service_visit_id', $lockedVisit->id)
                ->update(['service_report_id' => $report->id]);

            ComplaintMaterial::query()
                ->where('service_visit_id', $lockedVisit->id)
                ->update(['service_report_id' => $report->id]);

            $lockedVisit->update([
                'status' => ServiceVisitStatus::Completed,
                'completed_at' => $now,
                'check_out_latitude' => $data['check_out_latitude'] ?? $lockedVisit->check_out_latitude,
                'check_out_longitude' => $data['check_out_longitude'] ?? $lockedVisit->check_out_longitude,
            ]);

            $this->trackingService->endActiveSessionsForVisit($lockedVisit);

            $this->appendProgressEntry($lockedVisit, $actor, "Completed job and submitted Service Report {$report->report_number}.");

            if ($lockedVisit->technician instanceof Technician) {
                $lockedVisit->technician->update(['duty_status' => TechnicianDutyStatus::Available]);
            }

            $complaint = $lockedVisit->complaint;
            if ($complaint instanceof Complaint) {
                $this->complaintService->transitionStatus(
                    $complaint,
                    ComplaintStatus::CompletedAwaitingConfirmation,
                    $actor,
                    "Service Report {$report->report_number} submitted. Awaiting customer confirmation.",
                    ['service_report_id' => $report->id, 'service_visit_id' => $lockedVisit->id]
                );

                if ($complaint->customer?->user) {
                    $this->notifier->sendToUser(
                        $complaint->customer->user,
                        NotificationEventType::MaintenanceCompleted,
                        "Maintenance Completed: {$report->report_number}",
                        "Technician completed work for {$complaint->complaint_number}. Review the report and confirm completion or request inspection.",
                        ['complaint_id' => $complaint->id, 'complaint_number' => $complaint->complaint_number, 'service_report_id' => $report->id],
                        "maint_completed:{$report->id}",
                        true
                    );
                }

                $this->notifier->sendToAdmins(
                    NotificationEventType::JobCompletion,
                    "Job Completed: {$report->report_number}",
                    "{$actor->name} completed {$complaint->complaint_number} ({$report->resolution_outcome}).",
                    ['complaint_id' => $complaint->id, 'complaint_number' => $complaint->complaint_number, 'service_report_id' => $report->id],
                    "job_completion:{$report->id}",
                    false
                );
            }

            $freshReport = $report->fresh([
                'serviceVisit.worksite',
                'serviceVisit.complaint.customer.user',
                'technician.user',
                'attachments',
                'materials',
                'expenses',
            ]);

            if ($freshReport->hasInvoice()) {
                $this->customerInvoiceService->syncFromServiceReport($freshReport, $actor);
            }

            return $freshReport;
        });
    }

    /**
     * Customer rejects completion after report review and requests further inspection.
     */
    public function requestFurtherInspection(Complaint $complaint, User $customerUser, string $reason): Complaint
    {
        return DB::transaction(function () use ($complaint, $customerUser, $reason): Complaint {
            /** @var Complaint $locked */
            $locked = Complaint::query()
                ->with(['activeAssignment.technician.user', 'customer.user'])
                ->whereKey($complaint->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($locked->current_status, [
                ComplaintStatus::CompletedAwaitingConfirmation,
                ComplaintStatus::Completed,
            ], true)) {
                throw new DomainException(
                    'Further inspection can only be requested when the complaint is awaiting confirmation or completed.',
                    'INVALID_STATE_FOR_INSPECTION',
                    422
                );
            }

            $cleanReason = trim($reason);
            $updated = $this->complaintService->transitionStatus(
                $locked,
                ComplaintStatus::Reopened,
                $customerUser,
                "Customer requested further inspection: {$cleanReason}",
                ['inspection_requested' => true]
            );

            $recipients = User::role('admin')->where('is_active', true)->get();
            $techUser = $locked->activeAssignment?->technician?->user;
            if ($techUser) {
                $recipients->push($techUser);
            }
            if ($locked->customer?->user) {
                $recipients->push($locked->customer->user);
            }

            $this->notifier->sendToUsers(
                $recipients,
                NotificationEventType::FurtherInspectionRequested,
                "Further Inspection Requested: {$updated->complaint_number}",
                "{$customerUser->name} requested further inspection: {$cleanReason}",
                ['complaint_id' => $updated->id, 'complaint_number' => $updated->complaint_number],
                null,
                true
            );

            return $updated;
        });
    }

    private function appendProgressEntry(ServiceVisit $visit, User $actor, string $note): void
    {
        $tz = config('app.timezone', 'Asia/Colombo');
        $entries = $visit->progress_updates ?? [];
        $entries[] = [
            'note' => $note,
            'by' => $actor->name,
            'timestamp' => now($tz)->format('d M Y, h:i A'),
            'iso' => now($tz)->toIso8601String(),
        ];

        $visit->update(['progress_updates' => $entries]);
    }

    private function storeCustomerSignature(
        ServiceVisit $visit,
        ?UploadedFile $signatureFile,
        ?string $base64Data
    ): ?string {
        if ($signatureFile instanceof UploadedFile) {
            $meta = $this->storageService->storePrivate($signatureFile, "signatures/reports/{$visit->id}");

            return $meta['file_path'];
        }

        if ($base64Data && str_starts_with($base64Data, 'data:image/')) {
            if (! preg_match('/^data:image\/(png|jpeg|jpg|webp);base64,(.+)$/s', $base64Data, $matches)) {
                return null;
            }

            $binary = base64_decode($matches[2], true);
            if ($binary === false || $binary === '') {
                return null;
            }

            $ext = $matches[1] === 'jpeg' ? 'jpg' : $matches[1];
            $path = "signatures/reports/{$visit->id}/".Str::uuid()->toString().".{$ext}";
            Storage::disk($this->storageService->privateDisk())->put($path, $binary);

            return $path;
        }

        return null;
    }
}
