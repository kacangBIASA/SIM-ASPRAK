<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Sertifikat Asisten Praktikum</title>
@php
    $font = fn ($f) => str_replace(DIRECTORY_SEPARATOR, '/', resource_path("fonts/$f"));
@endphp
<style>
    @font-face { font-family: 'Archivo Black'; src: url('{{ $font('ArchivoBlack-Regular.ttf') }}') format('truetype'); }
    @font-face { font-family: 'Great Vibes'; src: url('{{ $font('GreatVibes-Regular.ttf') }}') format('truetype'); }
    @font-face { font-family: 'Open Sans'; font-weight: normal; src: url('{{ $font('OpenSans-Regular.ttf') }}') format('truetype'); }
    @font-face { font-family: 'Open Sans'; font-weight: bold; src: url('{{ $font('OpenSans-Bold.ttf') }}') format('truetype'); }
    @page { margin: 0; }
    body { margin: 0; font-family: 'Open Sans', sans-serif; color: #1f2430; }
    .halaman { position: relative; width: 841.89pt; height: 595.28pt; overflow: hidden; }
    .t { position: absolute; margin: 0; line-height: 1.32; }
</style>
</head>
<body>
@foreach ($halaman as $idx => $elemen)
    <div class="halaman" @if($idx < count($halaman) - 1) style="page-break-after: always;" @endif>
        <img src="{{ $latarUri }}" alt="" style="position: absolute; left: 0; top: 0; width: 841.89pt; height: 595.28pt;">
        @foreach ($elemen as $el)
            @if (!($el['visible'] ?? true)) @continue @endif
            @if ($el['type'] === 'image')
                <img src="{{ $logoUri }}" alt="" style="position: absolute; left: {{ $el['x'] }}pt; top: {{ $el['y'] }}pt; width: {{ $el['w'] }}pt;">
            @elseif ($el['type'] === 'line')
                <div style="position: absolute; left: {{ $el['x'] }}pt; top: {{ $el['y'] }}pt; width: {{ $el['w'] }}pt; height: {{ $el['h'] ?? 1.5 }}pt; background: {{ $el['color'] ?? '#8b0000' }};"></div>
            @else
                <p class="t" style="left: {{ $el['x'] }}pt; top: {{ $el['y'] }}pt; width: {{ $el['w'] ?? 601.89 }}pt; font-size: {{ $el['fontSize'] ?? 13 }}pt; font-family: '{{ $el['fontFamily'] ?? 'Open Sans' }}', sans-serif; color: {{ $el['color'] ?? '#1f2430' }}; text-align: {{ $el['align'] ?? 'center' }}; {{ !empty($el['bold']) ? 'font-weight: bold;' : '' }}">
                    @if (($el['id'] ?? '') === 'nilai_predikat' && $el['rendered'] === "Nilai {$el['item']['nilai']} Dengan Predikat {$el['item']['predikat']}")
                        Nilai <b>{{ $el['item']['nilai'] }}</b> Dengan Predikat <b>{{ $el['item']['predikat'] }}</b>
                    @else
                        {!! nl2br(e($el['rendered'])) !!}
                    @endif
                </p>
            @endif
        @endforeach
    </div>
@endforeach
</body>
</html>
