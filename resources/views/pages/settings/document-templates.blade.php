@php
    $template = $templates->firstWhere('id', (int) request('vorlage')) ?? $templates->first();
    $files = 'image/png,image/jpeg,image/webp';
@endphp

<x-layouts.premium title="PDF-Vorlagen" subtitle="Angebot, Rechnung und Lieferschein" :back="auth()->user()->isAdmin() ? route('settings.index') : null" back-label="Einstellungen">
    @if ($template)
        <form class="frm" method="POST" action="{{ route('document-templates.update', $template) }}" enctype="multipart/form-data" data-dirty>
            @csrf
            @method('PUT')
            <div class="one stack">
                <nav class="seg" aria-label="Vorlage">
                    @foreach ($templates as $item)
                        <a href="{{ route('document-templates.index', ['vorlage' => $item->id]) }}" @if ($item->is($template)) aria-current="page" @endif>{{ $item->name }}</a>
                    @endforeach
                </nav>

                <x-section title="Vorlage">
                    <div class="pad fg">
                        <x-field label="Name der Vorlage" for="name" name="name" :full="! $template->show_logo" required>
                            <input id="name" name="name" class="in" value="{{ old('name', $template->name) }}" required>
                        </x-field>
                        @if ($template->show_logo)
                            <x-field label="MwSt." for="tax_rate" name="tax_rate">
                                <div class="uni"><input id="tax_rate" name="tax_rate" type="number" step="0.01" min="0" max="100" class="in num" value="{{ old('tax_rate', $template->tax_rate ?? 19) }}"><em>%</em></div>
                            </x-field>
                        @endif
                    </div>
                    <label class="row tg"><span class="g">Firmendaten anzeigen</span><input type="checkbox" class="sw" name="show_company_details" value="1" @checked($errors->any() ? old('show_company_details') : $template->show_company_details)></label>
                    <label class="row tg"><span class="g">Logo anzeigen</span><input type="checkbox" class="sw" name="show_logo" value="1" @checked($errors->any() ? old('show_logo') : $template->show_logo)></label>
                </x-section>

                <x-section title="Firma">
                    <div class="pad fg">
                        @foreach ([['company_name', 'Firmenname', '', $template->company_name], ['company_vat_id', 'USt-ID', 'z. B. DE319000676', $template->company_vat_id], ['company_street', 'Straße', '', $template->company_street], ['company_house_number', 'Hausnummer', '', $template->company_house_number], ['company_postal_code', 'PLZ', '', $template->company_postal_code], ['company_city', 'Stadt', '', $template->company_city], ['company_country', 'Land', '', $template->company_country ?: 'Deutschland'], ['company_phone', 'Telefon', '', $template->company_phone], ['company_email', 'E-Mail', '', $template->company_email], ['company_website', 'Website', 'z. B. www.alowidat.de', $template->company_website]] as [$field, $label, $placeholder, $value])
                            <x-field :label="$label" :for="$field" :name="$field">
                                <input id="{{ $field }}" name="{{ $field }}" class="in" @if ($field === 'company_email') type="email" @endif value="{{ old($field, $value) }}" placeholder="{{ $placeholder }}">
                            </x-field>
                        @endforeach
                    </div>
                </x-section>

                @foreach ([
                    ['Angebot und Rechnung', null, [['logo', 'Logo', $template->logo_path, 'PNG oder JPG, höchstens 4 MB'], ['background_image', 'PDF-Hintergrund', $template->background_image_path, 'A4 Hochformat als JPG oder PNG, höchstens 8 MB']]],
                    ['Lieferschein', 'Logo und Hintergrund gelten nur für den Lieferschein.', [['delivery_logo', 'Logo Lieferschein', $template->delivery_logo_path, 'PNG oder JPG, höchstens 4 MB'], ['delivery_background_image', 'PDF-Hintergrund Lieferschein', $template->delivery_background_image_path, 'A4 Hochformat als JPG oder PNG, höchstens 8 MB']]],
                ] as [$heading, $sub, $uploads])
                    <x-section :title="$heading" :sub="$sub">
                        <div class="pad fg">
                            @foreach ($uploads as [$field, $label, $path, $fileHint])
                                <x-field :label="$label" :for="$field" :name="$field">
                                    <label class="drop">@if ($path)<img src="{{ asset('storage/'.$path) }}" alt="" height="36">@else<i class="bi bi-image" aria-hidden="true"></i>@endif<span><b>Datei auswählen</b><small>{{ $path ? 'Aktuell: eigene Datei' : $fileHint }}</small></span><input class="vh" id="{{ $field }}" name="{{ $field }}" type="file" accept="{{ $files }}"></label>
                                    @if ($path)<label class="weg"><input class="chk" type="checkbox" name="remove_{{ $field }}" value="1"><span>Beim Speichern entfernen</span></label>@endif
                                </x-field>
                            @endforeach

                            @if ($loop->first)
                                <x-field label="Footer-Hinweise" for="footer_note" name="footer_note" full>
                                    <textarea id="footer_note" name="footer_note" rows="3" class="in">{{ old('footer_note', $template->footer_note) }}</textarea>
                                </x-field>
                            @else
                                <x-field label="Titel" for="delivery_title" name="delivery_title">
                                    <input id="delivery_title" name="delivery_title" class="in" value="{{ old('delivery_title', $template->delivery_title ?: ($template->show_logo ? 'Lieferschein' : 'Delivery Notice')) }}">
                                </x-field>
                                <x-field label="Versandart-Text" for="delivery_shipping_method_text" name="delivery_shipping_method_text">
                                    <input id="delivery_shipping_method_text" name="delivery_shipping_method_text" class="in" value="{{ old('delivery_shipping_method_text', $template->delivery_shipping_method_text ?: 'Lieferung oder Abholung') }}">
                                </x-field>
                                <x-field label="Einleitungstext" for="delivery_intro_text" name="delivery_intro_text" full>
                                    <textarea id="delivery_intro_text" name="delivery_intro_text" rows="3" class="in">{{ old('delivery_intro_text', $template->delivery_intro_text) }}</textarea>
                                </x-field>
                                <x-field label="Schlusssatz / Hinweis" for="delivery_footer_text" name="delivery_footer_text" full>
                                    <textarea id="delivery_footer_text" name="delivery_footer_text" rows="3" class="in">{{ old('delivery_footer_text', $template->delivery_footer_text) }}</textarea>
                                </x-field>
                            @endif
                        </div>
                        @if ($loop->last)
                            <details class="more" @if ($errors->hasAny(['delivery_date_label', 'delivery_customer_number_label', 'delivery_order_number_label', 'delivery_shipping_method_label', 'delivery_quantity_label', 'delivery_product_label', 'delivery_footer_left_text', 'delivery_footer_middle_text', 'delivery_footer_right_text'])) open @endif>
                                <summary>Beschriftungen und Fußzeile</summary>
                                <div class="pad fg">
                                    @foreach ([['delivery_date_label', 'Datum', 'Datum:', 'Date:'], ['delivery_customer_number_label', 'Kunden-Nr.', 'Kunden-Nr.:', 'Customer Nr.:'], ['delivery_order_number_label', 'Bestell-Nr.', 'Bestell-Nr.:', 'Order Nr.:'], ['delivery_shipping_method_label', 'Versandart', 'Versandart:', 'Shipping Method:'], ['delivery_quantity_label', 'Spalte Menge', 'Menge', 'Quantity'], ['delivery_product_label', 'Spalte Produkt / Bezeichnung', 'Bezeichnung', 'Product']] as [$field, $label, $german, $english])
                                        <x-field :label="$label" :for="$field" :name="$field">
                                            <input id="{{ $field }}" name="{{ $field }}" class="in" value="{{ old($field, $template->{$field} ?: ($template->show_logo ? $german : $english)) }}">
                                        </x-field>
                                    @endforeach
                                    @foreach ([['delivery_footer_left_text', 'Fußzeile links', 'z. B. Firmenname, Adresse, Land', 'Leer lassen = automatische Firmendaten verwenden.'], ['delivery_footer_middle_text', 'Fußzeile Mitte', 'z. B. Kontakt, Telefon, E-Mail, Website', 'Leer lassen = automatische Kontaktdaten verwenden.'], ['delivery_footer_right_text', 'Fußzeile rechts', 'z. B. USt-ID, Finanzamt, zusätzliche Hinweise', 'Leer lassen = USt-ID und Footer-Hinweis verwenden.']] as [$field, $label, $placeholder, $hint])
                                        <x-field :label="$label" :for="$field" :name="$field" :hint="$hint" full>
                                            <textarea id="{{ $field }}" name="{{ $field }}" rows="4" class="in" placeholder="{{ $placeholder }}">{{ old($field, $template->{$field}) }}</textarea>
                                        </x-field>
                                    @endforeach
                                </div>
                            </details>
                        @endif
                    </x-section>
                @endforeach
            </div>
            <x-save-bar :cancel="auth()->user()->isAdmin() ? route('settings.index') : route('dashboard')" label="Vorlage speichern" />
        </form>
    @else
        <div class="panel"><div class="empty">Noch keine Vorlagen vorhanden.</div></div>
    @endif
</x-layouts.premium>
