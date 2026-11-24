<?php
// app/Http/Controllers/Tenant/TenantHomeController.php

namespace App\Http\Controllers\Tenant;

use App\Support\InputRules;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Reservation;
use App\Models\Tenant;
use App\Services\TenantHomeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class TenantHomeController extends Controller
{
    // -------------------------------------------------------
    // GET /tenants  (Home)
    // -------------------------------------------------------
    public function index(Request $request, TenantHomeService $home)
    {
        // Bad filter params in a shared/bookmarked URL shouldn't break the
        // Home page — fall back to defaults instead of redirecting.
        $filters = Validator::make($request->query(), $home->roomFilterRules());

        return view('tenants.home', [
            'user'      => Auth::user(),
            'home'      => $home->payload(Auth::user(), $filters->fails() ? [] : $filters->validated()),
        ]);
    }

    // -------------------------------------------------------
    // GET /tenants/home/rooms  (JSON — room browser)
    // -------------------------------------------------------
    public function rooms(Request $request, TenantHomeService $home)
    {
        $validated = $request->validate($home->roomFilterRules());

        return response()->json($home->roomBrowserPayload($validated));
    }

    // ============================================================
    // PAYMENT PROCESSING (Moved from TenantBillingController)
    // ============================================================

    public function pay(Request $request)
    {
        session()->save();

        $validated = $request->validate([
            // An invoice number ("tn-205") or, for a reservation's remaining
            // balance, its reference ("#RSV-101") — reference() rejects the "#"
            'invoice_ref'      => ['required', 'string', 'max:' . InputRules::REFERENCE_NO, 'regex:/^#?[A-Za-z0-9][A-Za-z0-9\-\/ ]*$/'],
            // Bank transfer is no longer offered to tenants
            'payment_method'   => ['required', 'in:gcash,counter,GCash,Over The Counter'],
            'reference_number' => InputRules::reference(false),
            'receipt'          => InputRules::image(false),
        ]);

        $user   = Auth::user();
        $tenant = Tenant::where('user_id', $user->id)->firstOrFail();

        $method = match ($validated['payment_method']) {
            'gcash', 'GCash'              => 'GCash',
            'counter', 'Over The Counter' => 'Over The Counter',
            default                       => 'GCash',
        };

        DB::beginTransaction();
        try {
            $invoice = Invoice::where('transaction_no', $validated['invoice_ref'])
                ->where('tenant_id', $tenant->id)
                ->whereIn('status', ['Unpaid', 'Overdue', 'Partial'])
                ->lockForUpdate()
                ->first();

            $reservation = null;
            if (! $invoice) {
                $reservation = Reservation::where('reference_no', $validated['invoice_ref'])
                    ->where('user_id', $user->id)
                    ->where('status', 'Approved')
                    ->where('remaining', '>', 0)
                    ->lockForUpdate()
                    ->first();
            }

            if (! $invoice && ! $reservation) {
                DB::rollBack();
                return response()->json(['message' => 'Invoice or reservation not found, or already paid/pending.'], 404);
            }

            // The reservation's `remaining` only drops once the admin verifies,
            // so a second submit (double click, another tab) would find the
            // reservation again and open a duplicate balance invoice.
            if ($reservation) {
                $open = Invoice::forRef($reservation->reference_no)
                    ->where('tenant_id', $tenant->id)
                    ->where('description', 'like', 'Reservation balance%')
                    ->whereIn('status', ['Pending', 'Unpaid', 'Partial', 'Overdue'])
                    ->first();

                if ($open) {
                    DB::rollBack();
                    return response()->json([
                        'message' => $open->status === 'Pending'
                            ? 'You already submitted a payment for this balance. It is awaiting admin verification.'
                            : 'This balance already has a bill. Please pay it from your bills list.',
                    ], 409);
                }
            }

            $receiptPath = null;
            if ($request->hasFile('receipt')) {
                $receiptPath = $request->file('receipt')->store('receipts', 'public');
            }

            if ($invoice) {
                // The tenant pays the remaining balance. It stays in
                // pending_amount until the admin verifies it — amount_paid
                // only ever holds verified money (no double counting).
                $invoice->update([
                    'payment_method' => $method,
                    'receipt_no'     => $validated['reference_number'] ?? $invoice->receipt_no,
                    'receipt_path'   => $receiptPath ?? $invoice->receipt_path,
                    'status'         => 'Pending',
                    'pending_amount' => (float) $invoice->balance,
                ]);
            } else {
                $invoice = Invoice::create([
                    'transaction_no' => 'INV-' . strtoupper(uniqid()),
                    'tenant_id'      => $tenant->id,
                    'room_id'        => $reservation->room_id,
                    'tenant_name'    => $reservation->tenant_name,
                    'room_number'    => $reservation->desired_room,
                    'description'    => 'Reservation balance – ' . $reservation->reference_no,
                    'total_amount'   => $reservation->remaining,
                    'amount_paid'    => 0,
                    'pending_amount' => $reservation->remaining,
                    'balance'        => $reservation->remaining,
                    'due_date'       => $reservation->check_in,
                    'payment_method' => $method,
                    'receipt_no'     => $validated['reference_number'] ?? null,
                    'receipt_path'   => $receiptPath,
                    'status'         => 'Pending',
                ]);
                $reservation->update([
                    'payment_method'   => $method,
                    'proof_of_payment' => $receiptPath,
                ]);
            }

            DB::commit();

            event(new \App\Events\InvoiceUpdated('submitted', $invoice->id));

            return response()->json([
                'message' => 'Payment submitted. Awaiting admin verification.',
                'invoice' => $invoice->fresh(),
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);
            return response()->json(['message' => 'Failed to submit payment: ' . $e->getMessage()], 500);
        }
    }

    public function cancelPayment(Request $request)
    {
        $validated = $request->validate(['invoice_ref' => InputRules::reference()]);

        $user   = Auth::user();
        $tenant = Tenant::where('user_id', $user->id)->firstOrFail();

        // Lock + re-check: the admin may be verifying this very payment
        [$invoice, $oldReceipt] = DB::transaction(function () use ($validated, $tenant) {
            $invoice = Invoice::where('transaction_no', $validated['invoice_ref'])
                ->where('tenant_id', $tenant->id)
                ->where('status', 'Pending')
                ->lockForUpdate()
                ->first();

            $oldReceipt = $invoice?->receipt_path;
            if ($invoice) {
                $invoice->update(\App\Services\BillingService::revertSubmission($invoice) + [
                    'receipt_path' => null,
                    'receipt_no'   => null,
                ]);
            }

            return [$invoice, $oldReceipt];
        });

        // Called with fetch(): a redirect would read as success, so answer in JSON
        if (! $invoice) {
            return $request->expectsJson()
                ? response()->json(['message' => 'This payment is no longer pending (it may already be verified).'], 404)
                : back()->with('error', 'Pending invoice not found.');
        }

        if ($oldReceipt && Storage::disk('public')->exists($oldReceipt)) {
            Storage::disk('public')->delete($oldReceipt);
        }

        event(new \App\Events\InvoiceUpdated('cancelled', $invoice->id));

        return $request->expectsJson()
            ? response()->json(['message' => 'Submission cancelled. You can pay again.'])
            : back()->with('success', 'Submission cancelled. You can pay again.');
    }

    public function parseReceipt(Request $request)
    {
        $request->validate(['receipt' => InputRules::image(true)]);

        $result = app(\App\Services\ReceiptOcrService::class)->scan($request->file('receipt'));

        // 200 even when the scan fails: the tenant just types the reference instead
        return response()->json($result);
    }
}
