<x-layouts.app title="Service Feedback" subtitle="Rate completed service resolutions and share your experience">
    <div class="space-y-6">
        <x-ui.card title="Pending Feedback" subtitle="Resolved or closed complaints awaiting your review">
            @if ($eligibleComplaints->isEmpty())
                <x-ui.empty-state icon="message-square-heart" title="No Pending Reviews" description="Once a complaint is resolved or closed, you can submit your rating here." />
            @else
                <div class="space-y-5">
                    @foreach ($eligibleComplaints as $complaint)
                        <form method="POST" action="{{ route('customer.feedback.store', $complaint) }}" class="p-4 rounded-xl border border-slate-200 bg-slate-50/50 space-y-3">
                            @csrf
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <span class="font-mono text-xs font-semibold text-brand-700">{{ $complaint->complaint_number }}</span>
                                    <span class="text-sm font-semibold text-navy-900 ml-1">{{ $complaint->title }}</span>
                                    <p class="text-xs text-slate-500">{{ $complaint->worksite?->site_name }} · {{ $complaint->category?->name }}</p>
                                </div>
                                <x-ui.badge variant="success">{{ $complaint->current_status->label() }}</x-ui.badge>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                                <x-ui.select label="Overall Service (1-5)" name="rating" :options="[5 => '5 - Excellent', 4 => '4 - Good', 3 => '3 - Average', 2 => '2 - Poor', 1 => '1 - Very Poor']" selected="5" required />
                                <x-ui.select label="Technician Behaviour (1-5)" name="technician_rating" :options="[5 => '5 - Excellent', 4 => '4 - Good', 3 => '3 - Average', 2 => '2 - Poor', 1 => '1 - Very Poor']" selected="5" required />
                                <x-ui.select label="Service Quality (1-5)" name="service_quality_rating" :options="[5 => '5 - Excellent', 4 => '4 - Good', 3 => '3 - Average', 2 => '2 - Poor', 1 => '1 - Very Poor']" selected="5" required />
                                <x-ui.select label="Punctuality (1-5)" name="punctuality_rating" :options="[5 => '5 - Excellent', 4 => '4 - Good', 3 => '3 - Average', 2 => '2 - Poor', 1 => '1 - Very Poor']" selected="5" required />
                            </div>

                            <x-ui.textarea label="Comments (Optional)" name="comments" rows="2" placeholder="Share any feedback about the resolution or technician..." />

                            <div class="flex justify-end">
                                <x-ui.button type="submit" variant="primary" size="sm" icon="send">Submit Feedback</x-ui.button>
                            </div>
                        </form>
                    @endforeach
                </div>
            @endif
        </x-ui.card>

        <x-ui.card title="Submitted Feedback History">
            @if ($submittedFeedback->isEmpty())
                <x-ui.empty-state icon="star" title="No Feedback Submitted Yet" description="Your submitted service ratings will appear here." />
            @else
                <div class="divide-y divide-slate-100 -mx-5 -my-5">
                    @foreach ($submittedFeedback as $item)
                        <div class="px-5 py-4 flex items-start justify-between gap-4">
                            <div>
                                <p class="text-sm font-semibold text-navy-900">
                                    {{ $item->complaint?->complaint_number }} — {{ $item->complaint?->title }}
                                </p>
                                <p class="text-xs text-slate-500 mt-0.5">{{ $item->complaint?->worksite?->site_name }} · {{ $item->submitted_at?->timezone(config('app.timezone'))->format('d M Y') }}</p>
                                @if ($item->comments)
                                    <p class="text-sm text-slate-700 mt-2">{{ $item->comments }}</p>
                                @endif
                            </div>
                            <div class="text-right space-y-1 shrink-0">
                                <x-ui.badge variant="primary">Overall: {{ $item->rating }} / 5 ★</x-ui.badge>
                                <p class="text-[11px] text-slate-500">
                                    Behaviour: {{ $item->technician_rating ?? '—' }}/5 &middot;
                                    Quality: {{ $item->service_quality_rating ?? '—' }}/5 &middot;
                                    Punctuality: {{ $item->punctuality_rating ?? '—' }}/5
                                </p>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-ui.card>
    </div>
</x-layouts.app>
