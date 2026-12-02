<?php

namespace App\Services;

use App\Models\ServiceReport;
use App\Models\ServiceReportAttachment;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DompdfWrapper;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

class ServiceReportPdfService
{
    public function __construct(
        private readonly StorageService $storageService,
    ) {}

    public function buildPdf(ServiceReport $report): DompdfWrapper
    {
        $report->load([
            'serviceVisit.worksite.district',
            'serviceVisit.worksite.town',
            'serviceVisit.complaint.customer.user',
            'serviceVisit.complaint.category',
            'serviceVisit.complaint.serviceType',
            'serviceVisit.complaint.priority',
            'technician.user',
            'technician.position',
            'attachments',
            'materials',
        ]);

        $beforeImages = $this->encodeAttachments(
            $report->attachments->where('photo_category', 'before')->values()
        );
        $afterImages = $this->encodeAttachments(
            $report->attachments->where('photo_category', 'after')->values()
        );
        $signatureDataUri = $this->encodePrivateFile(
            $this->storageService->privateDisk(),
            $report->customer_signature_path,
            'image/png'
        );

        return Pdf::loadView('reports.pdf', [
            'report' => $report,
            'visit' => $report->serviceVisit,
            'complaint' => $report->serviceVisit?->complaint,
            'customer' => $report->serviceVisit?->complaint?->customer,
            'worksite' => $report->serviceVisit?->worksite,
            'technician' => $report->technician,
            'beforeImages' => $beforeImages,
            'afterImages' => $afterImages,
            'signatureDataUri' => $signatureDataUri,
            'companyName' => config('service_management.company_name', 'CCTV Service Management'),
            'tz' => config('app.timezone', 'Asia/Colombo'),
        ])->setPaper('a4', 'portrait');
    }

    public function downloadResponse(ServiceReport $report): Response
    {
        $filename = ($report->report_number ?: 'service-report').'.pdf';

        return $this->buildPdf($report)->download($filename);
    }

    /**
     * @param  Collection<int, ServiceReportAttachment>  $attachments
     * @return list<array{original_name: string, caption: ?string, data_uri: string}>
     */
    private function encodeAttachments(Collection $attachments): array
    {
        $encoded = [];

        foreach ($attachments as $attachment) {
            $dataUri = $this->encodePrivateFile(
                $attachment->disk ?: $this->storageService->privateDisk(),
                $attachment->file_path,
                $attachment->mime_type ?: 'image/jpeg'
            );

            if ($dataUri !== null) {
                $encoded[] = [
                    'original_name' => $attachment->original_name,
                    'caption' => $attachment->caption,
                    'data_uri' => $dataUri,
                ];
            }
        }

        return $encoded;
    }

    private function encodePrivateFile(string $disk, ?string $path, string $mime): ?string
    {
        if (! $path || ! Storage::disk($disk)->exists($path)) {
            return null;
        }

        $bytes = Storage::disk($disk)->get($path);
        if ($bytes === null || $bytes === '') {
            return null;
        }

        return 'data:'.$mime.';base64,'.base64_encode($bytes);
    }
}
