<?php

namespace App\Http\Controllers\Web\Technician;

use App\Http\Controllers\Controller;
use App\Http\Requests\Maintenance\AddVisitProgressRequest;
use App\Http\Requests\Maintenance\StoreVisitMaterialRequest;
use App\Http\Requests\Maintenance\SubmitServiceReportRequest;
use App\Http\Requests\Maintenance\UploadVisitPhotosRequest;
use App\Models\Material;
use App\Models\ServiceReportAttachment;
use App\Models\ServiceReportMaterial;
use App\Models\ServiceVisit;
use App\Services\FieldMaintenanceService;
use App\Services\MaterialService;
use App\Services\ServiceReportPdfService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class VisitExecutionController extends Controller
{
    public function __construct(
        private readonly FieldMaintenanceService $maintenanceService,
        private readonly ServiceReportPdfService $pdfService,
    ) {}

    public function show(ServiceVisit $visit): View
    {
        Gate::authorize('view', $visit);

        $visit->load([
            'complaint.customer.user',
            'complaint.category',
            'complaint.serviceType',
            'complaint.priority',
            'complaint.asset',
            'worksite.district',
            'worksite.town',
            'technician.user',
            'technician.position',
            'reportAttachments',
            'materials',
            'report.attachments',
            'report.materials',
        ]);

        $catalogMaterials = Material::query()
            ->active()
            ->orderBy('name')
            ->get(['id', 'name', 'part_code', 'default_unit', 'default_unit_cost']);

        return view('technician.visits.show', compact('visit', 'catalogMaterials'));
    }

    public function markEnRoute(Request $request, ServiceVisit $visit): RedirectResponse
    {
        Gate::authorize('execute', $visit);
        $this->maintenanceService->markEnRoute($visit, $request->user());

        return back()->with('success', 'Status updated: On The Way.');
    }

    public function markArrived(Request $request, ServiceVisit $visit): RedirectResponse
    {
        Gate::authorize('execute', $visit);

        $validated = $request->validate([
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        $this->maintenanceService->markArrived(
            $visit,
            $request->user(),
            isset($validated['latitude']) ? (float) $validated['latitude'] : null,
            isset($validated['longitude']) ? (float) $validated['longitude'] : null
        );

        return back()->with('success', 'Checked in: Arrived at worksite.');
    }

    public function startJob(Request $request, ServiceVisit $visit): RedirectResponse
    {
        Gate::authorize('execute', $visit);
        $this->maintenanceService->startJob($visit, $request->user());

        return back()->with('success', 'Field maintenance job started.');
    }

    public function addProgress(AddVisitProgressRequest $request, ServiceVisit $visit): RedirectResponse
    {
        $this->maintenanceService->addProgressUpdate(
            $visit,
            $request->user(),
            $request->validated()['note']
        );

        return back()->with('success', 'Work progress log recorded.');
    }

    public function uploadPhotos(UploadVisitPhotosRequest $request, ServiceVisit $visit): RedirectResponse
    {
        $data = $request->validated();

        $this->maintenanceService->uploadPhotos(
            $visit,
            $request->user(),
            $data['photo_category'],
            $request->file('photos', []),
            $data['caption'] ?? null
        );

        return back()->with('success', ucfirst($data['photo_category']).' photo(s) uploaded.');
    }

    public function viewPhoto(ServiceVisit $visit, ServiceReportAttachment $attachment): StreamedResponse
    {
        abort_unless((int) $attachment->service_visit_id === (int) $visit->id, 404);
        Gate::authorize('view', $visit);

        return $this->maintenanceService->streamPhoto($attachment);
    }

    public function deletePhoto(ServiceVisit $visit, ServiceReportAttachment $attachment): RedirectResponse
    {
        abort_unless((int) $attachment->service_visit_id === (int) $visit->id, 404);
        Gate::authorize('execute', $visit);

        $this->maintenanceService->deletePhoto($attachment);

        return back()->with('success', 'Photo deleted.');
    }

    public function addMaterial(StoreVisitMaterialRequest $request, ServiceVisit $visit): RedirectResponse
    {
        $this->maintenanceService->addMaterial($visit, $request->validated(), $request->user());

        return back()->with('success', 'Material added to job sheet.');
    }

    public function storeCatalogMaterial(Request $request, MaterialService $materialService): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'part_code' => ['nullable', 'string', 'max:60'],
            'default_unit' => ['nullable', 'string', 'max:30'],
            'default_unit_cost' => ['nullable', 'numeric', 'min:0', 'max:9999999.99'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $material = $materialService->findOrCreateByName($validated, $request->user());

        return back()->with('success', "Material '{$material->name}' added to catalog.");
    }

    public function removeMaterial(ServiceVisit $visit, ServiceReportMaterial $material): RedirectResponse
    {
        abort_unless((int) $material->service_visit_id === (int) $visit->id, 404);
        Gate::authorize('execute', $visit);

        $this->maintenanceService->removeMaterial($material);

        return back()->with('success', 'Material removed.');
    }

    public function complete(SubmitServiceReportRequest $request, ServiceVisit $visit): RedirectResponse
    {
        $report = $this->maintenanceService->completeJobAndSubmitReport(
            $visit,
            $request->user(),
            $request->validated(),
            $request->file('before_photos', []),
            $request->file('after_photos', []),
            $request->file('customer_signature')
        );

        return back()->with('success', "Job completed! Service Report {$report->report_number} submitted for customer confirmation.");
    }

    public function downloadReportPdf(ServiceVisit $visit): Response
    {
        $report = $visit->report()->firstOrFail();
        Gate::authorize('downloadPdf', $report);

        return $this->pdfService->downloadResponse($report);
    }
}
