<x-layouts.app title="Availability & Leave Management" subtitle="Configure your weekly working hours, unavailable days, leaves, and special availability dates">
    @php
        $weekdays = [
            1 => 'Monday',
            2 => 'Tuesday',
            3 => 'Wednesday',
            4 => 'Thursday',
            5 => 'Friday',
            6 => 'Saturday',
            0 => 'Sunday',
        ];
    @endphp

    <div class="space-y-6">
        {{-- Weekly Recurring Schedule --}}
        <x-ui.card title="Weekly Availability Schedule" subtitle="Define your available days, start/end times, and regular unavailable days">
            <form method="POST" action="{{ route('technician.availability.weekly') }}" class="space-y-3">
                @csrf
                @method('PUT')

                <div class="divide-y divide-slate-100">
                    @foreach ($weekdays as $dayIndex => $dayLabel)
                        @php
                            $row = $weeklyMap->get($dayIndex);
                            $isWorking = $row ? $row->is_working_day : in_array($dayIndex, [1, 2, 3, 4, 5], true);
                            $start = $row ? substr($row->start_time, 0, 5) : '08:30';
                            $end = $row ? substr($row->end_time, 0, 5) : '17:30';
                        @endphp
                        <div class="py-3 grid grid-cols-1 sm:grid-cols-4 gap-3 items-center">
                            <input type="hidden" name="days[{{ $loop->index }}][day_of_week]" value="{{ $dayIndex }}">
                            <label class="inline-flex items-center gap-2.5 text-sm font-medium text-navy-900 cursor-pointer">
                                <input type="hidden" name="days[{{ $loop->index }}][is_working_day]" value="0">
                                <input type="checkbox" name="days[{{ $loop->index }}][is_working_day]" value="1" @checked($isWorking) class="rounded border-slate-300 text-brand-600">
                                <span>{{ $dayLabel }}</span>
                            </label>
                            <x-ui.input label="Start Time" name="days[{{ $loop->index }}][start_time]" type="time" :value="$start" required />
                            <x-ui.input label="End Time" name="days[{{ $loop->index }}][end_time]" type="time" :value="$end" required />
                            <div class="text-xs text-slate-500 sm:text-right">
                                {{ $isWorking ? 'Available for visits' : 'Unavailable' }}
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="pt-3 flex justify-end">
                    <x-ui.button type="submit" variant="primary" icon="save">Save Weekly Schedule</x-ui.button>
                </div>
            </form>
        </x-ui.card>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            {{-- Leave Dates --}}
            <x-ui.card title="Leave Dates" subtitle="Request leave or view approval status">
                <form method="POST" action="{{ route('technician.availability.leaves.store') }}" class="space-y-3.5 pb-5 border-b border-slate-100">
                    @csrf
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <x-ui.select label="Leave Type" name="leave_type" :options="['annual' => 'Annual', 'sick' => 'Sick', 'casual' => 'Casual', 'emergency' => 'Emergency', 'training' => 'Training']" selected="casual" required />
                        <x-ui.input label="Start Date" name="start_date" type="date" required />
                        <x-ui.input label="End Date" name="end_date" type="date" required />
                    </div>
                    <x-ui.input label="Reason (Optional)" name="reason" placeholder="Optional note for dispatcher/admin..." />
                    <div class="flex justify-end">
                        <x-ui.button type="submit" variant="navy" size="sm" icon="calendar-off">Request Leave</x-ui.button>
                    </div>
                </form>

                <div class="mt-4 space-y-3">
                    @forelse ($technician->leaves as $leave)
                        <div class="flex items-center justify-between gap-3 text-sm border-b border-slate-100 pb-2.5">
                            <div>
                                <p class="font-medium text-navy-900">{{ ucfirst($leave->leave_type) }}: {{ $leave->start_date->format('d M') }} – {{ $leave->end_date->format('d M Y') }}</p>
                                <p class="text-xs text-slate-500">{{ $leave->reason ?: '—' }}</p>
                            </div>
                            <div class="flex items-center gap-2">
                                <x-ui.badge :variant="$leave->status === 'approved' ? 'success' : ($leave->status === 'pending' ? 'warning' : 'neutral')">{{ ucfirst($leave->status) }}</x-ui.badge>
                                @if ($leave->status === 'pending')
                                    <form method="POST" action="{{ route('technician.availability.leaves.cancel', $leave) }}">
                                        @csrf
                                        @method('PATCH')
                                        <x-ui.button type="submit" size="xs" variant="outline">Cancel</x-ui.button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    @empty
                        <p class="text-xs text-slate-500">No leave requests submitted.</p>
                    @endforelse
                </div>
            </x-ui.card>

            {{-- Special Availability --}}
            <x-ui.card title="Special Availability Overrides" subtitle="Override specific dates (e.g., extra weekend shift or one-day unavailability)">
                <form method="POST" action="{{ route('technician.availability.special.store') }}" class="space-y-3.5 pb-5 border-b border-slate-100">
                    @csrf
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <x-ui.input label="Date" name="date" type="date" required />
                        <x-ui.select label="Status" name="is_available" :options="[1 => 'Available (Special Shift)', 0 => 'Unavailable (Day Off)']" selected="1" required />
                        <x-ui.input label="Start Time" name="start_time" type="time" value="09:00" />
                        <x-ui.input label="End Time" name="end_time" type="time" value="15:00" />
                    </div>
                    <x-ui.input label="Notes (Optional)" name="notes" placeholder="e.g., Emergency weekend standby" />
                    <div class="flex justify-end">
                        <x-ui.button type="submit" variant="primary" size="sm" icon="calendar-plus">Save Override</x-ui.button>
                    </div>
                </form>

                <div class="mt-4 space-y-3">
                    @forelse ($technician->specialAvailabilities as $special)
                        <div class="flex items-center justify-between gap-3 text-sm border-b border-slate-100 pb-2.5">
                            <div>
                                <p class="font-medium text-navy-900">{{ $special->date->format('d M Y') }}</p>
                                <p class="text-xs text-slate-500">
                                    {{ $special->is_available ? 'Available '.$special->start_time.' – '.$special->end_time : 'Marked Unavailable' }}
                                    @if ($special->notes) · {{ $special->notes }} @endif
                                </p>
                            </div>
                            <form method="POST" action="{{ route('technician.availability.special.destroy', $special) }}">
                                @csrf
                                @method('DELETE')
                                <x-ui.button type="submit" size="xs" variant="danger" icon="trash-2">Remove</x-ui.button>
                            </form>
                        </div>
                    @empty
                        <p class="text-xs text-slate-500">No special availability dates configured.</p>
                    @endforelse
                </div>
            </x-ui.card>
        </div>
    </div>
</x-layouts.app>
