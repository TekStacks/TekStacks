@foreach (app(\App\Frontend\AnalyticsScripts::class)->all() as $script)
    @if (\Illuminate\Support\Facades\Route::has($script))
        <script type="module" src="{{ route($script) }}"></script>
    @endif
@endforeach
