<?php

namespace App\Http\Controllers;

use App\Models\LabOrder;
use App\Models\LabOrderAttachment;
use App\Models\User;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class LabOrderAttachmentController extends Controller
{
    public function download(LabOrder $labOrder, LabOrderAttachment $attachment): Response
    {
        Gate::authorize('view', $labOrder);
        abort_unless((int) $attachment->lab_order_id === (int) $labOrder->id, 404);
        abort_unless((int) $attachment->clinic_id === (int) $labOrder->clinic_id, 404);

        $user = request()->user();
        abort_unless($user instanceof User, 403);

        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404);

        return Storage::disk($attachment->disk)->download(
            $attachment->path,
            $attachment->original_name,
        );
    }
}
