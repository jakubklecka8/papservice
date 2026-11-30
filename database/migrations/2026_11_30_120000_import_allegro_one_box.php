<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Import seznamu Allegro One Box (Lista do obsługi, 623 boxů) do projektu Allegro:
 * provozovna = box (kód = číslo boxu) + karta zařízení „Allegro One Box“.
 * Opakovatelné – páruje se podle kódu, nic se nezdvojí.
 */
return new class extends Migration
{
    public function up(): void
    {
        $project = DB::table('projects')->where('code', 'ALG')->first();
        $file = database_path('data/allegro_one_box.json');
        if (! $project || ! is_file($file)) {
            return;
        }
        $endCustomerId = DB::table('end_customers')->where('project_id', $project->id)->where('code', 'ALG')->value('id');
        $rows = json_decode(file_get_contents($file), true);
        $now = now();

        foreach (array_chunk($rows, 100) as $chunk) {
            DB::transaction(function () use ($chunk, $project, $endCustomerId, $now) {
                foreach ($chunk as $r) {
                    $note = 'Allegro One Box · województwo '.$r['region'].' · LP '.$r['lp']
                        .($r['missing_code'] ? ' · ⚠ v seznamu chybí číslo boxu – doplnit' : '');
                    $attrs = [
                        'end_customer_id' => $endCustomerId,
                        'name' => 'Allegro One Box '.($r['missing_code'] ? '(bez čísla) '.$r['city'] : $r['code']),
                        'street' => $r['street'] ?: null,
                        'city' => $r['city'] ?: null,
                        'country' => 'PL',
                        'note' => $note,
                        'is_active' => true,
                        'updated_at' => $now,
                    ];
                    $loc = DB::table('locations')->where('project_id', $project->id)->where('code', $r['code'])->first();
                    if ($loc) {
                        // změněná adresa → souřadnice se dohledají znovu
                        if ($loc->street !== $attrs['street'] || $loc->city !== $attrs['city']) {
                            $attrs += ['lat' => null, 'lng' => null, 'geocoded_at' => null, 'geocode_status' => null];
                        }
                        DB::table('locations')->where('id', $loc->id)->update($attrs);
                        $locId = $loc->id;
                    } else {
                        $locId = DB::table('locations')->insertGetId($attrs + ['project_id' => $project->id, 'code' => $r['code'], 'created_at' => $now]);
                    }

                    // karta zařízení (jedna na box)
                    $hasDevice = DB::table('devices')->where('location_id', $locId)->where('type', 'Allegro One Box')->exists();
                    if (! $hasDevice) {
                        $devId = DB::table('devices')->insertGetId([
                            'project_id' => $project->id, 'location_id' => $locId, 'type' => 'Allegro One Box',
                            'serial_number' => $r['missing_code'] ? null : $r['code'], 'status' => 'active',
                            'note' => 'Import ze seznamu Allegro One Box', 'created_at' => $now, 'updated_at' => $now,
                        ]);
                        DB::table('device_events')->insert([
                            'device_id' => $devId, 'type' => 'note', 'note' => 'Zavedeno do evidence importem seznamu Allegro One Box',
                            'happened_at' => $now, 'created_at' => $now, 'updated_at' => $now,
                        ]);
                    }
                }
            });
        }
    }

    public function down(): void
    {
        // data se při rollbacku nemažou (mohou na ně navazovat zakázky)
    }
};
