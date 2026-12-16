<?php

namespace App\Http\Controllers;

use App\Services\Desk;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DocumentController extends Controller
{
    public function __invoke(Request $request, int $id)
    {
        $document = DB::table('issued_documents')->find($id);
        abort_unless($document, 404);
        if ($request->user()->kind === 'customer') {
            abort_unless($document->user_id === $request->user()->id && $document->kind !== 'Packing slip', 404);
        } else {
            abort_unless(Desk::branch() === $document->branch_id, 404);
            Desk::check(match (true) {
                (bool) $document->appointment_id => 'appointments.view',
                (bool) $document->roll_id => 'materials.view_available',
                default => 'orders.view',
            });
            if ($document->order_id || $document->roll_id) {
                Desk::check('receipts.print');
                Desk::check('receipts.view');
            }
        }
        Desk::audit('document.view', 'document', $id, ['kind' => $document->kind], $document->branch_id);

        return response()->view('document', ['doc' => $document] + json_decode($document->snapshot, true))
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
