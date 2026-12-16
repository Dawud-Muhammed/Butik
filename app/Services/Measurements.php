<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Measurements
{
    public const FIELDS = [
        'Jacket' => [
            'Neck', 'Shoulder width', 'Chest', 'Jacket waist', 'Seat', 'Back length', 'Jacket length', 'Across back', 'Armhole', 'Upper arm', 'Wrist', 'Left sleeve', 'Right sleeve',
        ],
        'Trousers' => [
            'Waistband', 'Trouser seat', 'Thigh', 'Knee', 'Front rise', 'Back rise', 'Left inseam', 'Right inseam', 'Left outseam', 'Right outseam', 'Hem opening',
        ],
        'Waistcoat' => ['Vest chest', 'Vest waist', 'Vest front length', 'Vest back length', 'Neckline depth'],
    ];

    public static function settings(int $branch): array
    {
        $s = DB::table('workshop_settings')->where('branch_id', $branch)->first();

        $rules = Settings::get($branch);
        $custom = array_filter(array_map('trim', preg_split('/\R/', $rules['measurement_template'] ?? '')));
        $extra = array_diff(array_merge(json_decode($s->extra_fields ?? '[]', true), $custom), array_merge(...array_values(self::FIELDS)));

        return ['fitting_count' => $rules['fitting_count'] ?? 1, 'quote_discount_limit' => $rules['quote_discount_limit'] ?? 100, 'deposit' => $s->deposit ?? $rules['deposit_percent'], 'version' => $s->version ?? 1, 'extra' => array_values(array_unique($extra))];
    }

    public static function fields(object $job): array
    {
        $kinds = DB::table('garments')->where('job_id', $job->id)->pluck('kind')->all();
        $fields = array_intersect_key(self::FIELDS, array_flip($kinds));
        $extra = self::settings($job->branch_id)['extra'];
        if ($extra) {
            $fields['Additional'] = $extra;
        }

        return $fields;
    }

    public static function read(object $row): array
    {
        return json_decode(Crypt::decryptString($row->payload), true, flags: JSON_THROW_ON_ERROR);
    }

    public static function write(object $job, Request $request, ?int $sourceId = null): int
    {
        $data = $request->validate(['unit' => 'required|in:cm,in', 'values' => 'required|array', 'values.*' => 'nullable|numeric|gt:0|max:500',
            'ease' => 'nullable|string|max:900', 'finished' => 'nullable|string|max:900', 'posture' => 'nullable|string|max:900',
            'reason' => 'required|string|max:600', 'present' => 'accepted', 'recheck' => 'nullable|string|max:450', 'verify' => 'nullable|boolean']);
        $fields = self::fields($job);
        Cloth::assert((bool) array_intersect_key($fields, self::FIELDS), 'Choose at least one garment before taking measurements.');
        $all = array_merge(...array_values($fields));
        $verify = $request->boolean('verify');
        if ($verify) {
            Desk::check('measurements.verify');
        }
        if ($job->measurement_id) {
            Desk::check('measurements.revise');
        }
        if ($job->measurement_id && ! $sourceId) {
            $current = DB::table('measurement_sets')->where('job_id', $job->id)->find($job->measurement_id);
            $sourceId = self::read($current)['source_version_id'] ?? null;
        }
        if ($sourceId) {
            $data['source_version_id'] = $sourceId;
            if ($verify) {
                $request->validate(['rechecked' => 'required|array', 'rechecked.*' => 'string|distinct']);
                $missing = array_diff($all, $request->input('rechecked'));
                Cloth::assert(! $missing, 'Confirm or remeasure each reading. Remaining fields include '.implode(', ', array_slice($missing, 0, 3)).'.');
                $data['rechecked'] = $all;
            }
        }
        $prior = DB::table('measurement_sets')->where('job_id', $job->id)->whereNotNull('verified_at')->latest('version')->first();
        $previous = $prior ? self::read($prior)['cm'] : [];
        $tolerance = Settings::get($job->branch_id)['tolerance'] / 10;
        $readings = [];
        $cm = [];
        $warnings = [];
        $data['values'] = array_intersect_key($data['values'], array_flip($all));
        foreach ($all as $field) {
            $val = $data['values'][$field] ?? null;
            if ($val === null) {
                Cloth::assert(! $verify, "Enter the missing measurement for $field before verification.");

                continue;
            }
            $cm[$field] = round($val * ($data['unit'] === 'cm' ? 1 : 2.54), 2);
            $key = Str::snake($field);
            $readings[$key] = ['value' => (string) $val, 'unit' => $data['unit'], 'label' => $field, 'cm' => $cm[$field], 'precision' => 2];
            Cloth::assert($cm[$field] > 0, 'Enter a positive measurement.');
            if ($cm[$field] > 250 || (isset($previous[$field]) && abs($previous[$field] - $cm[$field]) > $tolerance)) {
                $warnings[] = $field;
            }
            if (str_starts_with($field, 'Right ') && isset($cm['Left '.substr($field, 6)]) && $cm['Left '.substr($field, 6)] !== $cm[$field]) {
                $warnings[] = $field;
            }
        }
        Cloth::assert(! $verify || ! $warnings || ! empty($data['recheck']), 'Confirm a second reading for '.implode(', ', $warnings).' and record it below.');
        $data += ['readings' => $readings, 'fields' => $fields, 'cm' => $cm, 'warnings' => $warnings, 'template' => self::settings($job->branch_id)['version']];
        $version = DB::table('measurement_sets')->where('job_id', $job->id)->count() + 1;

        return DB::table('measurement_sets')->insertGetId(['job_id' => $job->id, 'user_id' => auth()->id(), 'version' => $version,
            'payload' => Crypt::encryptString(json_encode($data, JSON_THROW_ON_ERROR)), 'verified_by' => $verify ? auth()->id() : null, 'verified_at' => $verify ? now() : null,
            'created_at' => now(), 'updated_at' => now()]);
    }
}
