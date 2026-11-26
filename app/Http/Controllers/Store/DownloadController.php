<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\DownloadGrant;
use App\Support\UploadStorage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Digital downloads: a customer's own link to a file they bought (counted, and refused once
 * used up, expired or revoked, with a page saying why), and the member's list of every file.
 */
class DownloadController extends Controller
{
    public function __invoke(Request $request, string $token, UploadStorage $storage): Response|View
    {
        $grant = DownloadGrant::query()->where('token', $token)->with(['file', 'orderItem.order'])->firstOrFail();
        $order = $grant->orderItem?->order;
        abort_if($grant->file === null || $order === null, 404);
        // Checked and counted under a lock, so clicks at the same moment can't pass the limit together.
        $problem = DB::transaction(function () use ($grant, $order): ?string {
            $locked = DownloadGrant::query()->lockForUpdate()->findOrFail($grant->id);
            $problem = $locked->problem() ?? ($order->isPaid() ? null : 'revoked');
            if ($problem === null) {
                $locked->forceFill(['downloads' => $locked->downloads + 1, 'last_downloaded_at' => now()])->save();
            }

            return $problem;
        });
        if ($problem !== null) {
            return response()->view('store.download-unavailable', ['problem' => $problem, 'order' => $order], 410);
        }
        $response = $storage->response($grant->file->path, (string) ($grant->file->mime ?: 'application/octet-stream'));
        if (! $response->isRedirection()) {
            $response->headers->set('Content-Disposition', $response->headers->makeDisposition('attachment', $grant->file->name, preg_replace('/[^\x20-\x7E]/', '_', $grant->file->name) ?: 'download'));
        }

        return $response;
    }

    public function index(Request $request): View
    {
        $grants = DownloadGrant::query()->with(['file', 'orderItem.order'])
            ->whereHas('orderItem.order', fn ($q) => $q->where('user_id', $request->user()->id)->whereIn('payment_status', ['paid', 'partially_refunded']))
            ->latest('id')->get();

        return view('store.downloads', ['grants' => $grants]);
    }
}
