<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\StoreFeedbackRequest;
use App\Http\Requests\Profile\UpdateProfileRequest;
use App\Http\Resources\V1\AppointmentSummaryResource;
use App\Http\Resources\V1\ComplaintSummaryResource;
use App\Http\Resources\V1\FeedbackResource;
use App\Http\Resources\V1\UserResource;
use App\Models\Complaint;
use App\Models\ServiceVisit;
use App\Services\CustomerPortalService;
use App\Services\ProfileService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PortalController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly CustomerPortalService $portalService,
        private readonly ProfileService $profileService,
    ) {}

    public function dashboard(Request $request): JsonResponse
    {
        $user = $request->user();
        $summary = $this->portalService->getDashboardSummary($user, $user->customerProfile);

        return $this->successResponse($summary);
    }

    public function profile(Request $request): JsonResponse
    {
        $user = $request->user()->load([
            'primaryRole',
            'customerProfile.worksites.district',
            'customerProfile.worksites.town',
        ]);

        return $this->successResponse(new UserResource($user));
    }

    public function updateProfile(UpdateProfileRequest $request): JsonResponse
    {
        $user = $this->profileService->updateProfile($request->user(), $request->validated())
            ->load(['primaryRole', 'customerProfile.worksites.district', 'customerProfile.worksites.town']);

        return $this->successResponse(new UserResource($user), 'Customer profile updated successfully.');
    }

    public function complaints(Request $request): JsonResponse
    {
        $customer = $request->user()->customerProfile;
        $status = $request->string('status')->toString();

        $complaints = $customer->complaints()
            ->with(['worksite', 'category', 'serviceType', 'priority', 'feedback'])
            ->when($status !== '', fn ($q) => $q->where('current_status', $status))
            ->latest()
            ->paginate(15);

        return $this->paginatedResponse(ComplaintSummaryResource::collection($complaints));
    }

    public function showComplaint(Request $request, Complaint $complaint): JsonResponse
    {
        abort_unless($complaint->customer_id === $request->user()->customerProfile?->id, 403);

        return $this->successResponse(
            new ComplaintSummaryResource($complaint->load(['worksite', 'category', 'serviceType', 'priority', 'feedback']))
        );
    }

    public function appointments(Request $request): JsonResponse
    {
        $customer = $request->user()->customerProfile;

        $visits = $customer->serviceVisits()
            ->with(['worksite', 'technician.user', 'complaint', 'report'])
            ->latest('scheduled_start_at')
            ->paginate(15);

        return $this->paginatedResponse(AppointmentSummaryResource::collection($visits));
    }

    public function showAppointment(Request $request, ServiceVisit $appointment): JsonResponse
    {
        $customer = $request->user()->customerProfile;
        abort_unless($customer && $appointment->worksite?->customer_id === $customer->id, 403);

        return $this->successResponse(
            new AppointmentSummaryResource($appointment->load(['worksite', 'technician.user', 'complaint', 'report']))
        );
    }

    public function feedback(Request $request): JsonResponse
    {
        $customer = $request->user()->customerProfile;
        $items = $customer->feedback()->latest('submitted_at')->paginate(15);

        return $this->paginatedResponse(FeedbackResource::collection($items));
    }

    public function storeFeedback(StoreFeedbackRequest $request, Complaint $complaint): JsonResponse
    {
        $feedback = $this->portalService->submitFeedback(
            $request->user()->customerProfile,
            $complaint,
            $request->validated()
        );

        return $this->createdResponse(
            new FeedbackResource($feedback),
            'Feedback submitted successfully.'
        );
    }
}
