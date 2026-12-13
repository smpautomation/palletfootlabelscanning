<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\FgModel;
use App\Models\Personnel;
use App\Models\ScanRecord;
use App\Support\ScanRules;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * All progress lives in the database, keyed by the station's IP address.
 * A refresh, closed browser or power cut therefore returns to the same place,
 * including the mismatch lock.
 */
class ScanController extends Controller
{
    public function index(Request $request)
    {
        $batch = Batch::where('open_station', $request->ip())->first();

        return Inertia::render('Scan', [
            'batch' => $batch ? [
                'id' => $batch->id,
                'status' => $batch->status,
                'operator' => $batch->operator_name,
                'invoice' => $batch->invoice_no,
                'models' => $batch->models ?? [],
                'index' => $batch->current_index,
                'step' => $batch->current_step,
                'mismatch' => $batch->mismatch,
            ] : null,
            'fgModels' => $batch?->status === 'setup'
                ? FgModel::orderBy('name')->get(['id', 'fg_code', 'name'])
                : [],
            'stepNames' => ScanRules::STEPS,
            'minGapMs' => config('scanning.min_gap_ms'),
        ]);
    }

    public function login(Request $request)
    {
        $data = $request->validate(['barcode' => 'required|string|max:200']);
        $id = ScanRules::parseId($data['barcode']);

        if (! $id || $id['type'] !== '00') {
            return $this->toast('error', 'That is not an operator ID. Scan your own ID barcode.');
        }
        $person = Personnel::where('type', '00')->where('id_no', $id['id_no'])->first();
        if (! $person) {
            return $this->toast('error', 'This ID is not registered. Ask the admin to register it.');
        }

        $elsewhere = Batch::whereNotNull('open_station')
            ->where('operator_no', $person->id_no)
            ->where('open_station', '!=', $request->ip())
            ->first();
        if ($elsewhere) {
            return $this->toast('error', "You have an unfinished batch at station {$elsewhere->station_ip}. Go back there or ask the admin.");
        }

        try {
            Batch::firstOrCreate(['open_station' => $request->ip()], [
                'station_ip' => $request->ip(),
                'operator_no' => $person->id_no,
                'operator_name' => $person->name,
                'status' => 'setup',
            ]);
        } catch (UniqueConstraintViolationException) {
            // Two requests at once: the first one already opened the batch.
        }

        return back();
    }

    public function start(Request $request)
    {
        $data = $request->validate([
            'invoice_no' => 'required|string|max:50',
            'models' => 'required|array|min:1|max:200',
            'models.*' => 'required|integer|exists:fg_models,id',
        ], [
            'invoice_no.required' => 'Type the invoice number.',
            'models.required' => 'Add at least one model.',
        ]);

        return $this->withBatch($request, 'setup', function (Batch $batch) use ($data) {
            $found = FgModel::whereIn('id', $data['models'])->get()->keyBy('id');
            $batch->update([
                'invoice_no' => trim($data['invoice_no']),
                // Order and repeats are kept exactly as the operator listed them.
                'models' => array_map(fn ($id) => [
                    'fg_code' => $found[$id]->fg_code,
                    'name' => $found[$id]->name,
                ], $data['models']),
                'status' => 'scanning',
                'current_index' => 0,
                'current_step' => 0,
                'partial' => [],
            ]);

            return back();
        });
    }

    public function scan(Request $request)
    {
        $data = $request->validate([
            'value' => 'required|string|max:200',
            'index' => 'required|integer',
            'step' => 'required|integer',
        ]);

        return $this->withBatch($request, 'scanning', function (Batch $batch) use ($data) {
            // A late or repeated request for a step that is already done is ignored.
            if ($data['index'] !== $batch->current_index || $data['step'] !== $batch->current_step) {
                return back();
            }

            $now = (int) floor(microtime(true) * 1000);
            if ($now - $batch->last_scan_ms < config('scanning.min_gap_ms')) {
                return $this->toast('error', 'Too fast. Pick up the next label, then scan.');
            }

            $value = trim($data['value']);
            $expected = $batch->models[$batch->current_index];
            $step = $batch->current_step;
            $registered = FgModel::where('fg_code', $value)->get()
                ->contains(fn ($m) => $m->fg_code === $value); // exact, case sensitive

            switch (ScanRules::judge($step, $value, $expected['fg_code'], $registered)) {
                case ScanRules::ID_BARCODE:
                    return $this->toast('error', 'That is an ID barcode. Scan the '.Str::lower(ScanRules::STEPS[$step]).'.');

                case ScanRules::UNREGISTERED:
                    return $this->toast('error', 'This code does not match any registered model. Contact the admin to register it.');

                case ScanRules::MISMATCH:
                    $batch->update([
                        'status' => 'locked',
                        'mismatch' => [
                            'value' => $value,
                            'expected' => $expected['fg_code'],
                            'model' => $expected['name'],
                            'label' => ScanRules::STEPS[$step],
                            'step' => $step,
                        ],
                    ]);

                    return $this->event('mismatch');
            }

            $partial = $batch->partial ?? [];
            $partial[$step] = $value;

            if ($step < 2) {
                $batch->update(['current_step' => $step + 1, 'partial' => $partial, 'last_scan_ms' => $now]);

                return $this->event('accept');
            }

            $this->record($batch, $partial, ['result' => 'PASS']);
            $next = $batch->current_index + 1;

            if ($next >= count($batch->models)) {
                $count = count($batch->models);
                $batch->close('completed', ['current_index' => $next, 'partial' => [], 'last_scan_ms' => $now]);

                return $this->event('completed', ['count' => $count]);
            }

            $batch->update(['current_index' => $next, 'current_step' => 0, 'partial' => [], 'last_scan_ms' => $now]);

            return $this->event('pass', ['number' => $next]);
        });
    }

    /** First half of the mismatch modal: confirm that a registered PIC scanned. */
    public function checkPic(Request $request)
    {
        $pic = $this->pic($request);

        return $this->event('pic_ok', ['name' => $pic->name]);
    }

    public function resolve(Request $request)
    {
        $data = $request->validate(
            ['remarks' => 'required|string|min:5|max:500'],
            ['remarks.required' => 'Type the reason for the mismatch.', 'remarks.min' => 'Write a little more about the reason.']
        );
        $pic = $this->pic($request);

        return $this->withBatch($request, 'locked', function (Batch $batch) use ($data, $pic) {
            $values = $batch->partial ?? [];
            $values[$batch->mismatch['step']] = $batch->mismatch['value'];

            $this->record($batch, $values, [
                'result' => 'MISMATCH',
                'mismatch_label' => $batch->mismatch['label'],
                'pic_no' => $pic->id_no,
                'pic_name' => $pic->name,
                'remarks' => trim($data['remarks']),
            ]);
            $batch->close('mismatch');

            return $this->event('resolved');
        });
    }

    /** Free before the first accepted label. After that a PIC ID is needed. Never while locked. */
    public function cancel(Request $request)
    {
        $batch = Batch::where('open_station', $request->ip())->first();
        if (! $batch || $batch->status === 'locked') {
            return back();
        }
        $started = $batch->current_index > 0 || $batch->current_step > 0;
        $pic = $started ? $this->pic($request) : null;

        $batch->close('cancelled', ['cancelled_by' => $pic ? "{$pic->name} ({$pic->id_no})" : $batch->operator_name]);

        return back();
    }

    private function pic(Request $request): Personnel
    {
        $id = ScanRules::parseId((string) $request->input('pic'));
        $pic = $id && $id['type'] === '01'
            ? Personnel::where('type', '01')->where('id_no', $id['id_no'])->first()
            : null;

        if (! $pic) {
            throw ValidationException::withMessages(['pic' => 'Only a registered PIC ID is accepted.']);
        }

        return $pic;
    }

    private function withBatch(Request $request, string $status, Closure $work)
    {
        return DB::transaction(function () use ($request, $status, $work) {
            $batch = Batch::where('open_station', $request->ip())->lockForUpdate()->first();

            return $batch && $batch->status === $status ? $work($batch) : back();
        });
    }

    private function record(Batch $batch, array $values, array $extra): void
    {
        $model = $batch->models[$batch->current_index];

        ScanRecord::create([
            'batch_id' => $batch->id,
            'sequence' => $batch->current_index + 1,
            'invoice_no' => $batch->invoice_no,
            'fg_code' => $model['fg_code'],
            'model_name' => $model['name'],
            'box_value' => $values[0] ?? null,
            'pallet_value' => $values[1] ?? null,
            'shipping_value' => $values[2] ?? null,
            'operator_no' => $batch->operator_no,
            'operator_name' => $batch->operator_name,
            'station_ip' => $batch->station_ip,
        ] + $extra);
    }

    private function toast(string $type, string $message)
    {
        return $this->event($type, ['message' => $message]);
    }

    /** One-time message to the screen. The id lets the page react to repeats. */
    private function event(string $type, array $data = [])
    {
        return back()->with('event', ['type' => $type, 'id' => (string) Str::uuid()] + $data);
    }
}
