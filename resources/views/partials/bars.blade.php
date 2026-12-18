@php($values = array_map(fn ($point) => (float) $point['value'], $series))
@php($peak = $values ? max(1, max($values)) : 1)
<div class="bars">
    @foreach($series as $point)
        <div class="bar">
            <div class="bar-track"><div class="bar-fill" style="height: {{ max(3, (int) round($point['value'] * 100 / $peak)) }}%"></div></div>
            <span>{{ $point['label'] }}</span>
            <small>@money($point['value'])</small>
        </div>
    @endforeach
</div>
