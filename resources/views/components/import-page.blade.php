{{-- Excel-Import: hochladen, Vorschau prüfen, übernehmen. Slots: fields, help und der Vorschau-Inhalt. --}}
@props(['title', 'back', 'backLabel', 'action', 'preview' => false, 'export' => null, 'exportLabel' => 'Aktuelle Daten exportieren', 'accept' => '.xlsx,.xls', 'columns' => null])
<x-layouts.premium :title="$title" :back="$back" :back-label="$backLabel">
    <ol class="steps flat">
        @foreach (['Datei wählen', 'Vorschau prüfen', 'Übernehmen'] as $index => $step)
            <li @class(['d' => $index <= (int) $preview, 'n' => $index === (int) $preview]) @if ($index === (int) $preview) aria-current="step" @endif>{{ $index + 1 }}. {{ $step }}</li>
        @endforeach
    </ol>

    @if ($errors->any())
        <div class="note w" role="alert"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i><span>@foreach ($errors->all() as $error)<span class="zl">{{ $error }}</span>@endforeach</span></div>
    @endif
    @if (session('import_errors'))
        <div class="note w" role="alert"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i><span>@foreach (session('import_errors') as $error)<span class="zl">{{ $error }}</span>@endforeach</span></div>
    @endif

    @if ($preview)
        {{ $slot }}
    @else
        <div class="one">
            <x-section title="Excel-Datei">
                <form class="pad stack" method="POST" action="{{ $action }}" enctype="multipart/form-data">
                    @csrf
                    {{ $fields ?? '' }}
                    <div class="f"><label class="drop big"><i class="bi bi-file-earmark-arrow-up" aria-hidden="true"></i><span><b>Excel-Datei auswählen</b><small>Vorher exportieren, bearbeiten und hier hochladen</small></span><input class="vh" type="file" id="excel_file" name="excel_file" accept="{{ $accept }}" aria-label="Excel-Datei" required></label></div>
                    <div class="fact">
                        <button class="btn pri" type="submit"><i class="bi bi-eye" aria-hidden="true"></i>Vorschau anzeigen</button>
                        @if ($export)<a class="btn" href="{{ $export }}"><i class="bi bi-download" aria-hidden="true"></i>{{ $exportLabel }}</a>@endif
                    </div>
                </form>
                <details class="hilf pad">
                    <summary>So funktioniert der Import</summary>
                    <ol>{{ $help ?? '' }}</ol>
                    @if ($columns)<p class="hint">Spalten: {{ $columns }}</p>@endif
                </details>
            </x-section>
        </div>
    @endif
</x-layouts.premium>
