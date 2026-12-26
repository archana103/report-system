@extends('layouts.admin')

@section('header_title', 'My Account')

@php
  $input = 'w-full bg-gray-900/60 border border-gray-700 text-white px-4 py-2.5 rounded-xl focus:outline-none focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 transition-colors';
  $eye = '<svg class="w-5 h-5 eye-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>';
@endphp

@section('content')
<div class="min-h-full bg-gray-800/40 rounded-3xl p-8 shadow-2xl border border-gray-700/50 backdrop-blur-sm">
  <div class="w-full space-y-8">
    @include('admin.account._nav')

    {{-- Profile --}}
    <section class="grid grid-cols-1 lg:grid-cols-3 gap-6">
      <div>
        <h2 class="text-lg font-medium text-white">Profile Information</h2>
        <p class="text-sm text-gray-400 mt-1">Update your account's name and email address.</p>
      </div>
      <form action="{{ route('admin.dashboard.update_profile') }}" method="POST" class="lg:col-span-2 bg-gray-900/50 rounded-2xl p-6 border border-gray-800 space-y-5">
        @csrf
        <div>
          <label for="name" class="block text-sm font-medium text-gray-300 mb-1.5">Name</label>
          <input id="name" name="name" type="text" value="{{ old('name', auth()->user()->name) }}" required class="{{ $input }}">
          @error('name')<p class="text-xs text-rose-400 mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
          <label for="email" class="block text-sm font-medium text-gray-300 mb-1.5">Email address</label>
          <input id="email" name="email" type="email" value="{{ old('email', auth()->user()->email) }}" required class="{{ $input }}">
          @error('email')<p class="text-xs text-rose-400 mt-1">{{ $message }}</p>@enderror
        </div>
        <div class="pt-4 border-t border-gray-800 flex justify-end">
          <button type="submit" class="bg-indigo-600 hover:bg-indigo-500 text-white text-sm font-medium py-2.5 px-6 rounded-xl shadow-lg shadow-indigo-500/20 transition-all">Save changes</button>
        </div>
      </form>
    </section>

    <hr class="border-gray-700/50">

    {{-- Password --}}
    <section class="grid grid-cols-1 lg:grid-cols-3 gap-6">
      <div>
        <h2 class="text-lg font-medium text-white">Change Password</h2>
        <p class="text-sm text-gray-400 mt-1">Use a long, random password to keep your account secure.</p>
      </div>
      <form id="passwordForm" action="{{ route('admin.change_password') }}" method="POST" class="lg:col-span-2 bg-gray-900/50 rounded-2xl p-6 border border-gray-800 space-y-5">
        @csrf
        @foreach([['current_password','Current password'],['new_password','New password'],['new_password_confirmation','Confirm new password']] as [$f,$l])
          <div>
            <label for="{{ $f }}" class="block text-sm font-medium text-gray-300 mb-1.5">{{ $l }}</label>
            <div class="relative">
              <input type="password" id="{{ $f }}" name="{{ $f }}" required autocomplete="{{ $f === 'current_password' ? 'current-password' : 'new-password' }}" class="{{ $input }} pr-12"
                @if($f === 'new_password') pattern="(?=.*[a-z])(?=.*[A-Z])(?=.*[^a-zA-Z0-9]).{8,64}" title="8-64 characters with an uppercase letter, a lowercase letter and a symbol" @endif>
              <button type="button" onclick="togglePassword('{{ $f }}', this)" class="absolute right-4 top-1/2 -translate-y-1/2 text-gray-400 hover:text-indigo-400 transition-colors" aria-label="Toggle password visibility">{!! $eye !!}</button>
            </div>
            @if($f === 'new_password')
              <p class="text-xs text-gray-500 mt-1.5">8–64 characters, with an uppercase letter, a lowercase letter and a symbol.</p>
            @endif
            @error($f)<p class="text-xs text-rose-400 mt-1">{{ $message }}</p>@enderror
          </div>
        @endforeach
        <div class="pt-4 border-t border-gray-800 flex justify-end">
          <button type="submit" class="bg-indigo-600 hover:bg-indigo-500 text-white text-sm font-medium py-2.5 px-6 rounded-xl shadow-lg shadow-indigo-500/20 transition-all">Update password</button>
        </div>
      </form>
    </section>
  </div>
</div>
@endsection

@section('scripts')
<script>
  const eyeOn = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>';
  const eyeOff = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"></path>';
  function togglePassword(id, btn) {
    const input = document.getElementById(id), icon = btn.querySelector('.eye-icon');
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    icon.innerHTML = show ? eyeOff : eyeOn;
    btn.classList.toggle('text-indigo-400', show);
  }
  document.getElementById('passwordForm').addEventListener('submit', function (e) {
    if (document.getElementById('new_password').value !== document.getElementById('new_password_confirmation').value) {
      e.preventDefault();
      alert('New passwords do not match.');
    }
  });
</script>
@endsection
