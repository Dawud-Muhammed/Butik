<?php

namespace App\Http\Controllers;

use App\Services\Cloth;
use App\Services\Desk;
use App\Services\Documents;
use App\Services\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class MaterialsController extends Controller
{
    public function index()
    {
        $branch = Desk::branch();
        Desk::check('materials.view_available');
        $rolls = DB::table('cloth_rolls as r')->leftJoin('jobs as j', 'j.id', '=', 'r.job_id')->where('r.branch_id', $branch)->select('r.*', 'j.number')->latest('r.id')->get();
        $seeCost = Desk::can('stock.see_cost');
        $seeLedger = Desk::can('materials.reserve') || Desk::can('stock.receive');
        $documents = Desk::can('receipts.print') && Desk::can('receipts.view') ? Documents::summaries('roll_id', $rolls->pluck('id')) : [];
        foreach ($rolls as $r) {
            $r->receipt = $documents[$r->id][0]->id ?? null;
            if (! $seeCost) {
                unset($r->cost,$r->supplier);
            }
            if (! $seeLedger) {
                unset($r->reference,$r->received_by);
            }
        }
        $moves = DB::table('cloth_movements as m')->join('cloth_rolls as r', 'm.roll_id', '=', 'r.id')->leftJoin('jobs as j', 'j.id', '=', 'm.job_id')->leftJoin('users as u', 'u.id', '=', 'm.user_id')->where('r.branch_id', $branch)->select('m.*', 'r.code', 'r.unit', 'j.number', 'u.name')->orderByDesc('m.id')->get();
        if (! $seeLedger) {
            foreach ($moves as $m) {
                unset($m->note);
            }
        }

        return Inertia::render('Materials', ['rolls' => $rolls, 'moves' => $moves]);
    }

    public function receive(Request $request)
    {
        $branch = Desk::branch();
        $jobId = $request->integer('job_id') ?: null;
        Desk::check($jobId ? 'customer_cloth.receive' : 'stock.receive');
        if ($jobId) {
            Desk::check('customer_cloth.record_condition');
            $request->validate(['reference' => 'required|string|max:180']);
        }
        $data = $request->validate([
            'code' => 'required|string|max:60', 'description' => 'required|string|max:180', 'condition' => 'required|string|max:250', 'location' => 'required|string|max:160',
            'supplier' => 'nullable|string|max:150', 'lot' => 'nullable|string|max:120', 'reference' => 'nullable|string|max:180',
            'unit' => 'required|in:m,pc', 'width' => 'nullable|integer|min:1|max:5000', 'cost' => 'nullable|decimal:0,3|between:0,10000000', 'quantity' => 'required|decimal:0,3|between:0.001,100000',
        ]);
        DB::transaction(function () use ($branch, $jobId, $data) {
            if ($jobId) {
                $job = DB::table('jobs')->where('branch_id', $branch)->lockForUpdate()->find($jobId);
                abort_unless($job && ($job->measurer_id === auth()->id() || Desk::can('materials.reserve')), 403);
                Cloth::assert($job->status === 'draft', 'Receive customer cloth before quoting.');
            }
            $data['code'] = strtoupper(trim($data['code']));
            $data['on_hand'] = Cloth::units($data['quantity'], $data['unit']);
            unset($data['quantity']);
            $data['cost'] = $jobId || ! isset($data['cost']) ? null : Money::parse((string) $data['cost'], null, 'cost');
            $row = $data + ['job_id' => $jobId, 'branch_id' => $branch, 'received_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now()];
            $saved = DB::table('cloth_rolls')->insertOrIgnore($row);
            Cloth::assert($saved === 1, 'This roll code is in use. Check the existing receipt before entering a different code.');
            $id = DB::table('cloth_rolls')->where('branch_id', $branch)->where('code', $data['code'])->value('id');
            Cloth::movement($id, $jobId, $data['on_hand'], $jobId ? 'entrusted' : 'received', $data['condition']);
            Documents::issue('Fabric receipt', 'roll_id', DB::table('cloth_rolls')->find($id), [
                'Roll' => $data['code'], 'Origin' => $jobId ? 'Customer · '.$job->number : 'Shop',
                'Material' => $data['description'], 'Condition' => $data['condition'], 'Received' => ($data['on_hand'] / 1000).' '.$data['unit'],
                'Reference' => $data['reference'] ?? null,
            ]);
            Desk::audit('cloth.received', 'cloth_roll', $id);
            if ($jobId) {
                DB::table('jobs')->where('id', $jobId)->increment('revision');
            }
        });

        return back()->with('success', 'Material received.');
    }
}
