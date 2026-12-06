<?php

namespace App\Services;

use App\Models\CalendarEvent;
use App\Models\ClientFile;
use App\Services\Calendar\CalendarBroadcastService;
use Carbon\Carbon;

/**
 * Syncs a ClientFile's renewal_date with a CalendarEvent (type=reminder, all_day=true).
 * Mirrors the pattern used by ClientDocumentRenewalCalendarService.
 */
class ClientFileRenewalCalendarService
{
    public function sync(ClientFile $file): void
    {
        $file->loadMissing('client:id,tenant_id,name');

        if ($file->renewal_date === null) {
            $this->deleteLinkedEvent($file);

            return;
        }

        $start = Carbon::parse($file->renewal_date)->startOfDay();
        $end   = Carbon::parse($file->renewal_date)->endOfDay();

        $title = ($file->renewal_title !== null && $file->renewal_title !== '')
            ? $file->renewal_title
            : ('تجديد ملف: '.($file->file_number ?? '#'.$file->id).' — '.($file->client?->name ?? $file->funder_name ?? ''));

        $description = trim((string) ($file->renewal_notes ?? ''));
        $clientName  = $file->client?->name ?? $file->funder_name ?? '';
        if ($clientName !== '') {
            $description = $description !== ''
                ? $description."\n\nالعميل: ".$clientName
                : 'العميل: '.$clientName;
        }

        try {
            $url = route('finance.client-files.show', $file->id);
            $description = $description !== '' ? $description."\n\n".$url : $url;
        } catch (\Throwable) {
            // route helper may not be available in some contexts
        }

        $tenantId = $file->tenant_id ?? $file->client?->tenant_id;

        $payload = [
            'tenant_id'   => $tenantId,
            'title'       => $title,
            'description' => $description,
            'type'        => 'reminder',
            'start_date'  => $start,
            'end_date'    => $end,
            'color'       => '#0EA5E9',
            'all_day'     => true,
            'is_public'   => true,
            'user_id'     => $file->created_by,
        ];

        if ($file->renewal_calendar_event_id) {
            $event = CalendarEvent::query()
                ->withoutGlobalScope('tenant')
                ->find($file->renewal_calendar_event_id);

            if ($event) {
                $event->update($payload);
                CalendarBroadcastService::invalidateTenant($tenantId !== null ? (int) $tenantId : null);

                return;
            }
        }

        $event = CalendarEvent::withoutGlobalScope('tenant')->create($payload);
        $file->updateQuietly(['renewal_calendar_event_id' => $event->id]);
        CalendarBroadcastService::invalidateTenant($tenantId !== null ? (int) $tenantId : null);
    }

    public function deleteLinkedEvent(ClientFile $file): void
    {
        if (! $file->renewal_calendar_event_id) {
            return;
        }

        $tenantId = $file->tenant_id ?? $file->client?->tenant_id;
        $eid = $file->renewal_calendar_event_id;
        $file->updateQuietly(['renewal_calendar_event_id' => null]);

        $event = CalendarEvent::query()->withoutGlobalScope('tenant')->find($eid);
        $event?->delete();

        CalendarBroadcastService::invalidateTenant($tenantId !== null ? (int) $tenantId : null);
    }
}
