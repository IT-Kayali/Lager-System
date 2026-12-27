<?php

it('shows customer email like supplier contact information', function () {
    $customers = file_get_contents(resource_path('views/pages/customers/index.blade.php'));
    $suppliers = file_get_contents(resource_path('views/pages/suppliers/index.blade.php'));
    $contact = file_get_contents(resource_path('views/components/contact.blade.php'));

    // Kunden und Lieferanten zeigen Kontaktdaten über denselben Baustein.
    expect($customers)->toContain('customer-contact-stack')
        ->toContain('<x-contact :email="$customer->email"');
    expect($suppliers)->toContain('<x-contact :email="$supplier->email"');

    expect($contact)
        ->toContain('href="mailto:{{ $email }}"')
        ->toContain('bi bi-envelope')
        ->toContain('{{ $email }}')
        ->toContain('Keine E-Mail')
        ->toContain('<x-whatsapp-link');
});
