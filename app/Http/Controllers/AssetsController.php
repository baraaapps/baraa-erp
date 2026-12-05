<?php

namespace App\Http\Controllers;

use App\Models\FixedAsset;
use App\Services\FixedAssetService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class AssetsController extends Controller
{
    public function __construct(protected FixedAssetService $assets)
    {
    }

    public function index(): View
    {
        $assets = FixedAsset::with('depreciations')
            ->orderByDesc('purchase_date')
            ->orderByDesc('id')
            ->paginate(20);

        $totals = [
            'cost' => round(FixedAsset::sum('purchase_cost'), 2),
            'accumulated' => round(FixedAsset::where('status', 'in_use')->get()->sum(fn (FixedAsset $a) => $a->accumulatedDepreciation()), 2),
            'book' => round(FixedAsset::where('status', 'in_use')->get()->sum(fn (FixedAsset $a) => $a->bookValue()), 2),
            'count' => FixedAsset::where('status', 'in_use')->count(),
            'disposed' => FixedAsset::where('status', 'disposed')->count(),
        ];

        return view('assets.index', compact('assets', 'totals'));
    }

    public function create(): View
    {
        return view('assets.form', ['asset' => new FixedAsset()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'category' => 'required|in:'.implode(',', array_keys(FixedAsset::CATEGORIES)),
            'purchase_date' => 'required|date',
            'purchase_cost' => 'required|numeric|min:0.01',
            'useful_life_months' => 'nullable|integer|min:1|max:1200',
            'useful_life_years' => 'nullable|numeric|min:0.25|max:100',
            'residual_value' => 'nullable|numeric|min:0',
            'location' => 'nullable|string|max:255',
            'payment_method' => 'required|in:cash,bank',
        ]);

        // العمر الإنتاجي: بالسنوات إن أُدخلت، وإلا بالأشهر.
        $months = ! empty($validated['useful_life_years'])
            ? (int) round((float) $validated['useful_life_years'] * 12)
            : (int) ($validated['useful_life_months'] ?? 0);

        if ($months < 1) {
            return back()->withInput()->withErrors(['useful_life_months' => 'أدخل العمر الإنتاجي بالسنوات أو بالأشهر.']);
        }

        try {
            $asset = $this->assets->createAsset([
                'name' => $validated['name'],
                'category' => $validated['category'],
                'purchase_date' => $validated['purchase_date'],
                'purchase_cost' => (float) $validated['purchase_cost'],
                'useful_life_months' => $months,
                'residual_value' => (float) ($validated['residual_value'] ?? 0),
                'location' => $validated['location'] ?? null,
                'payment_method' => $validated['payment_method'],
            ]);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['purchase_cost' => $e->getMessage()]);
        }

        return redirect()->route('assets.show', $asset)
            ->with('success', 'تم تسجيل الأصل وترحيل قيد الشراء بنجاح.');
    }

    public function show(FixedAsset $asset): View
    {
        $asset->load('depreciations.journalEntry');
        $schedule = $this->assets->schedule($asset);

        return view('assets.show', compact('asset', 'schedule'));
    }

    /** ترحيل الإهلاك الشهري (قيد واحد لكل الأصول النشطة). */
    public function runDepreciation(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'month' => 'required|regex:/^\d{4}-\d{2}$/',
        ]);

        $entry = $this->assets->runMonthly($validated['month']);

        if ($entry === null) {
            return back()->with('success', "لا يوجد إهلاك يُرحَّل لشهر {$validated['month']} — كل الأصول مُهلكة لهذا الشهر أصلًا.");
        }

        return back()->with('success', "تم ترحيل إهلاك شهر {$validated['month']} بالقيد {$entry->number} (إجمالي ".number_format($entry->totalDebit(), 2)." ر.س).");
    }

    /** استبعاد أصل (بيع أو شطب). */
    public function dispose(Request $request, FixedAsset $asset): RedirectResponse
    {
        $validated = $request->validate([
            'sale_price' => 'nullable|numeric|min:0',
            'date' => 'required|date',
            'payment_method' => 'required|in:cash,bank',
        ]);

        try {
            $entry = $this->assets->dispose(
                $asset,
                isset($validated['sale_price']) ? (float) $validated['sale_price'] : null,
                $validated['date'],
                $validated['payment_method']
            );
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['sale_price' => $e->getMessage()]);
        }

        return redirect()->route('assets.show', $asset)
            ->with('success', "تم استبعاد الأصل وترحيل قيد الاستبعاد {$entry->number}.");
    }
}
