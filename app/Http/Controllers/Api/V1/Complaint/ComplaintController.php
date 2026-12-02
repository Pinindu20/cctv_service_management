<?php

namespace App\Http\Controllers\Api\V1\Complaint;

use App\Http\Controllers\Controller;
use App\Http\Requests\Complaint\StoreComplaintCommentRequest;
use App\Http\Requests\Complaint\UploadComplaintAttachmentRequest;
use App\Http\Resources\V1\ComplaintAttachmentResource;
use App\Http\Resources\V1\ComplaintCommentResource;
use App\Models\Complaint;
use App\Models\ComplaintAttachment;
use App\Services\ComplaintAttachmentService;
use App\Services\ComplaintService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ComplaintController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly ComplaintService $complaintService,
        private readonly ComplaintAttachmentService $attachmentService,
    ) {}

    public function storeComment(StoreComplaintCommentRequest $request, Complaint $complaint): JsonResponse
    {
        $data = $request->validated();

        $comment = $this->complaintService->addComment(
            $complaint,
            $request->user(),
            $data['body'],
            (bool) ($data['is_internal'] ?? false)
        );

        return $this->createdResponse(
            new ComplaintCommentResource($comment),
            'Comment added successfully.'
        );
    }

    public function storeAttachments(UploadComplaintAttachmentRequest $request, Complaint $complaint): JsonResponse
    {
        $attachments = $this->attachmentService->storeMany(
            $complaint,
            $request->user(),
            $request->file('attachments', [])
        );

        return $this->createdResponse(
            ComplaintAttachmentResource::collection($attachments->load('uploadedBy')),
            'Attachments uploaded successfully.'
        );
    }

    public function downloadAttachment(Request $request, Complaint $complaint, ComplaintAttachment $attachment): StreamedResponse
    {
        abort_unless((int) $attachment->complaint_id === (int) $complaint->id, 404);
        $this->authorize('download', $attachment);

        return $this->attachmentService->streamAttachment($attachment);
    }

    public function destroyAttachment(Request $request, Complaint $complaint, ComplaintAttachment $attachment): JsonResponse
    {
        abort_unless((int) $attachment->complaint_id === (int) $complaint->id, 404);
        $this->authorize('delete', $attachment);

        $this->attachmentService->deleteAttachment($attachment);

        return $this->successResponse(null, 'Attachment deleted successfully.');
    }
}
