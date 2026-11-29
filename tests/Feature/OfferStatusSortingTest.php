<?php

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Offer;
use App\Models\User;
use App\Services\OfferFulfillmentService;
use App\Services\ReservationReleaseService;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->manager = User::factory()->create([
        'role' => User::ROLE_MANAGER,
        'is_active' => true,
    ]);

    $this->warehouse = User::factory()->create([
        'role' => User::ROLE_WAREHOUSE,
        'is_active' => true,
    ]);

    $group = CustomerGroup::query()->create([
        'name' => 'Statussortierung Testgruppe',
        'slug' => 'status-sort-test',
        'color' => '#D4AD16',
    ]);

    $this->customer = Customer::query()->create([
        'customer_group_id' => $group->id,
        'company_name' => 'Statussortierung Testkunde',
    ]);
});

function statusSortingOffer(
    Customer $customer,
    User $user,
    string $status = Offer::STATUS_OFFER
): Offer {
    return Offer::query()->create([
        'customer_id' => $customer->id,
        'user_id' => $user->id,
        'status' => $status,
        'template_type' => 'with_company',
        'document_type' => 'offer',
        'subtotal' => 0,
        'total' => 0,
        'reserved_until' => now()->addDays(30),
    ]);
}

it('sets a status timestamp when creating an offer', function () {
    $offer = statusSortingOffer(
        $this->customer,
        $this->manager
    )->fresh();

    expect($offer->status_changed_at)->not->toBeNull()
        ->and($offer->status_changed_at->equalTo($offer->created_at))
        ->toBeTrue();
});

it('updates the timestamp after a real status change', function () {
    $offer = statusSortingOffer(
        $this->customer,
        $this->manager
    )->fresh();

    $previous = $offer->status_changed_at;

    $this->travel(5)->minutes();

    app(OfferFulfillmentService::class)
        ->changeStatus($offer, Offer::STATUS_IN_PROGRESS);

    $offer->refresh();

    expect($offer->status)->toBe(Offer::STATUS_IN_PROGRESS)
        ->and($offer->status_changed_at->greaterThan($previous))
        ->toBeTrue();
});

it('preserves the timestamp when changing ordinary offer data', function () {
    $offer = statusSortingOffer(
        $this->customer,
        $this->manager
    )->fresh();

    $previous = $offer->status_changed_at->toDateTimeString();

    $this->travel(5)->minutes();

    $offer->update([
        'subtotal' => 25,
        'total' => 25,
        'notes' => 'Neue Notiz',
        'template_type' => 'without_company',
    ]);

    expect($offer->fresh()->status_changed_at->toDateTimeString())
        ->toBe($previous);
});

it('preserves the timestamp when the status remains unchanged', function () {
    $offer = statusSortingOffer(
        $this->customer,
        $this->manager
    )->fresh();

    $previous = $offer->status_changed_at->toDateTimeString();

    $this->travel(5)->minutes();

    $offer->update([
        'status' => Offer::STATUS_OFFER,
        'notes' => 'Unchanged status',
    ]);

    expect($offer->fresh()->status_changed_at->toDateTimeString())
        ->toBe($previous);
});

it('sorts offers by status change rather than creation time', function () {
    $older = statusSortingOffer(
        $this->customer,
        $this->manager
    );

    $this->travel(5)->minutes();

    $newer = statusSortingOffer(
        $this->customer,
        $this->manager
    );

    $this->travel(5)->minutes();

    $older->update([
        'status' => Offer::STATUS_IN_PROGRESS,
    ]);

    expect(Offer::query()->latestStatusChange()->pluck('id')->all())
        ->toBe([$older->id, $newer->id]);

    $this->actingAs($this->manager)
        ->get(route('offers.index'))
        ->assertOk()
        ->assertSeeInOrder([
            $older->offer_number,
            $newer->offer_number,
        ]);
});

it('sorts warehouse offers by their latest status change', function () {
    $older = statusSortingOffer(
        $this->customer,
        $this->manager,
        Offer::STATUS_IN_PROGRESS
    );

    $this->travel(5)->minutes();

    $newer = statusSortingOffer(
        $this->customer,
        $this->manager,
        Offer::STATUS_IN_PROGRESS
    );

    $this->travel(5)->minutes();

    $older->update([
        'status' => Offer::STATUS_READY,
    ]);

    $this->actingAs($this->warehouse)
        ->get(route('warehouse.offers.index'))
        ->assertOk()
        ->assertSeeInOrder([
            $older->offer_number,
            $newer->offer_number,
        ]);
});

it('updates the status timestamp when a reservation expires', function () {
    $offer = statusSortingOffer(
        $this->customer,
        $this->manager
    )->fresh();

    $previous = $offer->status_changed_at;

    $this->travel(5)->minutes();

    $offer->update([
        'reserved_until' => now()->subMinute(),
    ]);

    app(ReservationReleaseService::class)->releaseExpired();

    $offer->refresh();

    expect($offer->status)
        ->toBe(Offer::STATUS_RESERVATION_EXPIRED)
        ->and($offer->status_changed_at->greaterThan($previous))
        ->toBeTrue();
});

it('updates the status timestamp when an offer is cancelled', function () {
    $offer = statusSortingOffer(
        $this->customer,
        $this->manager
    )->fresh();

    $previous = $offer->status_changed_at;

    $this->travel(5)->minutes();

    app(OfferFulfillmentService::class)->cancel($offer);

    $offer->refresh();

    expect($offer->status)->toBe(Offer::STATUS_CANCELLED)
        ->and($offer->status_changed_at->greaterThan($previous))
        ->toBeTrue();
});

it('uses a deterministic order for identical status timestamps', function () {
    $first = statusSortingOffer(
        $this->customer,
        $this->manager
    );

    $second = statusSortingOffer(
        $this->customer,
        $this->manager
    );

    DB::table('offers')
        ->whereIn('id', [$first->id, $second->id])
        ->update([
            'status_changed_at' => '2026-01-01 12:00:00',
        ]);

    expect(Offer::query()->latestStatusChange()->pluck('id')->all())
        ->toBe([$second->id, $first->id]);
});
