<?php

use App\Models\ActivityLog;
use App\Models\BranchWithdrawal;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Offer;
use App\Models\OfferItem;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Services\YearlySalesReportService;
use App\Support\YearlySalesReportWorkbook;
use Carbon\CarbonImmutable;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Jahresübersicht Verkauf je Monat (Excel/PDF):
 * erledigte Bestellungen, vereinbarte Preise, Monat nach Dokumentdatum,
 * Netto/MwSt./Brutto wie auf der Rechnung, Mengen je Einheit, Kategorien,
 * Top-Produkte/-Kunden und ausgegebene Filialausgänge.
 */
function yearlyCustomer(string $company): Customer
{
    $suffix = substr(md5($company.microtime()), 0, 6);
    $group = CustomerGroup::query()->create(['name' => 'Jahr Gruppe '.$suffix, 'slug' => 'jahr-gruppe-'.$suffix, 'color' => '#D4AD16']);

    return Customer::query()->create([
        'customer_group_id' => $group->id,
        'company_name' => $company,
        'contact_person' => 'Kontakt '.$company,
        'phone_country_code' => '+49',
    ]);
}

/**
 * @param  list<array{0: Product, 1: float, 2: float}>  $items  [Produkt, Menge, Zeilensumme]
 */
function yearlyOffer(Customer $customer, string $status, CarbonImmutable $created, array $items, array $attributes = []): Offer
{
    $total = array_sum(array_column($items, 2));
    $offer = Offer::query()->create(array_merge([
        'customer_id' => $customer->id,
        'status' => $status,
        'template_type' => 'with_company',
        'document_type' => 'offer',
        'shipping_method' => 'Abholung',
        'subtotal' => $total,
        'total' => $total,
        'vat_rate' => 0,
    ], $attributes));
    Offer::query()->whereKey($offer->id)->update(['created_at' => $created, 'updated_at' => $created]);

    foreach ($items as [$product, $quantity, $line]) {
        OfferItem::query()->create([
            'offer_id' => $offer->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'product_code' => 'J-'.$product->id,
            'quantity' => $quantity,
            'unit' => $product->unit,
            'unit_price' => $quantity > 0 ? round($line / $quantity, 4) : 0,
            'line_total' => $line,
        ]);
    }

    return $offer->fresh();
}

function yearlyWithdrawal(string $branch, string $status, CarbonImmutable $processed, array $items, string $number): void
{
    $withdrawal = BranchWithdrawal::query()->create([
        'product_id' => $items[0][0]->id,
        'user_id' => auth()->id(),
        'withdrawal_number' => $number,
        'branch_name' => $branch,
        'status' => $status,
        'processed_at' => $processed,
        'quantity' => 0,
        'stock_before' => 0,
        'stock_after' => 0,
        'batch_allocations' => [],
        'note' => 'Jahresübersicht-Test',
    ]);

    foreach ($items as [$product, $quantity]) {
        $withdrawal->items()->create([
            'product_id' => $product->id,
            'quantity' => $quantity,
            'stock_before' => 0,
            'stock_after' => 0,
            'batch_allocations' => [],
        ]);
    }
}

beforeEach(function () {
    $this->manager = User::factory()->create(['role' => User::ROLE_MANAGER, 'is_active' => true]);
    $this->actingAs($this->manager);
    $this->year = (int) now()->year;
    $this->at = fn (int $month, int $day = 10) => CarbonImmutable::create($this->year, $month, $day, 12);

    $oilCategory = ProductCategory::query()->create(['name' => 'Jahr Öl']);
    $bottleCategory = ProductCategory::query()->create(['name' => 'Jahr Flaschen']);

    $this->oil = Product::query()->create(['name' => 'Jahr Duft', 'unit' => 'gram', 'minimum_stock' => 0]);
    $this->oil->categories()->attach($oilCategory->id);
    $this->alcohol = Product::query()->create(['name' => 'Jahr Alkohol', 'unit' => 'liter', 'minimum_stock' => 0]);
    $this->bottle = Product::query()->create(['name' => 'Jahr Flasche', 'unit' => 'piece', 'minimum_stock' => 0]);
    $this->bottle->categories()->attach($bottleCategory->id);

    $this->alpha = yearlyCustomer('Alpha Parfüm');
    $this->beta = yearlyCustomer('Beta Duft');
});

it('ordnet Bestellungen nach Dokumentdatum zu und rechnet Netto, Versand, MwSt. und Brutto wie die Rechnung', function () {
    // März: Abholung ohne MwSt. – erstellt im Januar, im März bearbeitet → zählt im März.
    yearlyOffer($this->alpha, Offer::STATUS_COMPLETED, ($this->at)(1), [[$this->oil, 2500, 250.00], [$this->bottle, 100, 50.00]], [
        'content_updated_at' => ($this->at)(3),
        'completed_at' => ($this->at)(4),
    ]);
    // März: Lieferung mit 19 % MwSt., Versand 11,90 brutto → 10,00 netto + 1,90 MwSt.
    yearlyOffer($this->beta, Offer::STATUS_COMPLETED, ($this->at)(3, 15), [[$this->alcohol, 5, 100.00]], [
        'shipping_method' => 'Lieferung',
        'shipping_price_gross' => 11.90,
        'vat_rate' => 19,
    ]);
    // Abholung mit Versandpreis: Versand wird nicht berechnet.
    yearlyOffer($this->beta, Offer::STATUS_COMPLETED, ($this->at)(5), [[$this->oil, 500, 40.00]], [
        'shipping_method' => 'Abholung',
        'shipping_price_gross' => 9.99,
    ]);
    // Nicht erledigt / storniert / anderes Jahr: zählen nicht.
    yearlyOffer($this->alpha, Offer::STATUS_CANCELLED, ($this->at)(3), [[$this->oil, 9000, 900.00]]);
    yearlyOffer($this->alpha, Offer::STATUS_OFFER, ($this->at)(3), [[$this->oil, 9000, 900.00]]);
    yearlyOffer($this->alpha, Offer::STATUS_COMPLETED, CarbonImmutable::create($this->year - 1, 12, 31, 12), [[$this->oil, 9000, 900.00]]);

    $report = app(YearlySalesReportService::class)->build($this->year);
    $march = $report['months'][3];

    expect($report['months'][1]['orders'])->toBe(0)
        ->and($march['orders'])->toBe(2)
        ->and($march['customers'])->toBe(2)
        ->and($march['goods_net'])->toEqual(400.0)
        ->and($march['shipping_net'])->toEqual(10.0)
        ->and($march['vat'])->toEqual(20.9)
        ->and($march['gross'])->toEqual(430.9)
        ->and($march['average_net'])->toEqual(205.0)
        ->and($march['units'])->toEqual(['gram' => 2.5, 'piece' => 100.0, 'liter' => 5.0])
        ->and($report['months'][5]['shipping_net'])->toEqual(0.0)
        ->and($report['months'][5]['gross'])->toEqual(40.0)
        ->and($report['totals']['orders'])->toBe(3)
        ->and($report['totals']['goods_net'])->toEqual(440.0)
        ->and($report['totals']['gross'])->toEqual(470.9)
        ->and($report['totals']['units'])->toEqual(['gram' => 3.0, 'piece' => 100.0, 'liter' => 5.0]);
});

it('liefert Kategorien, Top-Produkte und Top-Kunden mit vereinbarten Preisen', function () {
    yearlyOffer($this->alpha, Offer::STATUS_COMPLETED, ($this->at)(2), [[$this->oil, 1000, 300.00], [$this->bottle, 10, 5.00]]);
    yearlyOffer($this->beta, Offer::STATUS_COMPLETED, ($this->at)(6), [[$this->oil, 500, 120.00], [$this->alcohol, 2, 30.00]]);

    $report = app(YearlySalesReportService::class)->build($this->year);

    expect(array_column($report['categories']['revenue'], 'category'))->toBe(['Jahr Öl', 'Ohne Kategorie', 'Jahr Flaschen'])
        ->and($report['categories']['revenue'][0]['months'][2])->toEqual(300.0)
        ->and($report['categories']['revenue'][0]['months'][6])->toEqual(120.0)
        ->and($report['categories']['revenue'][0]['total'])->toEqual(420.0)
        ->and($report['categories']['quantity'][0])->toMatchArray(['category' => 'Jahr Öl', 'unit_label' => 'kg', 'total' => 1.5])
        ->and($report['top_products'][0])->toMatchArray(['product_name' => 'Jahr Duft', 'quantity' => 1.5, 'unit_label' => 'kg', 'revenue' => 420.0, 'orders' => 2])
        ->and($report['top_customers'][0])->toMatchArray(['company_name' => 'Alpha Parfüm', 'orders' => 1, 'goods_net' => 305.0])
        ->and($report['top_customers'][1]['company_name'])->toBe('Beta Duft');
});

it('zählt nur ausgegebene Filialausgänge je Monat, Filiale und Einheit', function () {
    yearlyWithdrawal(BranchWithdrawal::BRANCH_MAIN, BranchWithdrawal::STATUS_ISSUED, ($this->at)(4), [[$this->oil, 1500], [$this->bottle, 20]], 'JAHR-1');
    yearlyWithdrawal(BranchWithdrawal::BRANCH_MAIN, BranchWithdrawal::STATUS_ISSUED, ($this->at)(4, 20), [[$this->oil, 500]], 'JAHR-2');
    yearlyWithdrawal(BranchWithdrawal::BRANCH_DEZ, BranchWithdrawal::STATUS_ISSUED, ($this->at)(7), [[$this->alcohol, 3]], 'JAHR-3');
    yearlyWithdrawal(BranchWithdrawal::BRANCH_DEZ, BranchWithdrawal::STATUS_OPEN, ($this->at)(7), [[$this->oil, 9000]], 'JAHR-4');

    $branches = app(YearlySalesReportService::class)->build($this->year)['branches'];
    $counts = collect($branches['counts'])->keyBy('branch');
    $rows = collect($branches['quantity'])->mapWithKeys(fn ($row) => [$row['branch'].' '.$row['unit_label'] => $row]);

    expect($counts[BranchWithdrawal::BRANCH_MAIN]['months'][4])->toBe(2)
        ->and($counts[BranchWithdrawal::BRANCH_DEZ]['total'])->toBe(1)
        ->and($rows[BranchWithdrawal::BRANCH_MAIN.' kg']['months'][4])->toEqual(2.0)
        ->and($rows[BranchWithdrawal::BRANCH_MAIN.' Stück']['total'])->toEqual(20.0)
        ->and($rows[BranchWithdrawal::BRANCH_DEZ.' L']['months'][7])->toEqual(3.0)
        ->and($rows->has(BranchWithdrawal::BRANCH_DEZ.' kg'))->toBeFalse();
});

it('erzeugt die Excel-Datei mit fünf Blättern, echten Zahlen und Summenformeln', function () {
    yearlyOffer($this->alpha, Offer::STATUS_COMPLETED, ($this->at)(3), [[$this->oil, 1000, 100.00]], [
        'shipping_method' => 'Lieferung', 'shipping_price_gross' => 11.90, 'vat_rate' => 19,
    ]);

    $report = app(YearlySalesReportService::class)->build($this->year);
    $path = tempnam(sys_get_temp_dir(), 'jahr').'.xlsx';
    (new PhpOffice\PhpSpreadsheet\Writer\Xlsx(app(YearlySalesReportWorkbook::class)->build($report)))->save($path);
    $book = IOFactory::load($path);
    @unlink($path);
    $sheet = $book->getSheetByName('Monatsübersicht');

    expect($book->getSheetNames())->toBe(['Monatsübersicht', 'Kategorien', 'Produkte', 'Top-Kunden', 'Filialausgänge'])
        ->and($sheet->getCell('A4')->getValue())->toBe('März')
        ->and($sheet->getCell('D4')->getValue())->toEqual(100.0)
        ->and($sheet->getCell('E4')->getValue())->toEqual(10.0)
        ->and($sheet->getCell('F4')->getValue())->toEqual(20.9)
        ->and($sheet->getCell('G4')->getValue())->toEqual(130.9)
        ->and($sheet->getCell('A14')->getValue())->toBe('Jahr '.$this->year)
        ->and($sheet->getCell('G14')->getValue())->toBe('=SUM(G2:G13)')
        ->and((float) $sheet->getCell('G14')->getCalculatedValue())->toEqual(130.9)
        ->and($sheet->getCell('I1')->getValue())->toBe('Menge (kg)')
        ->and($sheet->getCell('I4')->getValue())->toEqual(1.0);

    $products = $book->getSheetByName('Produkte');
    expect($products->getCell('B2')->getValue())->toBe('Jahr Duft')
        ->and($products->getCell('D2')->getValue())->toEqual(1.0)
        ->and($products->getCell('B3')->getValue())->toBe('Summe kg')
        ->and($products->getCell('F3')->getValue())->toBe('=SUM(F2:F2)');
});

it('listet alle verkauften Produkte je Einheit nach Menge absteigend mit Umsatz', function () {
    $smallOil = Product::query()->create(['name' => 'Jahr Duft Klein', 'unit' => 'gram', 'minimum_stock' => 0]);
    yearlyOffer($this->alpha, Offer::STATUS_COMPLETED, ($this->at)(2), [[$this->oil, 1000, 300.00], [$smallOil, 4000, 200.00], [$this->bottle, 10, 5.00]]);
    yearlyOffer($this->beta, Offer::STATUS_COMPLETED, ($this->at)(6), [[$this->oil, 500, 120.00], [$this->alcohol, 2, 30.00]]);
    // Storniert: erscheint nicht in der Liste.
    $cancelledOnly = Product::query()->create(['name' => 'Jahr Storno Duft', 'unit' => 'gram', 'minimum_stock' => 0]);
    yearlyOffer($this->beta, Offer::STATUS_CANCELLED, ($this->at)(6), [[$cancelledOnly, 9000, 999.00]]);

    $groups = app(YearlySalesReportService::class)->build($this->year, 1)['products'];

    expect(array_column($groups, 'unit_label'))->toBe(['kg', 'L', 'Stück'])
        // Mehr Menge vor mehr Umsatz: 4 kg (200 €) vor 1,5 kg (420 €).
        ->and(array_column($groups[0]['rows'], 'product_name'))->toBe(['Jahr Duft Klein', 'Jahr Duft'])
        ->and($groups[0]['rows'][0])->toMatchArray(['quantity' => 4.0, 'revenue' => 200.0, 'orders' => 1])
        ->and($groups[0]['rows'][1])->toMatchArray(['quantity' => 1.5, 'revenue' => 420.0, 'orders' => 2])
        ->and($groups[0])->toMatchArray(['quantity' => 5.5, 'revenue' => 620.0])
        ->and($groups[1]['rows'][0])->toMatchArray(['product_name' => 'Jahr Alkohol', 'quantity' => 2.0, 'revenue' => 30.0])
        ->and($groups[2]['rows'][0])->toMatchArray(['product_name' => 'Jahr Flasche', 'quantity' => 10.0, 'revenue' => 5.0]);

    $html = view('pdf.yearly-sales-report', app(YearlySalesReportService::class)->build($this->year, 10) + [
        'service' => app(YearlySalesReportService::class), 'companyName' => 'Test', 'logoDataUri' => null,
    ])->render();
    $text = preg_replace('/\s+/', ' ', strip_tags($html));

    expect($text)->toContain('Alle verkauften Produkte '.$this->year)
        ->toMatch('/Einheit kg 2 Produkte · Menge 5,5 kg · Warenwert netto 620,00 € .*? 1 Jahr Duft Klein 4 kg 200,00 € 32,3 % 1 2 Jahr Duft 1,5 kg 420,00 € 67,7 % 2 Summe kg 5,5 kg 620,00 € 100 %/')
        ->toMatch('/Einheit Stück 1 Produkt · Menge 10 Stück · Warenwert netto 5,00 € .*? 1 Jahr Flasche 10 Stück 5,00 € 100,0 % 1 Summe Stück 10 Stück 5,00 € 100 %/')
        ->not->toContain('Menge im Vergleich')
        ->not->toContain('Jahr Storno Duft');
});

it('lädt Excel und PDF als Manager herunter und protokolliert den Export', function () {
    yearlyOffer($this->alpha, Offer::STATUS_COMPLETED, ($this->at)(3), [[$this->oil, 1000, 100.00]]);

    $excel = $this->get(route('statistics.yearly.excel', ['year' => $this->year]))->assertOk();
    expect($excel->headers->get('content-disposition'))->toContain('jahresuebersicht-'.$this->year.'.xlsx');

    $pdf = $this->get(route('statistics.yearly.pdf', ['year' => $this->year]))->assertOk();
    expect($pdf->headers->get('content-type'))->toBe('application/pdf')
        ->and($pdf->getContent())->toStartWith('%PDF')
        ->and(ActivityLog::query()->where('action', 'statistics.yearly_report')->count())->toBe(2);

    $html = $this->get(route('statistics.index'))->assertOk()->getContent();
    expect($html)->toContain('Jahresübersicht')
        ->toContain(route('statistics.yearly.excel'))
        ->toContain(route('statistics.yearly.pdf'))
        ->toContain('<option value="'.$this->year.'">');
});

it('zeigt die Jahresübersicht auch ohne Verkäufe als leere Übersicht', function () {
    $report = app(YearlySalesReportService::class)->build($this->year);

    expect($report['totals']['orders'])->toBe(0)
        ->and($report['top_products'])->toBe([])
        ->and(app(YearlySalesReportService::class)->years())->toBe([$this->year]);

    $view = view('pdf.yearly-sales-report', $report + [
        'service' => app(YearlySalesReportService::class), 'companyName' => 'Test', 'logoDataUri' => null,
    ])->render();
    expect($view)->toContain('Keine Verkäufe im Jahr '.$this->year);
});

it('lehnt ungültige Jahre ab', function () {
    $this->get(route('statistics.yearly.excel', ['year' => 1999]))->assertSessionHasErrors('year');
    $this->get(route('statistics.yearly.pdf', ['year' => 'abc']))->assertSessionHasErrors('year');
    $this->get(route('statistics.yearly.pdf'))->assertSessionHasErrors('year');
});

it('verweigert Verkauf, Lager und CRM den Export', function (string $role) {
    $this->actingAs(User::factory()->create(['role' => $role, 'is_active' => true]));

    $this->get(route('statistics.yearly.excel', ['year' => $this->year]))->assertForbidden();
    $this->get(route('statistics.yearly.pdf', ['year' => $this->year]))->assertForbidden();
})->with([User::ROLE_SALES, User::ROLE_WAREHOUSE, User::ROLE_CRM]);

it('leitet Gäste zur Anmeldung um', function () {
    auth()->logout();

    $this->get(route('statistics.yearly.excel', ['year' => $this->year]))->assertRedirect(route('login'));
});
