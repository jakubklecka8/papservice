<?php

namespace App\Console\Commands;

use App\Models\Visit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Export hotových servisů (stará DB service_calls + nová aplikace) jako JSON pro report */
class ReportServices extends Command
{
    protected $signature = 'pap:report-services';

    protected $description = 'Export hotových servisů a km (stará + nová aplikace) do JSON';

    public function handle(): int
    {
        $legacy = [];
        try {
            $legacy = DB::connection('legacy')->table('service_calls')
                ->where('status', 'dokonceno')
                ->orderBy('completed_at')
                ->get(['id', 'ritm_number', 'service_type', 'locker_code', 'locker_id', 'location', 'priority', 'description',
                    'km_traveled', 'km_to_box', 'km_to_home', 'editable_notes', 'technician', 'assigned_at', 'accepted_at',
                    'completed_at', 'created_at', 'email_sent_to_zasilkovna', 'deaktivovan'])
                ->map(fn ($r) => array_map(fn ($v) => is_string($v) ? mb_substr(mb_scrub($v, 'UTF-8'), 0, 400) : $v, (array) $r))
                ->all();
        } catch (\Throwable $e) {
            $legacy = ['error' => $e->getMessage()];
        }

        $new = Visit::with(['technician:id,name', 'ticket:id,number,external_ref,title,project_id,location_id,service_type', 'ticket.project:id,name', 'ticket.location:id,code,name,city'])
            ->whereIn('status', ['submitted', 'approved'])->orderBy('arrived_at')->get()
            ->map(fn (Visit $v) => [
                'number' => $v->ticket?->number, 'external_ref' => $v->ticket?->external_ref, 'title' => $v->ticket?->title,
                'project' => $v->ticket?->project?->name, 'service_type' => $v->ticket?->service_type,
                'location' => $v->ticket?->location ? $v->ticket->location->code.' · '.$v->ticket->location->name.', '.$v->ticket->location->city : null,
                'technician' => $v->technician?->name, 'arrived_at' => $v->arrived_at?->toIso8601String(), 'departed_at' => $v->departed_at?->toIso8601String(),
                'minutes_on_site' => $v->minutes_on_site, 'km' => $v->km, 'work' => mb_substr((string) $v->work_description, 0, 400),
                'status' => $v->status->value,
            ])->all();

        $this->line(json_encode(['generated_at' => now()->toIso8601String(), 'legacy' => $legacy, 'new' => $new], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));

        return self::SUCCESS;
    }
}
