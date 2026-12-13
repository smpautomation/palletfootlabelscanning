<?php

namespace App\Http\Controllers;

use App\Models\ScanRecord;
use App\Support\Xlsx;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;

class HistoryController extends Controller
{
    private const HEADINGS = [
        'Date and time', 'Invoice no.', 'Set', 'Model', 'FG code', 'Box label', 'Pallet foot label',
        'Shipping label', 'Result', 'Mismatched label', 'Operator ID', 'Operator', 'PIC ID', 'PIC',
        'Remarks', 'Station', 'Batch status',
    ];

    public function index(Request $request)
    {
        $filters = $this->filters($request);

        return Inertia::render('History', [
            'filters' => (object) $filters,
            'records' => $this->query($filters)->paginate(20)->withQueryString()
                ->through(fn (ScanRecord $r) => array_combine(
                    ['time', 'invoice', 'set', 'model', 'fg', 'box', 'pallet', 'shipping', 'result',
                        'label', 'operator_no', 'operator', 'pic_no', 'pic', 'remarks', 'station', 'batch'],
                    $this->row($r)
                ) + ['id' => $r->id]),
        ]);
    }

    public function export(Request $request, string $format)
    {
        abort_unless(in_array($format, ['csv', 'xlsx'], true), 404);
        $query = $this->query($this->filters($request));
        $name = 'scan-history-'.now()->format('Ymd-His').'.'.$format;

        $rows = function () use ($query) {
            yield self::HEADINGS;
            foreach ($query->lazy(500) as $record) {
                yield $this->row($record);
            }
        };

        if ($format === 'xlsx') {
            $path = tempnam(sys_get_temp_dir(), 'xlsx');
            Xlsx::write($path, $rows());

            return response()->download($path, $name)->deleteFileAfterSend();
        }

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel reads names with accents
            foreach ($rows() as $row) {
                // A scanned value starting with = + - @ must not run as a formula.
                fputcsv($out, array_map(
                    fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'".$v : $v,
                    $row
                ), ',', '"', '');
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function filters(Request $request): array
    {
        return array_filter($request->validate([
            'from' => 'nullable|date',
            'to' => 'nullable|date',
            'result' => 'nullable|in:PASS,MISMATCH',
            'invoice' => 'nullable|string|max:50',
            'fg' => 'nullable|string|max:100',
            'person' => 'nullable|string|max:100',
        ]));
    }

    private function query(array $f): Builder
    {
        $like = fn (string $v) => '%'.$v.'%';

        return ScanRecord::with('batch')
            ->when($f['from'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '<=', $v))
            ->when($f['result'] ?? null, fn ($q, $v) => $q->where('result', $v))
            ->when($f['invoice'] ?? null, fn ($q, $v) => $q->where('invoice_no', 'like', $like($v)))
            ->when($f['fg'] ?? null, fn ($q, $v) => $q->where(
                fn ($w) => $w->where('fg_code', 'like', $like($v))->orWhere('model_name', 'like', $like($v))
            ))
            ->when($f['person'] ?? null, fn ($q, $v) => $q->where(
                fn ($w) => $w->where('operator_name', 'like', $like($v))->orWhere('operator_no', 'like', $like($v))
                    ->orWhere('pic_name', 'like', $like($v))->orWhere('pic_no', 'like', $like($v))
            ))
            ->orderByDesc('id');
    }

    private function row(ScanRecord $r): array
    {
        $batch = match ($r->batch->status) {
            'completed' => 'Completed',
            'mismatch' => $r->result === 'PASS' ? 'Stopped, recheck needed' : 'Stopped by mismatch',
            'cancelled' => 'Cancelled',
            default => 'In progress',
        };

        return [
            $r->created_at->format('Y-m-d H:i:s'), $r->invoice_no, $r->sequence, $r->model_name, $r->fg_code,
            $r->box_value, $r->pallet_value, $r->shipping_value, $r->result, $r->mismatch_label,
            $r->operator_no, $r->operator_name, $r->pic_no, $r->pic_name, $r->remarks, $r->station_ip, $batch,
        ];
    }
}
