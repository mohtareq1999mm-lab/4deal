<?php

namespace Modules\Payments\Http;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Identity\Models\User;
use Modules\Payments\Http\Resources\InvoiceResource;
use Modules\Payments\Services\InvoiceService;
use Symfony\Component\HttpFoundation\Response;

class InvoiceController extends Controller
{
    public function __construct(private InvoiceService $invoices) {}

    /**
     * My invoices
     *
     * The signed-in user's invoices, newest first, paged (`page`, `per_page`). An invoice exists only after an Admin approved a payment. `pdf_ready` is `false` until the PDF has been made (a few seconds after approval).
     *
     * **Permission:** signed-in user (user bearer token); no Admin permission.
     *
     * **Errors:** only the common ones (401 `auth.unauthenticated`).
     *
     * **Tests:** TC-E5-06-08.
     *
     * @errors auth.unauthenticated
     */
    public function index(Request $request): JsonResponse
    {
        $page = $this->invoices->paginateMine($this->user($request), ApiResponse::perPage($request));

        return ApiResponse::success(InvoiceResource::collection($page->items())->resolve(), ApiResponse::pageMeta($page));
    }

    /**
     * One of my invoices
     *
     * **Permission:** signed-in user (user bearer token); no Admin permission.
     *
     * **Errors:** 404 `http.not_found` when there is no such invoice or it is not yours.
     *
     * **Tests:** TC-E5-06-08, TC-E5-06-10.
     *
     * @errors http.not_found auth.unauthenticated
     */
    public function show(Request $request, int $invoice): JsonResponse
    {
        return ApiResponse::success(new InvoiceResource($this->invoices->findMine($this->user($request), $invoice)));
    }

    /**
     * Download my invoice PDF
     *
     * Streams the stored PDF (not JSON): `application/pdf`, in the language you had when the invoice was issued. There is no public or temporary link, and the file is never made again.
     *
     * **Permission:** signed-in user (user bearer token); no Admin permission.
     *
     * **Errors**
     *
     * - 404 `http.not_found`: no such invoice, it is not yours, or the file is missing.
     * - 409 `payments.invoice_not_ready`: the PDF is not made yet. Try again in a few minutes.
     *
     * **Tests:** TC-E5-06-08 to 10.
     *
     * @errors http.not_found payments.invoice_not_ready auth.unauthenticated
     */
    public function pdf(Request $request, int $invoice): Response
    {
        return $this->invoices->pdfOf($this->user($request), $invoice);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user('api');
    }
}
