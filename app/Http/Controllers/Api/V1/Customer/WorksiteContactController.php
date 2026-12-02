<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\StoreWorksiteContactRequest;
use App\Http\Resources\V1\CustomerContactResource;
use App\Models\CustomerContact;
use App\Models\CustomerWorksite;
use App\Services\WorksiteContactService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class WorksiteContactController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly WorksiteContactService $contactService,
    ) {}

    public function index(CustomerWorksite $worksite): JsonResponse
    {
        $this->authorize('view', $worksite);

        return $this->successResponse(
            CustomerContactResource::collection($worksite->contacts()->latest()->get())
        );
    }

    public function store(StoreWorksiteContactRequest $request, CustomerWorksite $worksite): JsonResponse
    {
        $this->authorize('manageContacts', $worksite);

        $contact = $this->contactService->create($worksite, $request->validated());

        return $this->createdResponse(
            new CustomerContactResource($contact),
            'Worksite contact added successfully.'
        );
    }

    public function update(StoreWorksiteContactRequest $request, CustomerWorksite $worksite, CustomerContact $contact): JsonResponse
    {
        abort_unless($contact->worksite_id === $worksite->id, 404);
        $this->authorize('update', $contact);

        $updated = $this->contactService->update($contact, $request->validated());

        return $this->successResponse(
            new CustomerContactResource($updated),
            'Worksite contact updated successfully.'
        );
    }

    public function destroy(CustomerWorksite $worksite, CustomerContact $contact): JsonResponse
    {
        abort_unless($contact->worksite_id === $worksite->id, 404);
        $this->authorize('delete', $contact);

        $this->contactService->delete($contact);

        return $this->successResponse(null, 'Worksite contact removed.');
    }
}
