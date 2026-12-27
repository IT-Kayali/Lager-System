<x-settings-page id="login-appearance" title="Erscheinungsbild" sub="Logo, Name im Browser und Knopffarben">
    <div class="g2">
        <div class="stack">
            <x-section title="Logo und Browser">
                <form class="pad stack" method="POST" action="{{ route('settings.login-appearance.update') }}" enctype="multipart/form-data">
                    @csrf
                    @method('PUT')
                    {{-- Die Anmeldeseite zeigt nur Logo und Formular; die gespeicherten Texte bleiben erhalten. --}}
                    <input type="hidden" name="login_eyebrow" value="{{ $loginEyebrow }}">
                    <input type="hidden" name="login_title" value="{{ $loginTitle }}">
                    <input type="hidden" name="login_subtitle" value="{{ $loginSubtitle }}">
                    <x-field label="Seitenname" for="site_name" name="site_name" hint="Steht nach der Anmeldung im Browser-Tab." required>
                        <input id="site_name" name="site_name" class="in" value="{{ old('site_name', $siteName) }}" maxlength="80" required>
                    </x-field>
                    <div class="fg">
                        @foreach ([['login_logo', 'Logo', $loginLogoUrl, $loginLogoPath, 'Transparentes PNG oder WebP, höchstens 2 MB', 'remove_login_logo'], ['site_favicon', 'Browser-Symbol (Favicon)', $siteFaviconUrl, $siteFaviconPath, 'Quadratisches PNG oder WebP, höchstens 1 MB', 'remove_site_favicon']] as [$field, $label, $url, $path, $fileHint, $remove])
                            <x-field :label="$label" :for="$field" :name="$field">
                                <label class="drop">@if ($url)<img src="{{ $url }}" alt="" height="28">@else<i class="bi bi-image" aria-hidden="true"></i>@endif<span><b>Datei auswählen</b><small>{{ $url ? 'Aktuell: eigene Datei' : $fileHint }}</small></span><input class="vh" id="{{ $field }}" name="{{ $field }}" type="file" accept="image/png,image/jpeg,image/webp"></label>
                                @if ($url)<button class="btn plain bad" type="submit" name="{{ $remove }}" value="1" formnovalidate><i class="bi bi-trash" aria-hidden="true"></i>{{ $field === 'login_logo' ? 'Logo' : 'Symbol' }} entfernen</button>@endif
                            </x-field>
                        @endforeach
                    </div>
                    <div class="fact"><button class="btn pri" type="submit"><i class="bi bi-check-lg" aria-hidden="true"></i>Speichern</button></div>
                </form>
            </x-section>

            @include('pages.settings._button-appearance')
        </div>

        <x-section title="Vorschau">
            <div class="pad prev" id="button-preview">
                <x-logo />
                <span class="btn pri" id="primary-button-preview">Anmelden</span>
                <span class="btn" id="secondary-button-preview">Abbrechen</span>
            </div>
        </x-section>
    </div>
</x-settings-page>
