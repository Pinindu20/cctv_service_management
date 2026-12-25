<?php

namespace App\Http\Controllers\Api\V1\Technician;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreMaterialRequest;
use App\Models\Material;
use App\Services\MaterialService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MaterialController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly MaterialService $materialService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $search = $request->string('search')->toString();
        $status = $request->string('status')->toString();

        $materials = $this->materialService->listAll($search, $status)
            ->map(fn (Material $material) => $this->transformMaterial($material))
            ->values();

        return $this->successResponse($materials);
    }

    public function store(StoreMaterialRequest $request): JsonResponse
    {
        $material = $this->materialService->create($request->validated(), $request->user());
        $material->loadCount('serviceReportMaterials');

        return $this->createdResponse(
            $this->transformMaterial($material),
            'Material added to catalog.'
        );
    }

    public function update(StoreMaterialRequest $request, Material $material): JsonResponse
    {
        $updated = $this->materialService->update($material, $request->validated());
        $updated->loadCount('serviceReportMaterials');

        return $this->successResponse(
            $this->transformMaterial($updated),
            "Material '{$updated->name}' updated."
        );
    }

    public function toggleActive(Material $material): JsonResponse
    {
        $updated = $this->materialService->toggleActive($material);
        $updated->loadCount('serviceReportMaterials');
        $label = $updated->is_active ? 'activated' : 'deactivated';

        return $this->successResponse(
            $this->transformMaterial($updated),
            "Material '{$updated->name}' {$label}."
        );
    }

    public function destroy(Material $material): JsonResponse
    {
        try {
            $name = $material->name;
            $this->materialService->delete($material);

            return $this->successResponse(null, "Material '{$name}' deleted.");
        } catch (DomainException $e) {
            return $this->errorResponse($e->getMessage(), $e->errorCode, $e->statusCode);
        }
    }

    private function transformMaterial(Material $material): array
    {
        return [
            'id' => $material->id,
            'name' => $material->name,
            'part_code' => $material->part_code,
            'default_unit' => $material->default_unit,
            'default_unit_cost' => $material->default_unit_cost !== null ? (float) $material->default_unit_cost : null,
            'description' => $material->description,
            'is_active' => (bool) $material->is_active,
            'uses_count' => (int) ($material->service_report_materials_count ?? 0),
        ];
    }
}
