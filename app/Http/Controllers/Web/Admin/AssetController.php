<?php

namespace App\Http\Controllers\Web\Admin;

use App\Enums\AssetStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreAssetRequest;
use App\Http\Requests\Admin\UpdateAssetRequest;
use App\Models\Customer;
use App\Models\CustomerAsset;
use App\Models\CustomerWorksite;
use App\Models\Material;
use App\Services\CodeGeneratorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AssetController extends Controller
{
    public function __construct(
        private readonly CodeGeneratorService $codeGenerator,
    ) {}

    public function index(Request $request): View
    {
        $search = trim($request->string('search')->toString());
        $customerId = $request->string('customer_id')->toString();
        $worksiteId = $request->string('worksite_id')->toString();
        $assetType = $request->string('asset_type')->toString();
        $status = $request->string('status')->toString();

        $assets = CustomerAsset::query()
            ->with(['worksite.customer.user', 'worksite.district', 'worksite.town'])
            ->withCount('complaints')
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('asset_tag', 'like', "%{$search}%")
                        ->orWhere('asset_type', 'like', "%{$search}%")
                        ->orWhere('brand', 'like', "%{$search}%")
                        ->orWhere('model', 'like', "%{$search}%")
                        ->orWhere('serial_number', 'like', "%{$search}%")
                        ->orWhere('location_label', 'like', "%{$search}%")
                        ->orWhereHas('worksite', function ($wq) use ($search): void {
                            $wq->where('site_name', 'like', "%{$search}%")
                                ->orWhere('site_code', 'like', "%{$search}%");
                        });
                });
            })
            ->when($customerId !== '', function ($q) use ($customerId): void {
                $q->whereHas('worksite', fn ($wq) => $wq->where('customer_id', $customerId));
            })
            ->when($worksiteId !== '', fn ($q) => $q->where('worksite_id', $worksiteId))
            ->when($assetType !== '', fn ($q) => $q->where('asset_type', $assetType))
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        $summary = [
            'total' => CustomerAsset::query()->count(),
            'active' => CustomerAsset::query()->where('status', AssetStatus::Active->value)->count(),
            'attention' => CustomerAsset::query()->whereIn('status', [AssetStatus::Faulty->value, AssetStatus::UnderRepair->value])->count(),
            'expiring_soon' => CustomerAsset::query()
                ->whereNotNull('warranty_expires_at')
                ->whereBetween('warranty_expires_at', [now()->toDateString(), now()->addDays(30)->toDateString()])
                ->count(),
        ];

        $customers = Customer::query()->with('user:id,name')->orderBy('customer_code')->get();
        $worksites = CustomerWorksite::query()
            ->with('customer.user:id,name')
            ->orderBy('site_name')
            ->get();

        $assetTypes = $this->resolvedAssetTypes();
        $statuses = AssetStatus::options();

        return view('admin.assets.index', compact(
            'assets',
            'summary',
            'customers',
            'worksites',
            'assetTypes',
            'statuses',
            'search',
            'customerId',
            'worksiteId',
            'assetType',
            'status',
        ));
    }

    public function create(Request $request): View
    {
        $worksites = CustomerWorksite::query()
            ->with(['customer.user:id,name', 'district:id,name', 'town:id,name'])
            ->orderBy('site_name')
            ->get();

        $selectedWorksiteId = $request->query('worksite_id');
        $assetTypes = $this->resolvedAssetTypes(includeExistingAssets: false);
        $statuses = AssetStatus::options();

        return view('admin.assets.create', compact(
            'worksites',
            'selectedWorksiteId',
            'assetTypes',
            'statuses',
        ));
    }

    public function store(StoreAssetRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $tag = trim((string) ($data['asset_tag'] ?? ''));
        $assetTag = $tag !== '' ? strtoupper($tag) : $this->codeGenerator->nextAssetCode();

        $asset = CustomerAsset::query()->create([
            'worksite_id' => (int) $data['worksite_id'],
            'asset_tag' => $assetTag,
            'asset_type' => $data['asset_type'],
            'brand' => $data['brand'] ?? null,
            'model' => $data['model'] ?? null,
            'serial_number' => $data['serial_number'] ?? null,
            'location_label' => $data['location_label'] ?? null,
            'installed_at' => $data['installed_at'] ?? null,
            'warranty_expires_at' => $data['warranty_expires_at'] ?? null,
            'status' => $data['status'],
            'specifications' => $this->cleanSpecifications($data['specifications'] ?? null),
            'notes' => $data['notes'] ?? null,
        ]);

        return redirect()->route('admin.assets.show', $asset)
            ->with('success', "Equipment asset {$asset->asset_tag} registered.");
    }

    public function show(CustomerAsset $asset): View
    {
        $asset->load([
            'worksite.customer.user',
            'worksite.district',
            'worksite.town',
            'complaints' => fn ($q) => $q->with([
                'category',
                'priority',
                'activeAssignment.technician.user',
            ])->latest(),
        ]);

        $statuses = AssetStatus::options();

        return view('admin.assets.show', compact('asset', 'statuses'));
    }

    public function edit(CustomerAsset $asset): View
    {
        $asset->load(['worksite.customer.user']);

        $worksites = CustomerWorksite::query()
            ->with(['customer.user:id,name', 'district:id,name', 'town:id,name'])
            ->orderBy('site_name')
            ->get();

        $assetTypes = $this->resolvedAssetTypes($asset->asset_type);
        $statuses = AssetStatus::options();

        return view('admin.assets.edit', compact(
            'asset',
            'worksites',
            'assetTypes',
            'statuses',
        ));
    }

    public function update(UpdateAssetRequest $request, CustomerAsset $asset): RedirectResponse
    {
        $data = $request->validated();

        $asset->update([
            'worksite_id' => (int) $data['worksite_id'],
            'asset_tag' => strtoupper(trim($data['asset_tag'])),
            'asset_type' => $data['asset_type'],
            'brand' => $data['brand'] ?? null,
            'model' => $data['model'] ?? null,
            'serial_number' => $data['serial_number'] ?? null,
            'location_label' => $data['location_label'] ?? null,
            'installed_at' => $data['installed_at'] ?? null,
            'warranty_expires_at' => $data['warranty_expires_at'] ?? null,
            'status' => $data['status'],
            'specifications' => $this->cleanSpecifications($data['specifications'] ?? null),
            'notes' => $data['notes'] ?? null,
        ]);

        return redirect()->route('admin.assets.show', $asset)
            ->with('success', "Asset {$asset->asset_tag} updated.");
    }

    public function updateStatus(Request $request, CustomerAsset $asset): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::enum(AssetStatus::class)],
        ]);

        $asset->update(['status' => $validated['status']]);

        return back()->with('success', "Asset {$asset->asset_tag} status updated to {$asset->statusEnum()->label()}.");
    }

    public function destroy(CustomerAsset $asset): RedirectResponse
    {
        $tag = $asset->asset_tag;
        $asset->delete();

        return redirect()->route('admin.assets.index')
            ->with('success', "Asset {$tag} archived from active inventory.");
    }

    /**
     * @param  array<string, mixed>|null  $specs
     * @return array<string, string>|null
     */
    private function cleanSpecifications(?array $specs): ?array
    {
        if (! is_array($specs)) {
            return null;
        }

        $cleaned = [];
        foreach ($specs as $key => $value) {
            $trimmed = trim((string) $value);
            if ($trimmed !== '') {
                $cleaned[$key] = $trimmed;
            }
        }

        return $cleaned !== [] ? $cleaned : null;
    }

    /**
     * @return array<string, string>
     */
    private function resolvedAssetTypes(?string $currentType = null, bool $includeExistingAssets = true): array
    {
        $types = Material::query()
            ->active()
            ->orderBy('name')
            ->pluck('name', 'name')
            ->all();

        if ($includeExistingAssets) {
            $existingTypes = CustomerAsset::query()
                ->distinct()
                ->pluck('asset_type')
                ->filter()
                ->all();

            foreach ($existingTypes as $type) {
                if (! array_key_exists($type, $types)) {
                    $types[$type] = CustomerAsset::ASSET_TYPES[$type] ?? (string) $type;
                }
            }
        }

        if ($currentType && ! array_key_exists($currentType, $types)) {
            $types[$currentType] = CustomerAsset::ASSET_TYPES[$currentType] ?? $currentType;
        }

        return $types;
    }
}
