<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\FgModel;
use App\Models\Personnel;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Every route here sits behind the admin IP check. */
class AdminController extends Controller
{
    public function index()
    {
        return Inertia::render('Admin', [
            'fgModels' => FgModel::orderBy('name')->get(['id', 'fg_code', 'name']),
            'people' => Personnel::orderBy('type')->orderBy('name')->get(['id', 'type', 'id_no', 'name']),
            'openBatches' => Batch::whereNotNull('open_station')->latest()->get()->map(fn (Batch $b) => [
                'id' => $b->id,
                'station' => $b->station_ip,
                'operator' => $b->operator_name,
                'invoice' => $b->invoice_no,
                'status' => $b->status,
                'started' => $b->created_at->format('Y-m-d H:i'),
            ]),
        ]);
    }

    public function storeModel(Request $request)
    {
        FgModel::create($this->modelData($request));

        return back();
    }

    public function updateModel(Request $request, FgModel $fgModel)
    {
        $fgModel->update($this->modelData($request, $fgModel->id));

        return back();
    }

    public function destroyModel(FgModel $fgModel)
    {
        $fgModel->delete(); // history keeps its own copy of the code and name

        return back();
    }

    public function storePerson(Request $request)
    {
        $data = $request->validate([
            'type' => 'required|in:00,01',
            'id_no' => ['required', 'string', 'max:50', 'not_regex:/;/',
                Rule::unique('personnel')->where('type', $request->input('type'))],
            'name' => 'required|string|max:100',
        ]);
        Personnel::create($data);

        return back();
    }

    public function destroyPerson(Personnel $person)
    {
        $person->delete();

        return back();
    }

    /** For a station that cannot continue, such as a broken PC or a changed IP address. */
    public function releaseBatch(Request $request, Batch $batch)
    {
        if ($batch->open_station !== null) {
            $batch->close('cancelled', ['cancelled_by' => 'Admin at '.$request->ip()]);
        }

        return back();
    }

    private function modelData(Request $request, ?int $ignore = null): array
    {
        $request->merge(['fg_code' => trim((string) $request->input('fg_code'))]);

        return $request->validate([
            'fg_code' => ['required', 'string', 'max:8', 'not_regex:/^0[01];/',
                Rule::unique('fg_models')->ignore($ignore)],
            'name' => 'required|string|max:100',
        ]);
    }
}
