@extends('layout.legacy')

@section('content')
<x-page>
<x-account.link href="{{ route('account.show', [], false) }}" class="inline-flex min-h-[44px] items-center gap-1.5 text-[15px] font-semibold">
<x-icon path="M15 18l-6-6 6-6" size="16" />
Back to your details
</x-account.link>
<h1 class="!m-0 !mb-2 !mt-2 !block !p-0 text-[clamp(28px,4vw,36px)] font-bold !leading-tight text-slate-900">Your API keys</h1>
<p class="!m-0 !mb-6 max-w-[640px] text-lg leading-relaxed text-slate-600">Each call to the <x-account.link href="{{ WEBPATH }}api/">OpenAustralia API</x-account.link> needs one of these keys, so we can see how the API is used and show you your own use.</p>
<x-account.status />
@if ($errors->any())
<div role="alert" class="mb-6 box-border max-w-[720px] rounded-xl border-2 border-solid border-rose-700 bg-rose-50 px-5 py-4">
<ul class="!m-0 !pl-5 text-[15px] leading-loose">
@foreach ($errors->all() as $error)
<li>{{ $error }}</li>
@endforeach
</ul>
</div>
@endif
<x-card aria-labelledby="keys-heading" class="max-w-[800px]">
<h2 id="keys-heading" class="!m-0 !mb-4 !block !p-0 text-2xl font-bold text-slate-900">Your keys</h2>
@if ($keys->isEmpty())
<p class="!m-0 text-[15px] text-slate-600">You don't have any keys yet. Make one below.</p>
@else
<ul class="!m-0 list-none !p-0">
@foreach ($keys as $key)
@php $calls = $usage->get($key->api_key); @endphp
<li class="border-0 border-t border-solid border-slate-200 py-5">
<h3 class="!m-0 !block !p-0 text-lg font-bold text-slate-900">{{ $key->name ?? 'Unnamed key' }}</h3>
<p class="!m-0 !mt-1 font-mono text-lg text-slate-900 [overflow-wrap:anywhere]">{{ $key->api_key }}</p>
<p class="!m-0 !mt-1 text-[15px] text-slate-600">{{ match ((int) $key->commercial) { 1 => 'Commercial key', -1 => 'Key', default => 'Non-commercial key' } }}, made {{ \Illuminate\Support\Carbon::parse($key->created)->format('j F Y') }}. @if ($key->disabled)Disabled by OpenAustralia.@elseif ($key->expires_at){{ \Illuminate\Support\Carbon::parse($key->expires_at)->isPast() ? 'Expired' : 'Expires' }} {{ \Illuminate\Support\Carbon::parse($key->expires_at)->format('j F Y') }}.@else Never expires.@endif</p>
<p class="!m-0 !mt-1 text-[15px] text-slate-700">Calls in the last 24 hours: {{ (int) ($calls->day ?? 0) }}, week: {{ (int) ($calls->week ?? 0) }}, month: {{ (int) ($calls->month ?? 0) }}, all time: {{ (int) ($calls->total ?? 0) }}</p>
<div class="mt-3 flex flex-wrap items-end gap-3">
<form method="post" action="{{ route('account.api-keys.update', ['key' => $key->id], false) }}" class="flex flex-wrap items-end gap-3">
@csrf
@method('PUT')
<div>
<label for="name-{{ $key->id }}" class="block text-base font-bold text-slate-900">Name</label>
<input id="name-{{ $key->id }}" name="name" type="text" value="{{ $key->name }}" maxlength="100" class="mt-2 box-border block min-h-[44px] w-full rounded border border-solid border-slate-500 bg-white px-3 py-2.5 text-base text-slate-900">
</div>
<x-account.button>Rename</x-account.button>
</form>
<form method="post" action="{{ route('account.api-keys.destroy', ['key' => $key->id], false) }}">
@csrf
@method('DELETE')
<x-account.button>Delete</x-account.button>
</form>
</div>
</li>
@endforeach
</ul>
@endif
</x-card>
<form method="post" action="{{ route('account.api-keys.store', [], false) }}" aria-label="Make a new key" class="mt-8 flex max-w-[800px] flex-col gap-5 rounded-2xl bg-white p-5 shadow-lg md:p-8">
@csrf
<h2 class="!m-0 !block !p-0 text-2xl font-bold text-slate-900">Make a new key</h2>
<x-account.field name="name" label="Name" :value="old('name')" maxlength="100" hint="So you can tell your keys apart." />
<fieldset class="m-0 border-0 p-0">
<legend class="p-0 text-base font-bold text-slate-900">Is it for</legend>
<label class="mr-6 inline-flex min-h-[44px] items-center gap-2"><input type="radio" name="commercial" value="0" @checked(old('commercial') === '0')> Non-commercial use</label>
<label class="inline-flex min-h-[44px] items-center gap-2"><input type="radio" name="commercial" value="1" @checked(old('commercial') === '1')> Commercial use</label>
</fieldset>
<fieldset class="m-0 border-0 p-0">
<legend class="p-0 text-base font-bold text-slate-900">It stops working after</legend>
@foreach ($expiries as $days => $label)
<label class="mr-6 inline-flex min-h-[44px] items-center gap-2"><input type="radio" name="expiry" value="{{ $days }}" @checked((string) old('expiry', 365) === (string) $days)> {{ $label }}</label>
@endforeach
</fieldset>
<div>
<label for="reason" class="block text-base font-bold text-slate-900">What are you going to use it for?</label>
<textarea id="reason" name="reason" rows="5" maxlength="2000" class="mt-2 box-border block w-full rounded border border-solid border-slate-500 bg-white px-3 py-2.5 text-base text-slate-900">{{ old('reason') }}</textarea>
</div>
<div><x-account.button variant="primary">Make the key</x-account.button></div>
</form>
</x-page>
@endsection
