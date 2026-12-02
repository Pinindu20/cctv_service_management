<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\StoreWorksiteContactRequest;
use App\Models\CustomerContact;
use App\Models\CustomerWorksite;
use App\Services\WorksiteContactService;
use Illuminate\Http\RedirectResponse;

class WorksiteContactController extends Controller
{
    public function __construct(
        private readonly WorksiteContactService $contactService,
    ) {}

    public function store(StoreWorksiteContactRequest $request, CustomerWorksite $worksite): RedirectResponse
    {
        $this->authorize('manageContacts', $worksite);

        $this->contactService->create($worksite, $request->validated());

        return back()->with('success', 'Worksite contact person added.');
    }

    public function update(StoreWorksiteContactRequest $request, CustomerContact $contact): RedirectResponse
    {
        $this->authorize('update', $contact);

        $this->contactService->update($contact, $request->validated());

        return back()->with('success', 'Worksite contact person updated.');
    }

    public function destroy(CustomerContact $contact): RedirectResponse
    {
        $this->authorize('delete', $contact);

        $this->contactService->delete($contact);

        return back()->with('success', 'Worksite contact person removed.');
    }
}
