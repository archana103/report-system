<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use App\Models\ReportCategory;
use App\Models\ReportList;
use App\Models\Blog;
use App\Models\PressRelease;
use App\Models\CaseStudy;
use App\Models\PriceTracker;
use App\Models\TradeDataset;
use App\Models\ArenaMarket;
use App\Models\ContactUs;
use App\Models\RequestForm;
use App\Models\Newsletter;
use App\Models\BlogRequest;
use App\Models\PriceTrackerLead;
use App\Models\TradeDataLead;
use App\Models\ArenaLead;
use App\Models\CapacityLead;
use App\Models\CapacityProduct;
use App\Models\ReportPurchase;
use Carbon\Carbon;

class DashboardController extends Controller
{
    public function index()
    {
        $weekAgo = Carbon::now()->subDays(7);
        $leadModels = [
            'Contact Us' => [ContactUs::class, '/admin/contact-us'],
            'Request Form' => [RequestForm::class, '/admin/request-form'],
            'Newsletter' => [Newsletter::class, '/admin/newsletters'],
            'Blog Requests' => [BlogRequest::class, '/admin/blog-requests'],
            'Price Tracker' => [PriceTrackerLead::class, '/admin/price-tracker-leads'],
            'Trade Data' => [TradeDataLead::class, '/admin/trade-data-leads'],
            'Arena' => [ArenaLead::class, '/admin/arena-leads'],
            'Capacity Atlas' => [CapacityLead::class, '/admin/capacity-atlas-leads'],
        ];

        $leads = [];
        foreach ($leadModels as $label => [$model, $url]) {
            $leads[] = [
                'label' => $label,
                'url' => $url,
                'total' => $model::count(),
                'week' => $model::where('created_at', '>=', $weekAgo)->count(),
            ];
        }

        $isPaid = fn ($q) => $q->whereIn(DB::raw('LOWER(payment_status)'), ['completed', 'success']);

        $stats = [
            'categories' => ReportCategory::count(),
            'reports' => ReportList::count(),
            'blogs' => Blog::count(),
            'pressReleases' => PressRelease::count(),
            'caseStudies' => CaseStudy::count(),
            'priceTrackers' => PriceTracker::count(),
            'tradeDatasets' => TradeDataset::count(),
            'arenaMarkets' => ArenaMarket::count(),
            'capacityProducts' => CapacityProduct::count(),
            'totalLeads' => array_sum(array_column($leads, 'total')),
            'weekLeads' => array_sum(array_column($leads, 'week')),
            'purchases' => ReportPurchase::count(),
            'paidPurchases' => $isPaid(ReportPurchase::query())->count(),
            'pendingPurchases' => ReportPurchase::count() - $isPaid(ReportPurchase::query())->count(),
        ];

        // Leads per day (last 30 days)
        $since = Carbon::today()->subDays(29);
        $perDay = array_fill_keys(
            collect(range(0, 29))->map(fn ($i) => $since->copy()->addDays($i)->toDateString())->all(),
            0
        );
        foreach ($leadModels as [$model, $url]) {
            $model::where('created_at', '>=', $since)
                ->selectRaw('DATE(created_at) as d, COUNT(*) as c')
                ->groupBy('d')->pluck('c', 'd')
                ->each(function ($c, $d) use (&$perDay) {
                    if (isset($perDay[$d])) $perDay[$d] += $c;
                });
        }
        $chart = $perDay;

        // Response rate for lead types that track a follow-up status (anything other than "new" = responded)
        $responses = [];
        foreach ([
            'Price Tracker' => [PriceTrackerLead::class, '/admin/price-tracker-leads'],
            'Trade Data' => [TradeDataLead::class, '/admin/trade-data-leads'],
            'Arena' => [ArenaLead::class, '/admin/arena-leads'],
            'Capacity Atlas' => [CapacityLead::class, '/admin/capacity-atlas-leads'],
        ] as $label => [$model, $url]) {
            $byStatus = $model::select('status', DB::raw('COUNT(*) as c'))->groupBy('status')->pluck('c', 'status')->all();
            $total = array_sum($byStatus);
            $new = $byStatus['new'] ?? 0;
            $responded = $total - $new;
            $responses[] = [
                'label' => $label,
                'url' => $url,
                'total' => $total,
                'responded' => $responded,
                'awaiting' => $new,
                'rate' => $total ? round($responded / $total * 100) : null,
                'byStatus' => $byStatus,
                'statuses' => $model::$statuses,
            ];
        }
        $respTotal = array_sum(array_column($responses, 'total'));
        $respDone = array_sum(array_column($responses, 'responded'));
        $overallRate = $respTotal ? round($respDone / $respTotal * 100) : null;

        $topReports = ReportPurchase::with('reportDetail')
            ->select('report_detail_id', DB::raw('COUNT(*) as total'))
            ->whereNotNull('report_detail_id')
            ->groupBy('report_detail_id')->orderByDesc('total')->take(5)->get();

        // Needs attention
        $staleCutoff = Carbon::now()->subDays(30);
        $awaiting = array_sum(array_column($responses, 'awaiting'));
        $attention = [
            ['label' => 'Enquiries awaiting a first response', 'count' => $awaiting, 'url' => '/admin/price-tracker-leads'],
            ['label' => 'Pending purchases older than 24h', 'count' => ReportPurchase::whereNotIn(DB::raw('LOWER(payment_status)'), ['completed', 'success'])->where('created_at', '<', Carbon::now()->subDay())->count(), 'url' => '/admin/purchases'],
            ['label' => 'Price trackers not updated in 30 days', 'count' => PriceTracker::where('updated_at', '<', $staleCutoff)->count(), 'url' => '/admin/price-trackers'],
            ['label' => 'Trade datasets not updated in 30 days', 'count' => TradeDataset::where('updated_at', '<', $staleCutoff)->count(), 'url' => '/admin/trade-datasets'],
            ['label' => 'Arena markets not updated in 30 days', 'count' => ArenaMarket::where('updated_at', '<', $staleCutoff)->count(), 'url' => '/admin/arena'],
            ['label' => 'Capacity Atlas products not updated in 30 days', 'count' => CapacityProduct::where('updated_at', '<', $staleCutoff)->count(), 'url' => '/admin/capacity-atlas'],
        ];

        $recentPurchases = ReportPurchase::with('reportDetail')->latest()->take(5)->get();
        $recentContacts = ContactUs::latest()->take(5)->get();

        return view('admin.dashboard.index', compact('stats', 'leads', 'recentPurchases', 'recentContacts', 'chart', 'responses', 'overallRate', 'respTotal', 'respDone', 'topReports', 'attention'));
    }

    public function profile()
    {
        return view('admin.account.profile');
    }

    public function sessions()
    {
        $sessionsData = DB::table('sessions')
            ->where('user_id', Auth::id())
            ->orderBy('last_activity', 'desc')
            ->get();

        $sessions = $sessionsData->map(function ($session) {
            $agent = $this->parseUserAgent($session->user_agent);
            return (object) [
                'id' => $session->id,
                'ip_address' => $session->ip_address,
                'is_current_device' => $session->id === request()->session()->getId(),
                'last_active' => Carbon::createFromTimestamp($session->last_activity)->format('d M Y \a\t H:i'),
                'browser' => $agent['browser'],
                'os' => $agent['os'],
            ];
        });

        return view('admin.account.sessions', compact('sessions'));
    }

    public function updateUsername(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email,' . Auth::id()
        ]);

        $user = Auth::user();
        if ($user) {
            $user->name = $request->name;
            $user->email = $request->email;
            $user->save();
            return redirect()->back()->with('success', 'Profile updated successfully.');
        }

        return redirect()->back()->with('error', 'Unauthorized');
    }

    public function logoutSession(Request $request, $id)
    {
        DB::table('sessions')
            ->where('id', $id)
            ->where('user_id', Auth::id())
            ->delete();

        return redirect()->back()->with('success', 'Session logged out successfully.');
    }

    public function logoutOtherSessions(Request $request)
    {
        DB::table('sessions')
            ->where('user_id', Auth::id())
            ->where('id', '!=', request()->session()->getId())
            ->delete();

        return redirect()->back()->with('success', 'Other sessions logged out successfully.');
    }

    private function parseUserAgent($userAgent)
    {
        $browser = 'Unknown Browser';
        $os = 'Unknown OS';

        if (!$userAgent) {
            return ['browser' => $browser, 'os' => $os];
        }

        // Detect OS
        if (preg_match('/windows|win32/i', $userAgent)) {
            $os = 'Windows';
        } elseif (preg_match('/macintosh|mac os x/i', $userAgent)) {
            $os = 'macOS';
        } elseif (preg_match('/linux/i', $userAgent)) {
            $os = 'Linux';
        } elseif (preg_match('/iphone|ipad|ipod/i', $userAgent)) {
            $os = 'iOS';
        } elseif (preg_match('/android/i', $userAgent)) {
            $os = 'Android';
        }

        // Detect Browser
        if (preg_match('/opr|opera/i', $userAgent)) {
            $browser = 'Opera';
        } elseif (preg_match('/edg/i', $userAgent)) {
            $browser = 'Edge';
        } elseif (preg_match('/chrome/i', $userAgent)) {
            $browser = 'Chrome';
        } elseif (preg_match('/safari/i', $userAgent)) {
            $browser = 'Safari';
        } elseif (preg_match('/firefox/i', $userAgent)) {
            $browser = 'Firefox';
        } elseif (preg_match('/msie|trident/i', $userAgent)) {
            $browser = 'Internet Explorer';
        }

        return ['browser' => $browser, 'os' => $os];
    }
}
