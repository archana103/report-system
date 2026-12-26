@extends('layouts.admin')

@section('header_title', 'Dashboard Overview')

@section('content')
<div class="h-full bg-gray-800/40 rounded-3xl p-8 shadow-2xl border border-gray-700/50 backdrop-blur-sm relative overflow-y-auto">
    <!-- Decorative Blob -->
    <div class="absolute -top-10 -right-10 w-40 h-40 bg-rose-500/20 rounded-full blur-3xl pointer-events-none"></div>
    
    <div class="relative z-10 max-w-6xl mx-auto space-y-8">
      
      <!-- Header -->
      @php $h = now()->hour; $greet = $h < 12 ? 'Good morning' : ($h < 17 ? 'Good afternoon' : 'Good evening'); @endphp
      <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-2">
        <div>
          <h1 class="text-3xl font-semibold text-white tracking-tight">{{ $greet }}, {{ auth()->user()->name }}</h1>
          <p class="text-sm text-gray-400 mt-1">Here's what's happening across your site today.</p>
        </div>
        <p class="text-sm text-gray-500">{{ now()->format('l, d F Y') }}</p>
      </div>

      @if($errors->any())
          <div class="bg-rose-500/10 border border-rose-500/30 text-rose-400 p-4 rounded-xl flex items-center gap-3">
            <svg class="w-6 h-6 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
            <div class="flex flex-col">
              @foreach ($errors->all() as $error)
                <span class="font-medium">{{ $error }}</span>
              @endforeach
            </div>
          </div>
      @endif

      @php
        $card = 'bg-gray-900/50 rounded-2xl p-5 border border-gray-800 shadow-inner hover:border-gray-600 transition-colors block';
        $groups = [
          'Content' => [
            ['Report Categories', $stats['categories'], '/admin/category-report'],
            ['Reports', $stats['reports'], '/admin/category-list'],
            ['Blogs', $stats['blogs'], '/admin/blogs'],
            ['Press Releases', $stats['pressReleases'], '/admin/press-release'],
            ['Case Studies', $stats['caseStudies'], '/admin/case-studies'],
          ],
          'Data Products' => [
            ['Price Trackers', $stats['priceTrackers'], '/admin/price-trackers'],
            ['Trade Datasets', $stats['tradeDatasets'], '/admin/trade-datasets'],
            ['Arena Markets', $stats['arenaMarkets'], '/admin/arena'],
          ],
        ];
      @endphp

      <!-- Attention row -->
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <a href="{{ url('/admin/purchases') }}" class="{{ $card }}">
          <p class="text-gray-400 text-sm mb-1">Total Purchases</p>
          <p class="text-3xl font-medium text-white">{{ $stats['purchases'] }}</p>
        </a>
        <a href="{{ url('/admin/purchases') }}" class="{{ $card }}">
          <p class="text-gray-400 text-sm mb-1">Paid</p>
          <p class="text-3xl font-medium text-emerald-400">{{ $stats['paidPurchases'] }}</p>
        </a>
        <a href="{{ url('/admin/purchases') }}" class="{{ $card }}">
          <p class="text-gray-400 text-sm mb-1">Pending / Unpaid</p>
          <p class="text-3xl font-medium text-amber-400">{{ $stats['pendingPurchases'] }}</p>
        </a>
        <div class="{{ $card }}">
          <p class="text-gray-400 text-sm mb-1">New Leads (7 days)</p>
          <p class="text-3xl font-medium text-rose-400">{{ $stats['weekLeads'] }} <span class="text-sm text-gray-500">of {{ $stats['totalLeads'] }}</span></p>
        </div>
      </div>

      @foreach($groups as $title => $items)
        <div>
          <h2 class="text-sm uppercase tracking-wider text-gray-500 mb-3">{{ $title }}</h2>
          <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-4">
            @foreach($items as [$label, $count, $link])
              <a href="{{ url($link) }}" class="{{ $card }}">
                <p class="text-gray-400 text-sm mb-1">{{ $label }}</p>
                <p class="text-3xl font-medium text-white">{{ $count }}</p>
              </a>
            @endforeach
          </div>
        </div>
      @endforeach

      <!-- Response rate -->
      @php
        $palette = ['new' => '#f59e0b', 'contacted' => '#38bdf8', 'qualified' => '#a78bfa', 'converted' => '#34d399', 'closed' => '#6b7280'];
        $R = 42; $C = 2 * M_PI * $R;
      @endphp
      <div class="bg-gray-900/50 rounded-2xl p-6 border border-gray-800 shadow-inner">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-6">
          <div>
            <h2 class="text-lg font-medium text-white">Enquiry Response Rate</h2>
            <p class="text-sm text-gray-400">Share of leads you have followed up (any status other than "New").</p>
          </div>
          <div class="text-right">
            <p class="text-3xl font-semibold {{ ($overallRate ?? 0) >= 80 ? 'text-emerald-400' : (($overallRate ?? 0) >= 50 ? 'text-amber-400' : 'text-rose-400') }}">{{ $overallRate !== null ? $overallRate.'%' : '—' }}</p>
            <p class="text-xs text-gray-500">{{ $respDone }} of {{ $respTotal }} overall</p>
          </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">
          @foreach($responses as $r)
            @php
              $rate = $r['rate'];
              $col = $rate === null ? '#374151' : ($rate >= 80 ? '#34d399' : ($rate >= 50 ? '#fbbf24' : '#fb7185'));
              $dash = $rate === null ? 0 : $C * $rate / 100;
            @endphp
            <a href="{{ url($r['url']) }}" class="block rounded-2xl bg-gray-800/40 border border-gray-700/60 p-5 hover:border-gray-500 transition-colors">
              <div class="flex items-center justify-between mb-4">
                <h3 class="font-medium text-white">{{ $r['label'] }}</h3>
                <span class="text-xs text-gray-400">{{ $r['total'] }} received</span>
              </div>
              <div class="flex items-center gap-5">
                <div class="relative w-28 h-28 shrink-0">
                  <svg viewBox="0 0 100 100" class="w-28 h-28 -rotate-90">
                    <circle cx="50" cy="50" r="{{ $R }}" fill="none" stroke="#1f2937" stroke-width="10"/>
                    <circle cx="50" cy="50" r="{{ $R }}" fill="none" stroke="{{ $col }}" stroke-width="10" stroke-linecap="round" stroke-dasharray="{{ $dash }} {{ $C }}"/>
                  </svg>
                  <div class="absolute inset-0 flex flex-col items-center justify-center">
                    <span class="text-2xl font-semibold text-white">{{ $rate !== null ? $rate.'%' : '—' }}</span>
                    <span class="text-[10px] uppercase tracking-wider text-gray-500">responded</span>
                  </div>
                </div>
                <dl class="text-sm space-y-1.5 flex-1">
                  <div class="flex justify-between"><dt class="text-gray-400">Received</dt><dd class="text-white font-medium">{{ $r['total'] }}</dd></div>
                  <div class="flex justify-between"><dt class="text-gray-400">Responded</dt><dd class="text-emerald-400 font-medium">{{ $r['responded'] }}</dd></div>
                  <div class="flex justify-between"><dt class="text-gray-400">Awaiting</dt><dd class="text-amber-400 font-medium">{{ $r['awaiting'] }}</dd></div>
                </dl>
              </div>

              {{-- status breakdown --}}
              <div class="mt-5">
                <div class="flex h-2.5 rounded-full overflow-hidden bg-gray-800">
                  @foreach($r['statuses'] as $key => $name)
                    @php $n = $r['byStatus'][$key] ?? 0; @endphp
                    @if($n && $r['total'])
                      <div style="width: {{ $n / $r['total'] * 100 }}%; background: {{ $palette[$key] ?? '#9ca3af' }}" title="{{ $name }}: {{ $n }}"></div>
                    @endif
                  @endforeach
                </div>
                <div class="flex flex-wrap gap-x-3 gap-y-1 mt-2.5">
                  @foreach($r['statuses'] as $key => $name)
                    <span class="flex items-center gap-1.5 text-xs text-gray-400"><span class="w-2 h-2 rounded-full" style="background: {{ $palette[$key] ?? '#9ca3af' }}"></span>{{ $name }} {{ $r['byStatus'][$key] ?? 0 }}</span>
                  @endforeach
                </div>
              </div>
            </a>
          @endforeach
        </div>

      </div>

      <!-- Chart + attention -->
      @php
        $max = max(1, max($chart));
        $days = array_keys($chart);
        $vals = array_values($chart);
        $bw = 100 / count($vals);
      @endphp
      <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 bg-gray-900/50 rounded-2xl p-6 border border-gray-800 shadow-inner">
          <div class="flex justify-between items-baseline mb-4">
            <h2 class="text-lg font-medium text-white">Leads — last 30 days</h2>
            <span class="text-sm text-gray-400">{{ array_sum($vals) }} total</span>
          </div>
          <svg viewBox="0 0 100 40" preserveAspectRatio="none" class="w-full h-40">
            @for($g = 1; $g <= 3; $g++)
              <line x1="0" x2="100" y1="{{ $g * 10 }}" y2="{{ $g * 10 }}" stroke="#374151" stroke-width="0.2" stroke-dasharray="1 1"/>
            @endfor
            @foreach($vals as $i => $v)
              @php $hgt = $v / $max * 38; @endphp
              <rect x="{{ $i * $bw + 0.4 }}" y="{{ 40 - $hgt }}" width="{{ $bw - 0.8 }}" height="{{ max($hgt, 0.4) }}" rx="0.4" fill="{{ $v ? '#818cf8' : '#1f2937' }}"><title>{{ \Carbon\Carbon::parse($days[$i])->format('d M') }}: {{ $v }}</title></rect>
            @endforeach
          </svg>
          <div class="flex justify-between text-xs text-gray-500 mt-2">
            <span>{{ \Carbon\Carbon::parse($days[0])->format('d M') }}</span>
            <span>Peak: {{ $max }}/day</span>
            <span>{{ \Carbon\Carbon::parse(end($days))->format('d M') }}</span>
          </div>
        </div>

        <div class="bg-gray-900/50 rounded-2xl p-6 border border-gray-800 shadow-inner">
          <h2 class="text-lg font-medium text-white mb-4">Needs Attention</h2>
          <div class="space-y-2">
            @foreach($attention as $a)
              <a href="{{ url($a['url']) }}" class="flex items-center justify-between gap-3 rounded-xl px-3 py-2.5 border {{ $a['count'] ? 'border-amber-500/30 bg-amber-500/10' : 'border-gray-800 bg-gray-800/30' }} hover:border-gray-600 transition-colors">
                <span class="text-sm {{ $a['count'] ? 'text-amber-200' : 'text-gray-400' }}">{{ $a['label'] }}</span>
                @if($a['count'])
                  <span class="text-sm font-semibold text-amber-400">{{ $a['count'] }}</span>
                @else
                  <span class="text-emerald-400 text-sm">✓</span>
                @endif
              </a>
            @endforeach
          </div>
        </div>
      </div>

      <!-- Leads & Enquiries -->
      <div class="bg-gray-900/50 rounded-2xl p-6 border border-gray-800 shadow-inner">
        <h2 class="text-xl font-medium text-white mb-4">Leads &amp; Enquiries</h2>
        <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-7 gap-3">
          @foreach($leads as $lead)
            <a href="{{ url($lead['url']) }}" class="rounded-xl bg-gray-800/60 border border-gray-700/60 p-3 hover:border-gray-500 transition-colors">
              <p class="text-xs text-gray-400 mb-1">{{ $lead['label'] }}</p>
              <p class="text-2xl font-medium text-white">{{ $lead['total'] }}</p>
              <p class="text-xs {{ $lead['week'] ? 'text-emerald-400' : 'text-gray-500' }}">+{{ $lead['week'] }} this week</p>
            </a>
          @endforeach
        </div>
      </div>

      <!-- Recent activity -->
      <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-gray-900/50 rounded-2xl p-6 border border-gray-800 shadow-inner">
          <div class="flex justify-between items-center mb-4">
            <h2 class="text-lg font-medium text-white">Recent Purchases</h2>
            <a href="{{ url('/admin/purchases') }}" class="text-sm text-indigo-400 hover:text-indigo-300">View all</a>
          </div>
          <div class="space-y-3">
            @forelse($recentPurchases as $pur)
              @php $ok = in_array(strtolower($pur->payment_status), ['completed','success']); @endphp
              <div class="flex justify-between items-center gap-3 text-sm">
                <div class="min-w-0">
                  <p class="text-gray-200 truncate">{{ $pur->full_name ?? 'Unknown' }}</p>
                  <p class="text-gray-500 truncate">{{ $pur->reportDetail->title ?? 'Report' }} · {{ $pur->created_at->diffForHumans() }}</p>
                </div>
                <span class="px-2 py-0.5 rounded-full text-xs border {{ $ok ? 'text-emerald-400 border-emerald-500/30 bg-emerald-500/10' : 'text-amber-400 border-amber-500/30 bg-amber-500/10' }}">{{ $pur->payment_status ?? 'Pending' }}</span>
              </div>
            @empty
              <p class="text-sm text-gray-500">No purchases yet.</p>
            @endforelse
          </div>
        </div>

        <div class="bg-gray-900/50 rounded-2xl p-6 border border-gray-800 shadow-inner">
          <div class="flex justify-between items-center mb-4">
            <h2 class="text-lg font-medium text-white">Latest Contact Enquiries</h2>
            <a href="{{ url('/admin/contact-us') }}" class="text-sm text-indigo-400 hover:text-indigo-300">View all</a>
          </div>
          <div class="space-y-3">
            @forelse($recentContacts as $c)
              <div class="text-sm">
                <p class="text-gray-200">{{ $c->full_name }} <span class="text-gray-500">· {{ $c->company_name }}</span></p>
                <p class="text-gray-500 truncate">{{ $c->email }} · {{ $c->created_at->diffForHumans() }}</p>
              </div>
            @empty
              <p class="text-sm text-gray-500">No enquiries yet.</p>
            @endforelse
          </div>
        </div>
      </div>

      <!-- Top reports -->
      <div class="bg-gray-900/50 rounded-2xl p-6 border border-gray-800 shadow-inner">
        <h2 class="text-lg font-medium text-white mb-4">Top Purchased Reports</h2>
        @php $topMax = max(1, $topReports->max('total') ?? 1); @endphp
        <div class="space-y-3">
          @forelse($topReports as $t)
            <div>
              <div class="flex justify-between text-sm mb-1">
                <span class="text-gray-200 truncate pr-4">{{ $t->reportDetail->title ?? 'Deleted report' }}</span>
                <span class="text-gray-400">{{ $t->total }}</span>
              </div>
              <div class="h-1.5 rounded-full bg-gray-800"><div class="h-1.5 rounded-full bg-gradient-to-r from-indigo-500 to-purple-500" style="width: {{ $t->total / $topMax * 100 }}%"></div></div>
            </div>
          @empty
            <p class="text-sm text-gray-500">No purchases yet.</p>
          @endforelse
        </div>
      </div>

      <!-- Quick actions -->
      <div class="bg-gray-900/50 rounded-2xl p-6 border border-gray-800 shadow-inner">
        <h2 class="text-lg font-medium text-white mb-4">Quick Actions</h2>
        <div class="flex flex-wrap gap-3 text-sm">
          @foreach([['Reports','/admin/category-list'],['Blogs','/admin/blogs'],['Press Releases','/admin/press-release'],['Case Studies','/admin/case-studies'],['Pricing','/admin/pricing-setup'],['Page SEO','/admin/page-seo'],['My Account','/admin/profile']] as [$l,$u])
            <a href="{{ url($u) }}" class="px-4 py-2 rounded-lg bg-gray-800 border border-gray-700 text-gray-200 hover:bg-gray-700 transition-colors">{{ $l }}</a>
          @endforeach
        </div>
      </div>

    </div>
  </div>
@endsection
