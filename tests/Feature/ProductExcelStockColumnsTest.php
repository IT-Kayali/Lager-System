<?php

use App\Http\Controllers\ProductExcelController;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Offer;
use App\Models\OfferItem;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * ERP H: Der Excel-Produktexport enthält die verfügbare Menge nur zur
 * Anzeige (kein Gesamtbestand); der Import ändert Lagermengen nie.
 */
beforeEach(function () {
    $this->manager = User::factory()->create(['role' => User::ROLE_MANAGER, 'is_active' => true]);

    $this->product = Product::query()->create(['name' => 'Bestand Exportprodukt', 'unit' => 'gram', 'minimum_stock' => 0]);
    ProductBatch::query()->create(['product_id' => $this->product->id, 'quantity' => 100, 'received_at' => now()->subDays(2)->toDateString()]);
    ProductBatch::query()->create(['product_id' => $this->product->id, 'quantity' => 50.5, 'received_at' => now()->subDay()->toDateString()]);

    $group = CustomerGroup::query()->create(['name' => 'Bestand Gruppe', 'slug' => 'bestand-gruppe', 'color' => '#D4AD16']);
    $customer = Customer::query()->create(['customer_group_id' => $group->id, 'company_name' => 'Bestand Kunde']);
    $offer = Offer::query()->create([
        'customer_id' => $customer->id, 'user_id' => $this->manager->id, 'status' => Offer::STATUS_OFFER,
        'template_type' => 'with_company', 'document_type' => 'offer', 'subtotal' => 0, 'total' => 0,
        'reserved_until' => now()->addHours(72),
    ]);
    OfferItem::query()->create([
        'offer_id' => $offer->id, 'product_id' => $this->product->id, 'product_name' => $this->product->name,
        'product_code' => 'BE-1', 'quantity' => 30, 'unit_price' => 1, 'line_total' => 30,
    ]);
});

/**
 * @return array{0: \PhpOffice\PhpSpreadsheet\Spreadsheet, 1: string}
 */
function exportProductWorkbook(Tests\TestCase $test, User $user): array
{
    $response = $test->actingAs($user)->get(route('products.excel.export'))->assertOk();
    $path = $response->baseResponse->getFile()->getPathname();

    return [IOFactory::load($path), $path];
}

it('exportiert nur die verfügbare Menge als Anzeigespalte', function () {
    [$spreadsheet, $path] = exportProductWorkbook($this, $this->manager);

    try {
        $sheet = $spreadsheet->getSheetByName('Produkte');

        expect($sheet->rangeToArray('A1:I1')[0])->toBe([
            'name', 'manufacturer_designation', 'serial_number', ProductExcelController::AVAILABLE_STOCK_HEADER,
            'unit', 'minimum_stock', 'supplier', 'description', '_internal_id',
        ]);
        expect($sheet->getColumnDimension('I')->getVisible())->toBeFalse()
            ->and($sheet->getColumnDimension('D')->getVisible())->toBeTrue()
            ->and($sheet->getCell('J1')->getValue())->toBeNull()
            ->and($sheet->rangeToArray('A1:I1')[0])->not->toContain('Gesamtbestand (nur Anzeige)');

        expect($sheet->getCell('A2')->getValue())->toBe('Bestand Exportprodukt')
            ->and((float) $sheet->getCell('D2')->getValue())->toBe(120.5)
            ->and($sheet->getCell('E2')->getValue())->toBe('gram');
    } finally {
        $spreadsheet->disconnectWorksheets();
        @unlink($path);
    }
});

it('ignoriert geänderte Bestandsspalten beim Import und ändert keine Lagermengen', function () {
    [$spreadsheet, $exportPath] = exportProductWorkbook($this, $this->manager);
    $sheet = $spreadsheet->getSheetByName('Produkte');
    $sheet->setCellValue('H2', 'Neue Beschreibung');
    $sheet->setCellValue('D2', 9999);

    $uploadPath = tempnam(sys_get_temp_dir(), 'erp-h-');
    (new Xlsx($spreadsheet))->save($uploadPath);
    $spreadsheet->disconnectWorksheets();
    @unlink($exportPath);

    $upload = new UploadedFile($uploadPath, 'produkte.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

    $preview = $this->post(route('products.excel.import'), ['excel_file' => $upload, 'import_mode' => 'update'])->assertOk();
    $this->post(route('products.excel.import.confirm'), [
        'preview_token' => $preview->viewData('previewToken'),
        'selected_rows' => [2],
    ])->assertRedirect(route('products.index'));

    $product = $this->product->fresh();
    expect($product->description)->toBe('Neue Beschreibung')
        ->and((float) $product->total_stock)->toBe(150.5)
        ->and((float) $product->available_stock)->toBe(120.5)
        ->and(ProductBatch::query()->where('product_id', $product->id)->orderBy('id')->pluck('quantity')->map(fn ($q) => (float) $q)->all())->toBe([100.0, 50.5]);
});

it('weist im Importformular darauf hin, dass Bestandsspalten ignoriert werden', function () {
    $this->actingAs($this->manager)->get(route('products.excel.import.form'))
        ->assertOk()
        ->assertSee('wird beim Import ignoriert');
});
