<?php

namespace App\Services;

use App\Models\CalendarEvent;
use App\Models\ClientDocument;
use App\Services\Calendar\CalendarBroadcastService;
use Carbon\Carbon;

class ClientDocumentRenewalCalendarService
{
    public function sync(ClientDocument $document): void
    {
        $document->loadMissing('client:id,tenant_id,name');

        if ($document->renew_at === null) {
            $this->deleteLinkedEvent($document);

            return;
        }

        $start = Carbon::parse($document->renew_at)->startOfDay();
        $end = Carbon::parse($document->renew_at)->endOfDay();
        $title = $document->renewal_title !== null && $document->renewal_title !== ''
            ? $document->renewal_title
            : ('تجديد / مراجعة مستند: '.$document->name);
        $description = trim((string) $document->renewal_description);
        $clientName = $document->client?->name ?? '';
        if ($clientName !== '') {
            $description = $description !== ''
                ? $description."\n\nالعميل: ".$clientName
                : 'العميل: '.$clientName;
        }
        $url = route('clients.show', ['client' => $document->client_id]).'#documents';
        $description = $description !== '' ? $description."\n\n".$url : $url;

        $tenantId = $document->tenant_id ?? $document->client?->tenant_id;

        $payload = [
            'tenant_id' => $tenantId,
            'title' => $title,
            'description' => $description,
            'type' => 'reminder',
            'start_date' => $start,
            'end_date' => $end,
            'color' => '#CA8A04',
            'all_day' => true,
            'user_id' => $document->uploaded_by,
            'is_public' => true,
            'client_document_id' => $document->id,
        ];

        if ($document->calendar_event_id) {
            $event = CalendarEvent::query()->withoutGlobalScope('tenant')->find($document->calendar_event_id);
            if ($event) {
                $event->update($payload);
                CalendarBroadcastService::invalidateTenant($tenantId !== null ? (int) $tenantId : null);

                return;
            }
        }

        $event = CalendarEvent::withoutGlobalScope('tenant')->create($payload);
        $document->update(['calendar_event_id' => $event->id]);
        CalendarBroadcastService::invalidateTenant($tenantId !== null ? (int) $tenantId : null);
    }

    public function deleteLinkedEvent(ClientDocument $document): void
    {
        if (! $document->calendar_event_id) {
            return;
        }

        $tenantId = $document->tenant_id ?? $document->client?->tenant_id;
        $eid = $document->calendar_event_id;
        $document->update(['calendar_event_id' => null]);
        $event = CalendarEvent::query()->withoutGlobalScope('tenant')->find($eid);
        if ($event) {
            $event->delete();
        }
        CalendarBroadcastService::invalidateTenant($tenantId !== null ? (int) $tenantId : null);
    }
}
