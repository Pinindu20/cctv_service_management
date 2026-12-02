<x-layouts.app title="Profile & Security" subtitle="Manage your account details, role profile, and password">
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- Profile Details --}}
        <div class="lg:col-span-2">
            <x-ui.card title="Account & Profile Details" subtitle="Changes to your email address will require re-verification">
                <form
                    method="POST"
                    action="{{ route('profile.update') }}"
                    class="space-y-4"
                    @if ($user->isTechnician())
                        x-data="{
                            selectedDistrict: '{{ old('district_id', $user->technicianProfile?->district_id) }}',
                            selectedTown: '{{ old('town_id', $user->technicianProfile?->town_id) }}',
                            towns: @js($towns->map(fn ($t) => ['id' => $t->id, 'district_id' => $t->district_id, 'name' => $t->name])->values()),
                            get filteredTowns() {
                                return this.towns.filter(t => String(t.district_id) === String(this.selectedDistrict));
                            }
                        }"
                    @endif
                >
                    @csrf
                    @method('PUT')

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <x-ui.input label="Full Name" name="name" icon="user" :value="old('name', $user->name)" required />
                        <x-ui.input label="Email Address" name="email" type="email" icon="mail" :value="old('email', $user->email)" required />
                        <x-ui.input label="Mobile Number" name="phone" type="tel" icon="phone" :value="old('phone', $user->phone)" :required="! $user->isAdmin()" />

                        @if ($user->isCustomer() && $user->customerProfile)
                            <x-ui.input label="Customer Code" name="_customer_code" :value="$user->customerProfile->customer_code" disabled />
                            <x-ui.select
                                label="Account Type"
                                name="customer_type"
                                :options="['individual' => 'Individual', 'business' => 'Business']"
                                :selected="old('customer_type', $user->customerProfile->customer_type?->value)"
                            />
                            <x-ui.input label="Company Name" name="company_name" :value="old('company_name', $user->customerProfile->company_name)" />
                        @endif

                        @if ($user->isTechnician() && $user->technicianProfile)
                            <x-ui.input label="Employee Code" name="_employee_code" :value="$user->technicianProfile->employee_code" disabled />
                            <x-ui.input label="NIC" name="_nic" :value="$user->technicianProfile->nic" disabled />
                            <x-ui.input label="Registration Number" name="registration_number" :value="old('registration_number', $user->technicianProfile->registration_number)" />

                            <div class="space-y-1.5">
                                <label for="district_id" class="block text-sm font-medium text-navy-900">District</label>
                                <select id="district_id" name="district_id" x-model="selectedDistrict" x-on:change="selectedTown = ''" class="block w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 shadow-2xs focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20">
                                    @foreach ($districts as $district)
                                        <option value="{{ $district->id }}">{{ $district->name }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="space-y-1.5">
                                <label for="town_id" class="block text-sm font-medium text-navy-900">Town</label>
                                <select id="town_id" name="town_id" x-model="selectedTown" class="block w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 shadow-2xs focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20">
                                    <template x-for="town in filteredTowns" :key="town.id">
                                        <option :value="town.id" x-text="town.name" :selected="String(town.id) === String(selectedTown)"></option>
                                    </template>
                                </select>
                            </div>
                        @endif
                    </div>

                    @if ($user->isCustomer() && $user->customerProfile)
                        <x-ui.textarea label="Billing Address" name="billing_address" rows="2">{{ old('billing_address', $user->customerProfile->billing_address) }}</x-ui.textarea>
                    @endif

                    @if ($user->isTechnician() && $user->technicianProfile)
                        <x-ui.textarea label="Residential Address" name="address" rows="2" required>{{ old('address', $user->technicianProfile->address) }}</x-ui.textarea>
                    @endif

                    <div class="pt-2 flex justify-end">
                        <x-ui.button type="submit" variant="primary" icon="save">Save Profile</x-ui.button>
                    </div>
                </form>
            </x-ui.card>
        </div>

        {{-- Change Password & Status --}}
        <div class="space-y-6">
            <x-ui.card title="Account Status">
                <div class="space-y-3 text-sm">
                    <div class="flex items-center justify-between">
                        <span class="text-slate-500">Primary Role</span>
                        <x-ui.badge variant="navy">{{ $user->roleEnum()?->label() }}</x-ui.badge>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-500">Account State</span>
                        <x-ui.badge :variant="$user->is_active ? 'success' : 'danger'" dot>
                            {{ $user->is_active ? 'Active' : 'Deactivated' }}
                        </x-ui.badge>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-500">Email Verification</span>
                        <x-ui.badge :variant="$user->hasVerifiedEmail() ? 'success' : 'warning'">
                            {{ $user->hasVerifiedEmail() ? 'Verified' : 'Unverified' }}
                        </x-ui.badge>
                    </div>
                </div>
            </x-ui.card>

            <x-ui.card title="Change Password" subtitle="Ensure your account uses a strong password">
                <form method="POST" action="{{ route('profile.password') }}" class="space-y-4">
                    @csrf
                    @method('PUT')

                    <x-ui.input label="Current Password" name="current_password" type="password" icon="key-round" required />
                    <x-ui.input label="New Password" name="password" type="password" icon="lock" required />
                    <x-ui.input label="Confirm New Password" name="password_confirmation" type="password" icon="lock" required />

                    <x-ui.button type="submit" variant="navy" icon="shield" class="w-full">
                        Update Password
                    </x-ui.button>
                </form>
            </x-ui.card>
        </div>
    </div>
</x-layouts.app>
