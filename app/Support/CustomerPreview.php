<?php

namespace App\Support;

use App\Models\Customer;

/** Kleine Kundenvorschau für CRM: nur Kontakt und Adressen, keine Umsätze, Guthaben oder Angebote. */
final class CustomerPreview
{
    /** @return array{t: string, r: list<array{0: string, 1: string}>, u: string, ul: string} */
    public static function for(Customer $customer): array
    {
        return [
            't' => (string) $customer->company_name,
            'r' => collect([
                ['Kundennummer', $customer->customer_number],
                ['Ansprechpartner', $customer->contact_person],
                ['Kundengruppe', $customer->group?->name],
                ['E-Mail', $customer->email],
                ['Telefon / WhatsApp', $customer->phone],
                ['USt-Nummer', $customer->vat_number],
                ['Rechnungsadresse', Ui::address($customer, 'billing_')],
                ['Lieferadresse', Ui::address($customer, 'delivery_')],
                ['Hinweis', $customer->notes],
            ])->filter(fn (array $row) => filled($row[1]))->map(fn (array $row) => [$row[0], (string) $row[1]])->values()->all(),
            'u' => route('customers.edit', $customer),
            'ul' => 'Bearbeiten',
        ];
    }
}
