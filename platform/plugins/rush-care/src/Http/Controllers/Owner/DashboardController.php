<?php

namespace Botble\RushCare\Http\Controllers\Owner;

use Botble\RushCare\Domain\BusinessDate;
use Botble\RushCare\Models\DailySummary;
use Botble\RushCare\Models\Shop;
use Botble\RushCare\Services\OnboardingService;
use Botble\RushCare\Services\ShopReport;
use Botble\RushCare\Support\ShopContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** The owner's Today page: the day's money, the week, best sellers and what needs action. */
class DashboardController extends Controller
{
    public function __invoke(ShopContext $context, ShopReport $report, OnboardingService $onboarding): View
    {
        // Pharmacists and attendants sell; the day's money is the owner's view.
        abort_unless(Gate::allows('rc.view-owner'), 403);

        $shop = Shop::query()->findOrFail($context->requireShopId());
        $today = BusinessDate::of(now(), $shop->timezone);
        $yesterday = (new \DateTimeImmutable($today))->modify('-1 day')->format('Y-m-d');

        return view('plugins/rush-care::owner.dashboard', [
            'shop' => $shop,
            'canManageStock' => true,
            'today' => $today,
            'day' => $report->day($today),
            'yesterday' => $report->day($yesterday),
            'series' => $report->series($today),
            'top' => $report->topSellers($today),
            'stockValue' => $report->stockValue($today),
            'attention' => $report->attention($today),
            'perAttendant' => $report->perAttendant($today),
            'expiring' => $report->expiring($today)->take(6),
            'credit' => $report->creditList()->where('owed', '>', 0)->take(5),
            'cashCount' => $report->cashCount($today),
            'cashExpected' => $report->cashExpected($today),
            'summary' => DailySummary::query()->where('business_date', $today)->first(),
            'setup' => $onboarding->show($shop) ? $onboarding->steps($shop) : null,
        ]);
    }

    /** The owner hides the setup checklist. */
    public function finishSetup(ShopContext $context, OnboardingService $onboarding): RedirectResponse
    {
        abort_unless(Gate::allows('rc.view-owner'), 403);
        $onboarding->finish(Shop::query()->findOrFail($context->requireShopId()));

        return redirect()->route('rush-care.counter.owner');
    }
}
