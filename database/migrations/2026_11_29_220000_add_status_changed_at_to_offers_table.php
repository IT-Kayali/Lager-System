<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $table->timestamp('status_changed_at')
                ->nullable()
                ->index();
        });

        DB::table('offers')
            ->select([
                'id',
                'status',
                'created_at',
                'completed_at',
                'cancelled_at',
                'reservation_released_at',
            ])
            ->orderBy('id')
            ->chunkById(200, function ($offers): void {
                $logs = DB::table('activity_logs')
                    ->where('entity', 'Offer')
                    ->whereIn('entity_id', $offers->pluck('id'))
                    ->whereIn('action', [
                        'offer.status.updated',
                        'offer.completed',
                        'offer.cancelled',
                        'offer.reservation_expired',
                    ])
                    ->whereNotNull('created_at')
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->get()
                    ->groupBy('entity_id');

                foreach ($offers as $offer) {
                    $timestamps = [
                        $offer->created_at,
                    ];

                    $timestamps[] = match ($offer->status) {
                        'completed' => $offer->completed_at,
                        'cancelled' => $offer->cancelled_at,
                        'reservation_expired' => $offer->reservation_released_at,
                        default => null,
                    };

                    foreach ($logs->get($offer->id, collect()) as $log) {
                        $properties = json_decode(
                            $log->properties ?? '{}',
                            true
                        );

                        $target = match ($log->action) {
                            'offer.completed' => 'completed',
                            'offer.cancelled' => 'cancelled',
                            'offer.reservation_expired' => 'reservation_expired',
                            'offer.status.updated' => $properties['new_status'] ?? null,
                            default => null,
                        };

                        if ($target !== $offer->status) {
                            continue;
                        }

                        if ($log->action === 'offer.status.updated') {
                            $previous = $properties['old_status'] ?? null;

                            if ($previous === null || $previous === $target) {
                                continue;
                            }
                        }

                        $timestamps[] = $log->created_at;
                    }

                    $timestamps = array_filter(
                        $timestamps,
                        fn ($value) => $value !== null
                    );

                    DB::table('offers')
                        ->where('id', $offer->id)
                        ->update([
                            'status_changed_at' => $timestamps
                                ? max($timestamps)
                                : null,
                        ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $table->dropIndex(['status_changed_at']);
            $table->dropColumn('status_changed_at');
        });
    }
};
