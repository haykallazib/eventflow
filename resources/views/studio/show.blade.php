@php
  $nav = 'studio';
@endphp
@extends('layouts.app')
@section('title', __('Naskah AI'))
@section('heading', $event->name)
@section('content')
@php $types = \App\Models\Script::TYPES; @endphp
<div class="row sp" style="flex-wrap:wrap;gap:16px">
  <div><h1 class="t24">{{ __('Studio Naskah AI') }}</h1>
    <p class="muted">{{ $event->name }}</p></div>
  <a class="btn btn-s" href="{{ route('export.show', $event) }}"><i data-lucide="file-down" class="i"></i> {{ __('Pratinjau & Unduh PDF') }}</a>
</div>
@unless($usesAi)
  <div class="card pad row" style="gap:12px;background:var(--ai-soft);box-shadow:none"><i data-lucide="info" class="i aic"></i><span class="t14">{{ __('Mode contoh: kunci API AI belum diisi, naskah dibuat dari templat bawaan.') }}</span></div>
@endunless
<div class="tabs">
  @foreach($types as $k => $label)
    <a class="tab {{ $tab===$k?'on':'' }}" href="{{ route('studio.show', [$event, $k]) }}">{{ __($label) }}</a>
  @endforeach
</div>
@if($tab === 'sambutan')
  <div class="card pad t14" style="background:var(--ai-soft);box-shadow:none">
    {{ __('Draf dibuat untuk setiap sesi Sambutan di rundown. Setiap sesi memiliki versi formal dan versi nonformal yang lebih hangat dan santai, tetapi tetap sopan.') }}
  </div>
@elseif($tab === 'doa')
  <div class="card pad t14" style="background:var(--ai-soft);box-shadow:none">
    {{ __('Naskah doa dibuat otomatis menyesuaikan data acara yang sedang aktif, tanpa perlu memilih agama.') }}
  </div>
@endif

<div id="studio">
  <div class="skel col card pad" style="gap:16px">
    <div class="row b aic"><i data-lucide="sparkles" class="i"></i> {{ $tab === 'doa' ? __('Naskah doa sedang disiapkan...') : __('AI sedang menulis naskah...') }}</div>
    <div class="pbar"><i style="width:60%"></i></div>
    <div class="sk ai" style="width:92%"></div><div class="sk ai" style="width:80%"></div><div class="sk ai" style="width:88%"></div><div class="sk ai" style="width:60%"></div>
  </div>

  <div class="draft-wrap">
  @if($script)
    <form method="post" action="{{ route('studio.update', [$event, $tab]) }}" class="card pad col" style="gap:16px">
      @csrf @method('PUT')
      <div class="row sp" style="flex-wrap:wrap">
        <span class="t18">{{ __($types[$tab]) }}</span>
        <span class="row">@if($script->is_ai)<span class="badge ai"><i data-lucide="sparkles" class="i"></i>{{ __('Draf AI') }}</span>@else<span class="badge p">{{ __('Disunting') }}</span>@endif<span class="badge">v{{ $script->version }}</span></span>
      </div>
      @if($tab === 'doa')
        @foreach(['arabic' => ['Teks Arab', 'rtl', 'ar'], 'latin' => ['Latin', 'ltr', 'la'], 'meaning' => ['Artinya', 'ltr', 'id']] as $field => [$label, $direction, $language])
          <div class="col" style="gap:8px">
            <label class="lbl" for="prayer-{{ $field }}">{{ __($label) }}</label>
            <textarea class="inp script-editor prayer-editor prayer-editor--{{ $field }}" id="prayer-{{ $field }}" name="{{ $field }}" rows="{{ $field === 'arabic' ? 5 : 6 }}" dir="{{ $direction }}" lang="{{ $language }}">{{ old($field, $prayerSections[$field] ?? '') }}</textarea>
            @error($field)<div class="errtxt">{{ __($message) }}</div>@enderror
          </div>
        @endforeach
      @else
        <textarea class="inp script-editor" name="content" rows="20" dir="auto">{{ old('content', $scriptContent) }}</textarea>
        @error('content')<div class="errtxt">{{ __($message) }}</div>@enderror
      @endif
      <div class="row" style="justify-content:flex-end;flex-wrap:wrap">
        <button type="button" class="btn btn-s" onclick="navigator.clipboard.writeText(Array.from(this.form.querySelectorAll('textarea')).map(function(field){return field.value;}).join('\n\n'))"><i data-lucide="copy" class="i"></i> {{ __('Salin') }}</button>
        <button class="btn btn-p">{{ __('Simpan') }}</button>
      </div>
    </form>
    <form method="post" action="{{ route('studio.generate', [$event, $tab]) }}" class="gen" style="margin-top:16px">@csrf
      <button class="btn btn-aio"><i data-lucide="sparkles" class="i"></i> {{ $tab === 'doa' ? __('Buat Ulang Naskah Doa') : __('Buat Ulang dengan AI') }}</button></form>
  @else
    <div class="card empty">
      <span class="chip ai"><i data-lucide="sparkles" class="i"></i></span>
      <div class="t18">{{ __('Belum ada naskah') }} {{ __($types[$tab]) }}</div>
      <p class="muted">{{ $tab === 'doa' ? __('Template doa akan menyesuaikan nama acara yang sedang aktif.') : __('AI akan memakai data acara dan rundown Anda.') }}</p>
      <form method="post" action="{{ route('studio.generate', [$event, $tab]) }}" class="gen">@csrf
        <button class="btn btn-ai btn-lg"><i data-lucide="sparkles" class="i"></i> {{ __('Buat Naskah dengan AI') }}</button></form>
    </div>
  @endif
  </div>
</div>
@push('scripts')
<script>document.querySelectorAll('form.gen').forEach(function(f){f.addEventListener('submit',function(){document.getElementById('studio').classList.add('busy');f.querySelector('button').disabled=true;})});</script>
@endpush
@endsection
