<?php

namespace App\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AnalyticsExportService
{
    public function __construct(
        private readonly AdminAnalyticsService $analyticsService,
    ) {}

    public function exportPdf(array $filters = []): Response
    {
        $tz = config('app.timezone', 'Asia/Colombo');

        $summary = $this->analyticsService->getBusinessSummary($filters);
        $charts = $this->analyticsService->getAnalyticsCharts($filters);
        $customers = $this->analyticsService->getCustomerAnalytics($filters, 25);
        $technicians = $this->analyticsService->getTechnicianAnalytics($filters, 25);
        $worksites = $this->analyticsService->getWorksiteComplaintHistory($filters, 20);
        $equipment = $this->analyticsService->getEquipmentFailureHistory($filters, 20);

        $pdf = Pdf::loadView('admin.analytics.pdf', [
            'companyName' => config('service_management.company_name', 'CCTV Service Management'),
            'generatedAt' => now($tz)->format('d M Y, h:i A'),
            'tz' => $tz,
            'filters' => $filters,
            'summary' => $summary,
            'charts' => $charts,
            'customers' => $customers,
            'technicians' => $technicians,
            'worksites' => $worksites,
            'equipment' => $equipment,
        ])->setPaper('a4', 'landscape');

        return $pdf->download('analytics-report-'.now($tz)->format('Ymd-His').'.pdf');
    }

    /**
     * Stream multi-sheet XLSX export using OpenSpout + lazyById() so large datasets never blow memory.
     */
    public function exportExcel(array $filters = []): BinaryFileResponse
    {
        $tz = config('app.timezone', 'Asia/Colombo');
        $tempPath = sys_get_temp_dir().'/analytics-export-'.Str::uuid()->toString().'.xlsx';

        $writer = new Writer;
        $writer->openToFile($tempPath);

        // Sheet 1: Business Summary
        $sheetSummary = $writer->getCurrentSheet();
        $sheetSummary->setName('Business Summary');

        $summary = $this->analyticsService->getBusinessSummary($filters);
        $charts = $this->analyticsService->getAnalyticsCharts($filters);

        $writer->addRow(Row::fromValues(['Metric', 'Value']));
        $writer->addRow(Row::fromValues(['Generated At ('.$tz.')', now($tz)->format('d M Y, h:i A')]));
        $writer->addRow(Row::fromValues(['Total Complaints', $summary['total_complaints']]));
        $writer->addRow(Row::fromValues(['Completed Complaints', $summary['completed_complaints']]));
        $writer->addRow(Row::fromValues(['Pending Complaints', $summary['pending_complaints']]));
        $writer->addRow(Row::fromValues(['Repeated Complaints', $summary['repeated_complaints']]));
        $writer->addRow(Row::fromValues(['SLA Breaches', $summary['sla_breaches']]));
        $writer->addRow(Row::fromValues(['Avg Resolution Hours', $summary['avg_resolution_hours']]));
        $writer->addRow(Row::fromValues(['Preventive Maintenance Total', $summary['preventive_maintenance']['total']]));
        $writer->addRow(Row::fromValues(['Preventive Maintenance Completed', $summary['preventive_maintenance']['completed']]));
        $writer->addRow(Row::fromValues(['Preventive Maintenance Completion %', $summary['preventive_maintenance']['completion_rate'].'%']));
        $writer->addRow(Row::fromValues(['', '']));

        $writer->addRow(Row::fromValues(['Category Breakdown', 'Count']));
        foreach ($charts['by_category']['labels'] as $idx => $label) {
            $writer->addRow(Row::fromValues([$label, $charts['by_category']['values'][$idx] ?? 0]));
        }

        // Sheet 2: Customer Analytics
        $sheetCustomers = $writer->addNewSheetAndMakeItCurrent();
        $sheetCustomers->setName('Customer Analytics');
        $writer->addRow(Row::fromValues(['Customer Code', 'Customer Name', 'Email', 'Total', 'Completed', 'Pending', 'Repeated']));
        foreach ($this->analyticsService->getCustomerAnalytics($filters, 500) as $cust) {
            $writer->addRow(Row::fromValues([
                $cust->customer_code,
                $cust->customer_name,
                $cust->customer_email,
                (int) $cust->total_complaints,
                (int) $cust->completed_complaints,
                (int) $cust->pending_complaints,
                (int) $cust->repeated_complaints,
            ]));
        }

        // Sheet 3: Technician Analytics
        $sheetTechs = $writer->addNewSheetAndMakeItCurrent();
        $sheetTechs->setName('Technician Analytics');
        $writer->addRow(Row::fromValues(['Code', 'Name', 'Position', 'Assigned', 'Completed', 'Pending', 'Avg Res (Hrs)', 'Accept Rate %', 'Reject Rate %', 'Avg Rating']));
        foreach ($this->analyticsService->getTechnicianAnalytics($filters, 500) as $tech) {
            $writer->addRow(Row::fromValues([
                $tech['employee_code'],
                $tech['name'],
                $tech['position'],
                $tech['total_assigned_jobs'],
                $tech['completed_jobs'],
                $tech['pending_jobs'],
                $tech['avg_resolution_hours'],
                $tech['acceptance_rate'],
                $tech['rejection_rate'],
                $tech['avg_rating'] ?? 'N/A',
            ]));
        }

        // Sheet 4: Filtered Complaints (streamed cleanly via lazyById)
        $sheetComplaints = $writer->addNewSheetAndMakeItCurrent();
        $sheetComplaints->setName('Complaint Records');
        $writer->addRow(Row::fromValues(['Complaint #', 'Title', 'Customer', 'Worksite', 'District', 'Town', 'Category', 'Priority', 'Status', 'Created At', 'SLA Due']));

        $this->analyticsService->filteredComplaintsQuery($filters)
            ->with(['customer.user:id,name', 'worksite.district:id,name', 'worksite.town:id,name', 'category:id,name', 'priority:id,name'])
            ->lazyById(250)
            ->each(function ($complaint) use ($writer, $tz): void {
                $writer->addRow(Row::fromValues([
                    $complaint->complaint_number,
                    $complaint->title,
                    $complaint->customer?->user?->name ?? '',
                    $complaint->worksite?->site_name ?? '',
                    $complaint->worksite?->district?->name ?? '',
                    $complaint->worksite?->town?->name ?? '',
                    $complaint->category?->name ?? '',
                    $complaint->priority?->name ?? '',
                    $complaint->current_status?->label() ?? '',
                    $complaint->created_at?->copy()->timezone($tz)->format('Y-m-d H:i'),
                    $complaint->sla_due_at?->copy()->timezone($tz)->format('Y-m-d H:i') ?? '',
                ]));
            });

        $writer->close();

        return response()->download($tempPath, 'analytics-report-'.now($tz)->format('Ymd-His').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }
}
