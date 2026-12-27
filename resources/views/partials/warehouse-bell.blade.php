{{-- Glocke im Lager: nur einmal im Dokument, erp.js setzt sie auf dem Handy in die Kopfzeile. --}}
@php
    $warehouseNotificationItems = collect();
    $warehouseUnreadCount = 0;

    if (\Illuminate\Support\Facades\Schema::hasTable('warehouse_notifications')) {
        $warehouseNotificationQuery = \App\Models\WarehouseNotification::query()->unreadFor(auth()->user());

        $warehouseUnreadCount = (clone $warehouseNotificationQuery)->count();
        $warehouseNotificationItems = (clone $warehouseNotificationQuery)->latest()->limit(8)->get();
    }
@endphp
<div
    class="warehouse-notification-wrap"
    id="warehouse-notification-wrap"
    data-notifications-endpoint="{{ route('warehouse.notifications.index') }}"
    data-service-worker="{{ asset('sw.js') }}"
>
    <button
        type="button"
        class="warehouse-notification-button"
        id="warehouse-notification-button"
        aria-label="Lager-Benachrichtigungen"
        aria-expanded="false"
    >
        <i class="bi bi-bell"></i>
        <span
            class="warehouse-notification-badge {{ $warehouseUnreadCount > 0 ? '' : 'is-hidden' }}"
            id="warehouse-notification-badge"
        >{{ $warehouseUnreadCount }}</span>
    </button>

    <div class="warehouse-notification-panel" id="warehouse-notification-panel" hidden>
        <div class="warehouse-notification-panel-head">
            <strong>Neue Lageraufträge und Notizen</strong>
            <span id="warehouse-notification-panel-count">{{ $warehouseUnreadCount }}</span>
        </div>

        {{-- Browser-Hinweise mit Ton (nur bei geöffneter Seite); Text setzt das Script. --}}
        <div class="warehouse-alert-settings">
            <button type="button" class="warehouse-alert-toggle" id="warehouse-alert-toggle" aria-pressed="false">
                <i class="bi bi-volume-up"></i>
                <span id="warehouse-alert-toggle-label">Hinweise mit Ton aktivieren</span>
            </button>
            <small class="warehouse-alert-status" id="warehouse-alert-status"></small>
        </div>

        <div class="warehouse-notification-list" id="warehouse-notification-list">
            @forelse ($warehouseNotificationItems as $notification)
                <a
                    href="{{ route('warehouse.notifications.open', $notification) }}"
                    class="warehouse-notification-item"
                >
                    <span class="warehouse-notification-item-icon">
                        <i class="bi {{ match ($notification->type) { \App\Models\WarehouseNotification::TYPE_OFFER => 'bi-receipt', \App\Models\WarehouseNotification::TYPE_OFFER_NOTE => 'bi-chat-left-text', default => 'bi-shop' } }}"></i>
                    </span>
                    <span class="warehouse-notification-item-copy">
                        <strong>{{ $notification->title }}</strong>
                        @if ($notification->message)
                            <small>{{ $notification->message }}</small>
                        @endif
                        <time>{{ $notification->created_at?->format('d.m.Y H:i') }}</time>
                    </span>
                </a>
            @empty
                <div class="warehouse-notification-empty">Keine neuen Lageraufträge oder Notizen.</div>
            @endforelse
        </div>
    </div>
</div>
