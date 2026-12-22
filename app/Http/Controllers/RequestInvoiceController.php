<?php

namespace App\Http\Controllers;

use App\Billing\RequestInvoices;
use App\Models\PropertyRequest;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A confirmed payment's invoice as a PDF, at a signed address (from the email, the member's app and
 * the request in administration): ?in=ar|en for the language, ?download=1 to save it.
 */
class RequestInvoiceController extends Controller
{
    public function __invoke(Request $httpRequest, PropertyRequest $request, RequestInvoices $invoices): Response
    {
        abort_unless($request->invoice_number, 404);

        return $invoices->response($request, RequestInvoices::requested($httpRequest), $httpRequest->boolean('download'));
    }
}
