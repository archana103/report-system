@extends('layouts.public')

@section('content')
<section style="padding:90px 20px;background:#f8fafc;min-height:55vh;">
    <div style="max-width:560px;margin:0 auto;background:#fff;border:1px solid #e5e7eb;border-radius:16px;padding:40px 36px;text-align:center;font-family:Inter,Poppins,sans-serif;">
        <div style="width:56px;height:56px;margin:0 auto 18px;border-radius:50%;background:#e8f3fd;color:#0783df;font-size:26px;line-height:56px;">🔕</div>
        <h1 style="font-family:Poppins,sans-serif;font-size:24px;color:#111827;margin:0 0 10px;">Price alert stopped</h1>
        <p style="color:#4b5563;font-size:15px;line-height:1.6;margin:0 0 6px;">
            You will no longer receive this alert{{ $commodity ? ' for ' . $commodity : '' }}.
        </p>
        @if($condition)<p style="color:#6b7280;font-size:13.5px;margin:0 0 24px;">{{ $condition }}</p>@endif
        <a href="{{ $trackerUrl }}" style="display:inline-block;background:#0783df;color:#fff;text-decoration:none;font-weight:600;font-size:14px;padding:12px 22px;border-radius:8px;">Back to the price tracker</a>
    </div>
</section>
@endsection
