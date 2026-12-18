<div class="stat {{ $tone ?? '' }}">
    <span class="stat-label">{{ $label }}</span>
    <strong class="stat-value">{{ $value }}</strong>
    @isset($hint)<small>{{ $hint }}</small>@endisset
</div>
