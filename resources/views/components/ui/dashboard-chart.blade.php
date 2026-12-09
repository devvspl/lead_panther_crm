@props(['id', 'config', 'label', 'hasData' => true])
<div wire:key="{{ $id }}-{{ md5(json_encode($config)) }}" class="relative h-full w-full min-w-0 text-muted" x-data="{
    status: 'loading', ready: null, observer: null,
    init() {
        this.ready = () => this.draw();
        window.addEventListener('lp:chartjs-ready', this.ready);
        this.$nextTick(() => { if (window.Chart) this.draw(); });
        this.observer = new MutationObserver(() => { if (window.Chart) this.draw(); });
        this.observer.observe(document.documentElement, { attributes: true, attributeFilter: ['class', 'style', 'data-theme'] });
    },
    draw() {
        const config = @js($config);
        const text = getComputedStyle(this.$el).color;
        config.options = { responsive: true, maintainAspectRatio: false, animation: false, ...config.options };
        config.options.plugins = { ...config.options.plugins };
        const legend = config.options.plugins.legend || {};
        config.options.plugins.legend = { ...legend, labels: { color: text, boxWidth: 10, font: { size: 10 }, ...legend.labels } };
        if (config.options.scales) Object.values(config.options.scales).forEach(scale => {
            scale.ticks = { color: text, font: { size: 10 }, ...scale.ticks };
            scale.grid = { color: text.replace('rgb(', 'rgba(').replace(')', ', 0.10)'), ...scale.grid };
        });
        try { this.status = window.initSafeChart(this.$refs.canvas, config) ? 'ready' : 'error'; }
        catch (error) { this.status = 'error'; }
    },
    destroy() {
        window.removeEventListener('lp:chartjs-ready', this.ready);
        this.observer?.disconnect();
        this.$refs.canvas?.__chartInstance?.destroy();
    }
}">
    <div wire:ignore class="absolute inset-0"><canvas id="{{ $id }}" x-ref="canvas" role="img" aria-label="{{ $label }}"></canvas></div>
    <p x-show="status === 'loading'" class="absolute inset-0 flex items-center justify-center text-xs">Loading chart...</p>
    <p x-show="status === 'error'" x-cloak class="absolute inset-0 flex items-center justify-center text-xs">Unable to display chart. Refresh to try again.</p>
    @unless($hasData)<p x-show="status === 'ready'" x-cloak class="absolute inset-0 flex items-center justify-center text-center text-xs pointer-events-none">No data for the selected filters</p>@endunless
    <table class="sr-only"><caption>{{ $label }}</caption><thead><tr><th>Category</th>@foreach($config['data']['datasets'] as $dataset)<th>{{ $dataset['label'] ?? $label }}</th>@endforeach</tr></thead><tbody>@foreach($config['data']['labels'] as $index => $name)<tr><th>{{ $name }}</th>@foreach($config['data']['datasets'] as $dataset)<td>{{ $dataset['data'][$index] ?? 0 }}</td>@endforeach</tr>@endforeach</tbody></table>
</div>
