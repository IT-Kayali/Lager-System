<?php

use App\Models\BranchWithdrawal;
use App\Models\Product;
use App\Models\User;
use App\Services\StatisticsService;

/**
 * Statistik: meistgefragte Produkte je Filiale aus ausgegebenen Filialausgängen.
 * Mengen je Einheit (Gramm → kg), Rangfolge kg vor L vor Stück, „Mehr anzeigen“ ab Platz 11.
 */
function branchRankingWithdrawal(string $branch, string $status, array $items, string $number): BranchWithdrawal
{
    $first = array_key_first($items);
    $withdrawal = BranchWithdrawal::query()->create([
        'product_id' => $items[$first][0]->id,
        'user_id' => auth()->id(),
        'withdrawal_number' => $number,
        'branch_name' => $branch,
        'status' => $status,
        'processed_at' => now(),
        'quantity' => 0,
        'stock_before' => 0,
        'stock_after' => 0,
        'batch_allocations' => [],
        'note' => 'Statistik-Test',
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

    return $withdrawal;
}

beforeEach(function () {
    $this->manager = User::factory()->create(['role' => User::ROLE_MANAGER, 'is_active' => true]);
    $this->actingAs($this->manager);

    $this->oilA = Product::query()->create(['name' => 'Duft Rang A', 'unit' => 'gram', 'minimum_stock' => 0]);
    $this->oilB = Product::query()->create(['name' => 'Duft Rang B', 'unit' => 'gram', 'minimum_stock' => 0]);
    $this->alcohol = Product::query()->create(['name' => 'Alkohol Rang', 'unit' => 'liter', 'minimum_stock' => 0]);
    $this->bottle = Product::query()->create(['name' => 'Flasche Rang', 'unit' => 'piece', 'minimum_stock' => 0]);
});

it('zeigt je Filiale die meistgefragten Produkte mit Einheiten und Anzahl der Ausgänge', function () {
    branchRankingWithdrawal(BranchWithdrawal::BRANCH_MAIN, BranchWithdrawal::STATUS_ISSUED, [[$this->oilA, 1500], [$this->bottle, 500], [$this->alcohol, 20]], 'RANG-1');
    branchRankingWithdrawal(BranchWithdrawal::BRANCH_MAIN, BranchWithdrawal::STATUS_ISSUED, [[$this->oilA, 1000], [$this->oilB, 3000]], 'RANG-2');
    branchRankingWithdrawal(BranchWithdrawal::BRANCH_DEZ, BranchWithdrawal::STATUS_ISSUED, [[$this->oilB, 250]], 'RANG-3');
    // Nicht ausgegeben: zählt nicht.
    branchRankingWithdrawal(BranchWithdrawal::BRANCH_DEZ, BranchWithdrawal::STATUS_OPEN, [[$this->oilA, 9000]], 'RANG-4');

    $html = $this->get(route('statistics.index', ['period' => 'all']))->assertOk()->getContent();
    $text = preg_replace('/\s+/', ' ', strip_tags($html));

    expect($text)->toContain('Filialausgänge – Hauptfiliale')
        ->toContain('Filialausgänge – DEZ Filiale')
        // Hauptfiliale: B (3 kg, 1 Ausgang) vor A (2,5 kg, 2 Ausgänge), dann L, dann Stück.
        ->toMatch('/Filialausgänge – Hauptfiliale.*1 Duft Rang B 3 kg 1 2 Duft Rang A 2,5 kg 2 3 Alkohol Rang 20 L 1 4 Flasche Rang 500 Stück 1/')
        ->toMatch('/Filialausgänge – Hauptfiliale Meistgefragte Produkte · 2 Ausgänge · 4 Produkte 5,5 kg 20 L 500 Stück/')
        ->toMatch('/Filialausgänge – DEZ Filiale Meistgefragte Produkte · 1 Ausgang · 1 Produkt 0,25 kg .*1 Duft Rang B 0,25 kg 1/')
        ->not->toContain('Mehr anzeigen');
});

it('zeigt ab Platz 11 die weiteren Produkte hinter „Mehr anzeigen“', function () {
    $items = [];
    foreach (range(1, StatisticsService::BRANCH_RANKING_TOP + 3) as $index) {
        $product = Product::query()->create(['name' => sprintf('Viel Duft %02d', $index), 'unit' => 'gram', 'minimum_stock' => 0]);
        $items[] = [$product, 100 * (20 - $index)];
    }
    branchRankingWithdrawal(BranchWithdrawal::BRANCH_MAIN, BranchWithdrawal::STATUS_ISSUED, $items, 'RANG-VIEL');

    $html = $this->get(route('statistics.index', ['period' => 'all']))->assertOk()->getContent();
    $text = preg_replace('/\s+/', ' ', strip_tags($html));

    expect($html)->toContain('<details class="statistics-branch-more">')
        ->and($text)->toContain('Mehr anzeigen (3 weitere)')
        ->toMatch('/10 Viel Duft 10 1 kg 1 .*Mehr anzeigen \(3 weitere\).*11 Viel Duft 11 0,9 kg 1/');
});

it('zeigt bei Filialfilter nur die gewählte Filiale', function () {
    branchRankingWithdrawal(BranchWithdrawal::BRANCH_MAIN, BranchWithdrawal::STATUS_ISSUED, [[$this->oilA, 1000]], 'RANG-F1');
    branchRankingWithdrawal(BranchWithdrawal::BRANCH_DEZ, BranchWithdrawal::STATUS_ISSUED, [[$this->oilB, 1000]], 'RANG-F2');

    $text = preg_replace('/\s+/', ' ', strip_tags(
        $this->get(route('statistics.index', ['period' => 'all', 'branch' => BranchWithdrawal::BRANCH_DEZ]))->assertOk()->getContent()
    ));

    expect($text)->toContain('Filialausgänge – DEZ Filiale')
        ->not->toContain('Filialausgänge – Hauptfiliale');
});
