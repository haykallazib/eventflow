@foreach(['arabic' => ['Teks Arab', 'rtl', 'ar'], 'latin' => ['Latin', 'ltr', 'la'], 'meaning' => ['Artinya', 'ltr', 'id']] as $field => [$label, $direction, $language])
  <section class="prayer-section">
    <h3 class="prayer-label">{{ __($label) }}</h3>
    <div class="prayer-text prayer-text--{{ $field }}" dir="{{ $direction }}" lang="{{ $language }}">{{ $sections[$field] }}</div>
  </section>
@endforeach
