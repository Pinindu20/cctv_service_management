<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\StoreWorksiteRequest;
use App\Http\Resources\V1\CustomerWorksiteResource;
use App\Models\CustomerWorksite;
use App\Services\CustomerWorksiteService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WorksiteController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly CustomerWorksiteService $worksiteService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', CustomerWorksite::class);

        $worksites = $request->user()
            ->customerProfile
            ->worksites()
            ->with(['district', 'town'])
            ->latest()
            ->get();

        return $this->successResponse(CustomerWorksiteResource::collection($worksites));
    }

    public function store(StoreWorksiteRequest $request): JsonResponse
    {
        $this->authorize('create', CustomerWorksite::class);

        $worksite = $this->worksiteService->createForCustomer(
            $request->user()->customerProfile,
            $request->validated()
        );

        return $this->createdResponse(
            new CustomerWorksiteResource($worksite),
            'Worksite created successfully.'
        );
    }

    public function show(CustomerWorksite $worksite): JsonResponse
    {
        $this->authorize('view', $worksite);

        return $this->successResponse(
            new CustomerWorksiteResource($worksite->load(['district', 'town', 'contacts']))
        );
    }

    public function update(StoreWorksiteRequest $request, CustomerWorksite $worksite): JsonResponse
    {
        $this->authorize('update', $worksite);

        $updated = $this->worksiteService->update($worksite, $request->validated());

        return $this->successResponse(
            new CustomerWorksiteResource($updated),
            'Worksite updated successfully.'
        );
    }

    public function destroy(CustomerWorksite $worksite): JsonResponse
    {
        $this->authorize('delete', $worksite);

        $this->worksiteService->delete($worksite);

        return $this->successResponse(null, 'Worksite deleted successfully.');
    }
}
