@extends('layouts.admin')

@section('header_title', 'My Account')

@section('content')
<div class="min-h-full bg-gray-800/40 rounded-3xl p-8 shadow-2xl border border-gray-700/50 backdrop-blur-sm">
    <div class="w-full space-y-8">
      @include('admin.account._nav')

      <!-- Login Sessions Section -->
      <div class="bg-gray-900/50 rounded-2xl p-6 border border-gray-800 shadow-inner">
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-6 gap-4">
          <div>
            <h2 class="text-lg font-medium text-white mb-1">Login Sessions</h2>
            <p class="text-sm text-gray-400">Devices currently signed in to your admin account. Sign out any you don't recognise.</p>
          </div>
          <form action="{{ route('admin.dashboard.logout_other_sessions') }}" method="POST" data-confirm="This will sign out every other device that is logged in to your account." data-confirm-title="Sign out other sessions" data-confirm-label="Sign out">
            @csrf
            @method('DELETE')
            <button 
              type="submit"
              class="bg-rose-500/10 hover:bg-rose-500/20 text-rose-500 border border-rose-500/30 font-medium py-2 px-4 rounded-lg transition-colors whitespace-nowrap text-sm"
            >
              Sign out all other sessions
            </button>
          </form>
        </div>

        <div class="overflow-x-auto">
          <table class="w-full text-left text-sm text-gray-400">
            <thead class="text-xs text-gray-500 uppercase bg-gray-800/50 border-b border-gray-700">
              <tr>
                <th scope="col" class="px-4 py-3">Device & Browser</th>
                <th scope="col" class="px-4 py-3">IP Address</th>
                <th scope="col" class="px-4 py-3">Last Active</th>
                <th scope="col" class="px-4 py-3 text-right">Action</th>
              </tr>
            </thead>
            <tbody>
              @forelse ($sessions as $session)
              <tr class="border-b border-gray-800 last:border-0 hover:bg-gray-800/20 transition-colors">
                <td class="px-4 py-4 font-medium text-gray-300">
                  <div class="flex items-center gap-2">
                    @if(in_array($session->os, ['macOS', 'Windows', 'Linux']))
                      <svg class="w-5 h-5 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path></svg>
                    @else
                      <svg class="w-5 h-5 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z"></path></svg>
                    @endif
                    <span>{{ $session->os }} - {{ $session->browser }}</span>
                  </div>
                </td>
                <td class="px-4 py-4">{{ $session->ip_address }}</td>
                <td class="px-4 py-4">
                  @if($session->is_current_device)
                    <span class="text-emerald-400 font-medium">This device </span>
                  @else
                    <span>{{ $session->last_active }}</span>
                  @endif
                </td>
                <td class="px-4 py-4 text-right">
                  @if(!$session->is_current_device)
                    <form action="{{ route('admin.dashboard.logout_session', $session->id) }}" method="POST" class="inline" data-confirm="This device will be signed out of the admin panel." data-confirm-title="Sign out session" data-confirm-label="Sign out">
                      @csrf
                      @method('DELETE')
                      <button 
                        type="submit"
                        class="text-gray-400 hover:text-rose-400 transition-colors"
                        title="Sign out this session"
                      >
                        <svg class="w-5 h-5 inline-block" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path></svg>
                      </button>
                    </form>
                  @endif
                </td>
              </tr>
              @empty
              <tr>
                <td colspan="4" class="px-4 py-6 text-center text-gray-500">No active sessions found.</td>
              </tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>


    </div>
</div>
@endsection
