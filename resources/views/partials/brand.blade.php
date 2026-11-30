{{-- The application's logo, name and description (Settings page). --}}
<div class="brand">
@if ($brand['hasLogo'])
<div class="logo" aria-hidden="true"><img src="{{ route('brand.logo', ['v' => $brand['version']]) }}" alt=""></div>
@else
<div class="logo" aria-hidden="true">🐐</div>
@endif
<div>
<h1 data-no-i18n>{{ $brand['name'] }}</h1>
<p class="sub" data-no-i18n>{{ $brand['description'] }}</p>
{{ $extra ?? '' }}
</div>
</div>
