<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_invoices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('service_report_id')->unique()->constrained('service_reports')->cascadeOnDelete();
            $table->foreignId('service_visit_id')->nullable()->constrained('service_visits')->nullOnDelete();
            $table->foreignId('complaint_id')->nullable()->constrained('complaints')->nullOnDelete();
            $table->string('invoice_number', 40)->unique();
            $table->decimal('invoice_amount', 12, 2)->default(0);
            $table->decimal('paid_amount', 12, 2)->default(0);
            $table->decimal('remaining_amount', 12, 2)->default(0);
            $table->string('payment_status', 20)->default('unpaid')->index();
            $table->timestamp('issued_at')->index();
            $table->timestamp('last_paid_at')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('customer_id');
        });

        Schema::create('customer_invoice_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_invoice_id')->constrained('customer_invoices')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->timestamp('paid_at')->index();
            $table->string('notes', 255)->nullable();
            $table->foreignId('recorded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('customer_invoice_id');
            $table->index('customer_id');
        });

        // Backfill existing invoiced service reports
        DB::table('service_reports')
            ->where(function ($query): void {
                $query->whereNotNull('invoice_number')
                    ->orWhere(function ($legacy): void {
                        $legacy->where('billing_document_type', 'invoice')
                            ->whereNotNull('billing_document_number');
                    });
            })
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->chunkById(100, function ($reports): void {
                foreach ($reports as $report) {
                    $visit = DB::table('service_visits')->where('id', $report->service_visit_id)->first();
                    if (! $visit) {
                        continue;
                    }

                    $complaint = $visit->complaint_id
                        ? DB::table('complaints')->where('id', $visit->complaint_id)->first()
                        : null;
                    $worksite = $visit->worksite_id
                        ? DB::table('customer_worksites')->where('id', $visit->worksite_id)->first()
                        : null;

                    $customerId = $complaint?->customer_id ?? $worksite?->customer_id;
                    if (! $customerId) {
                        continue;
                    }

                    $invoiceNumber = $report->invoice_number ?: $report->billing_document_number;
                    if (! $invoiceNumber) {
                        continue;
                    }

                    $materialsTotal = (float) DB::table('service_report_materials')
                        ->where('service_report_id', $report->id)
                        ->selectRaw('COALESCE(SUM(quantity * COALESCE(unit_cost, 0)), 0) as total')
                        ->value('total');

                    $expensesTotal = (float) DB::table('service_report_expenses')
                        ->where('service_report_id', $report->id)
                        ->selectRaw('COALESCE(SUM(price), 0) as total')
                        ->value('total');

                    $invoiceAmount = round($materialsTotal + $expensesTotal, 2);
                    $issuedAt = $report->invoice_generated_at
                        ?? ($report->billing_document_type === 'invoice' ? $report->billing_document_generated_at : null)
                        ?? $report->submitted_at
                        ?? $report->created_at
                        ?? now();

                    DB::table('customer_invoices')->updateOrInsert(
                        ['service_report_id' => $report->id],
                        [
                            'customer_id' => $customerId,
                            'service_visit_id' => $visit->id,
                            'complaint_id' => $visit->complaint_id,
                            'invoice_number' => $invoiceNumber,
                            'invoice_amount' => $invoiceAmount,
                            'paid_amount' => 0,
                            'remaining_amount' => $invoiceAmount,
                            'payment_status' => $invoiceAmount <= 0 ? 'paid' : 'unpaid',
                            'issued_at' => $issuedAt,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]
                    );
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_invoice_payments');
        Schema::dropIfExists('customer_invoices');
    }
};
