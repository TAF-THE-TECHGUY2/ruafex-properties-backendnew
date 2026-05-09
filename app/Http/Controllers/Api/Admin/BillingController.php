<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\PaymentSubmission;
use App\Models\Tenancy;
use App\Support\BillingWorkflowMailer;
use App\Support\InvoiceLifecycleManager;
use App\Support\MonthlyInvoiceGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BillingController extends Controller
{
    public function __construct(
        private readonly MonthlyInvoiceGenerator $invoiceGenerator,
        private readonly InvoiceLifecycleManager $invoiceLifecycle,
        private readonly BillingWorkflowMailer $billingMailer,
    ) {}

    public function overview(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', 'max:40'],
        ]);

        $search = trim((string) ($validated['search'] ?? ''));
        $status = trim((string) ($validated['status'] ?? ''));
        $billingMonth = CarbonImmutable::parse(($validated['month'] ?? now()->format('Y-m')).'-01')->startOfMonth();
        $periodStart = $billingMonth->startOfMonth();
        $periodEnd = $billingMonth->endOfMonth();

        $tenancies = Tenancy::query()
            ->with([
                'property:id,slug,name',
                'unit:id,property_id,code,name',
                'lease:id,status,rent_amount',
            ])
            ->whereIn('status', [Tenancy::STATUS_ACTIVE, Tenancy::STATUS_NOTICE_GIVEN])
            ->where(function ($query) use ($periodEnd) {
                $query
                    ->whereNull('move_in_date')
                    ->orWhereDate('move_in_date', '<=', $periodEnd->toDateString());
            })
            ->where(function ($query) use ($periodStart) {
                $query
                    ->whereNull('move_out_date')
                    ->orWhereDate('move_out_date', '>=', $periodStart->toDateString());
            })
            ->orderBy('resident_name')
            ->get();

        $invoiceMap = Invoice::query()
            ->with([
                'tenancy:id,billing_grace_days',
                'property:id,name',
                'unit:id,code,name',
                'paymentSubmissions:id,invoice_id,status',
            ])
            ->whereIn('tenancy_id', $tenancies->pluck('id'))
            ->whereDate('billing_month', $billingMonth->toDateString())
            ->get()
            ->map(fn (Invoice $invoice) => $this->invoiceLifecycle->refreshInvoice($invoice))
            ->keyBy('tenancy_id');

        $items = $tenancies
            ->map(function (Tenancy $tenancy) use ($invoiceMap, $billingMonth) {
                /** @var Invoice|null $invoice */
                $invoice = $invoiceMap->get($tenancy->id);

                $status = $invoice?->status ?? 'unbilled';
                $statusLabel = $invoice ? $this->invoiceStatusLabel($invoice->status) : 'Not billed';
                $monthlyRent = (float) ($tenancy->lease?->rent_amount ?? $tenancy->monthly_rent ?? 0);
                $canSendReminder = $invoice
                    && filled($invoice->resident_email)
                    && ! in_array($invoice->status, [Invoice::STATUS_PAID, Invoice::STATUS_VOID], true);

                return [
                    'tenantId' => $tenancy->id,
                    'tenantName' => $tenancy->resident_name,
                    'tenantEmail' => $tenancy->resident_email,
                    'tenantPhone' => $tenancy->resident_phone,
                    'tenantStatus' => $tenancy->status,
                    'propertySlug' => $tenancy->property?->slug,
                    'propertyName' => $tenancy->property?->name,
                    'unitId' => $tenancy->unit_id,
                    'unitCode' => $tenancy->unit?->code ?: $tenancy->unit?->name,
                    'monthlyRent' => $monthlyRent,
                    'balance' => (float) ($tenancy->balance ?? 0),
                    'billingMonth' => $billingMonth->format('Y-m'),
                    'billingMonthLabel' => $billingMonth->format('F Y'),
                    'needsInvoice' => ! $invoice,
                    'invoice' => $invoice ? [
                        'id' => $invoice->id,
                        'invoiceNumber' => $invoice->invoice_number,
                        'status' => $status,
                        'statusLabel' => $statusLabel,
                        'issuedOn' => optional($invoice->issued_on)->toDateString(),
                        'dueOn' => optional($invoice->due_on)->toDateString(),
                        'total' => (float) $invoice->total,
                        'amountPaid' => (float) $invoice->amount_paid,
                        'outstandingAmount' => (float) $invoice->outstanding_amount,
                        'lastEmailedAt' => optional($invoice->last_emailed_at)->toDateTimeString(),
                        'isOverdue' => $invoice->isOverdue(),
                        'daysOverdue' => $invoice->daysOverdue(),
                        'pendingSubmissions' => $invoice->paymentSubmissions->where('status', 'submitted')->count(),
                        'canSendReminder' => $canSendReminder,
                    ] : null,
                    'isOverdue' => $invoice?->isOverdue() ?? false,
                    'daysOverdue' => $invoice?->daysOverdue() ?? 0,
                    'status' => $status,
                    'statusLabel' => $statusLabel,
                    'canSendReminder' => $canSendReminder,
                ];
            })
            ->filter(function (array $row) use ($search, $status) {
                if ($search !== '') {
                    $haystack = strtolower(implode(' ', array_filter([
                        $row['tenantName'],
                        $row['tenantEmail'],
                        $row['tenantPhone'],
                        $row['propertyName'],
                        $row['propertySlug'],
                        $row['unitCode'],
                        $row['invoice']['invoiceNumber'] ?? null,
                    ])));

                    if (! str_contains($haystack, strtolower($search))) {
                        return false;
                    }
                }

                return match ($status) {
                    '' => true,
                    'overdue' => $row['isOverdue'] === true,
                    'unbilled' => $row['needsInvoice'] === true,
                    'open' => in_array($row['status'], [Invoice::STATUS_ISSUED, Invoice::STATUS_PENDING_REVIEW, Invoice::STATUS_PARTIAL, Invoice::STATUS_DECLINED], true),
                    default => $row['status'] === $status,
                };
            })
            ->values();

        return response()->json([
            'month' => $billingMonth->format('Y-m'),
            'monthLabel' => $billingMonth->format('F Y'),
            'summary' => [
                'activeTenants' => $items->count(),
                'invoiced' => $items->where('needsInvoice', false)->count(),
                'overdue' => $items->where('isOverdue', true)->count(),
                'outstandingAmount' => round((float) $items->sum(fn (array $row) => (float) ($row['invoice']['outstandingAmount'] ?? 0)), 2),
                'paid' => $items->where('status', Invoice::STATUS_PAID)->count(),
            ],
            'items' => $items,
            'statusOptions' => [
                ['value' => '', 'label' => 'All statuses'],
                ['value' => 'open', 'label' => 'Open'],
                ['value' => 'overdue', 'label' => 'Overdue'],
                ['value' => 'unbilled', 'label' => 'Not billed'],
                ['value' => Invoice::STATUS_PENDING_REVIEW, 'label' => 'Pending Review'],
                ['value' => Invoice::STATUS_PARTIAL, 'label' => 'Partial'],
                ['value' => Invoice::STATUS_PAID, 'label' => 'Paid'],
                ['value' => Invoice::STATUS_DECLINED, 'label' => 'Declined'],
                ['value' => Invoice::STATUS_ISSUED, 'label' => 'Issued'],
            ],
        ]);
    }

    public function generate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
        ]);

        $month = (string) ($validated['month'] ?? now()->format('Y-m'));
        $createdInvoices = $this->invoiceGenerator->generateForMonth("{$month}-01");

        $createdInvoices->each(fn (Invoice $invoice) => $this->billingMailer->sendInvoiceIssued($invoice));

        return response()->json([
            'message' => $createdInvoices->isEmpty()
                ? 'No new invoices were created for that month.'
                : "{$createdInvoices->count()} invoice(s) generated and emailed.",
            'createdCount' => $createdInvoices->count(),
        ]);
    }

    public function sendReminder(int $invoiceId): JsonResponse
    {
        $invoice = Invoice::query()->with([
            'property:id,name',
            'unit:id,code,name',
            'tenancy:id,billing_grace_days',
            'paymentSubmissions:id,invoice_id,status',
        ])->findOrFail($invoiceId);

        $invoice = $this->invoiceLifecycle->refreshInvoice($invoice);

        if (! filled($invoice->resident_email)) {
            return response()->json(['message' => 'Resident has no email address on file.'], 422);
        }

        if (in_array($invoice->status, [Invoice::STATUS_PAID, Invoice::STATUS_VOID], true)) {
            return response()->json(['message' => 'That invoice does not need a reminder.'], 422);
        }

        $this->billingMailer->sendInvoiceIssued($invoice);
        $invoice->refresh();

        return response()->json([
            'message' => 'Reminder sent.',
            'invoiceId' => $invoice->id,
            'lastEmailedAt' => optional($invoice->last_emailed_at)->toDateTimeString(),
        ]);
    }

    public function sendBulkReminders(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'invoiceIds' => ['required', 'array', 'min:1', 'max:500'],
            'invoiceIds.*' => ['required', 'integer'],
        ]);

        $invoices = Invoice::query()->with([
            'property:id,name',
            'unit:id,code,name',
            'tenancy:id,billing_grace_days',
            'paymentSubmissions:id,invoice_id,status',
        ])->whereIn('id', $validated['invoiceIds'])->get();

        $sent = 0;
        $skipped = 0;

        foreach ($invoices as $invoice) {
            $invoice = $this->invoiceLifecycle->refreshInvoice($invoice);

            if (! filled($invoice->resident_email) || in_array($invoice->status, [Invoice::STATUS_PAID, Invoice::STATUS_VOID], true)) {
                $skipped++;
                continue;
            }

            $this->billingMailer->sendInvoiceIssued($invoice);
            $sent++;
        }

        return response()->json([
            'message' => "Sent {$sent} reminder(s).",
            'sentCount' => $sent,
            'skippedCount' => $skipped,
        ]);
    }

    public function recordPayment(int $invoiceId, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'submittedByName' => ['nullable', 'string', 'max:120'],
            'submittedByEmail' => ['nullable', 'email:rfc', 'max:255'],
            'paymentReference' => ['nullable', 'string', 'max:120'],
            'amountClaimed' => ['nullable', 'numeric', 'min:0.01'],
            'approvedAmount' => ['nullable', 'numeric', 'min:0.01'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'reviewNotes' => ['nullable', 'string', 'max:1000'],
            'markAsPaid' => ['nullable', 'boolean'],
            'files' => ['nullable', 'array', 'max:5'],
            'files.*' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ]);

        $markAsPaid = (bool) ($validated['markAsPaid'] ?? false);

        $invoice = Invoice::query()->with([
            'tenancy:id,billing_grace_days,balance',
            'property:id,name',
            'unit:id,code,name',
            'paymentSubmissions:id,invoice_id,status',
        ])->findOrFail($invoiceId);

        $invoice = $this->invoiceLifecycle->refreshInvoice($invoice);

        if ($invoice->status === Invoice::STATUS_VOID) {
            throw ValidationException::withMessages([
                'invoice' => ['Void invoices cannot accept payment records.'],
            ]);
        }

        if ($invoice->status === Invoice::STATUS_PAID && ! $markAsPaid) {
            throw ValidationException::withMessages([
                'invoice' => ['That invoice is already fully paid.'],
            ]);
        }

        $submission = null;

        DB::transaction(function () use ($invoiceId, $request, $validated, $markAsPaid, &$submission): void {
            $invoice = Invoice::query()
                ->lockForUpdate()
                ->with('tenancy:id,balance')
                ->findOrFail($invoiceId);

            $invoice = $this->invoiceLifecycle->refreshInvoice($invoice);

            if ($invoice->paymentSubmissions()->where('status', PaymentSubmission::STATUS_SUBMITTED)->exists()) {
                throw ValidationException::withMessages([
                    'invoice' => ['A payment proof is already waiting for review for this invoice. Review it before adding another one.'],
                ]);
            }

            if ($invoice->status === Invoice::STATUS_VOID) {
                throw ValidationException::withMessages([
                    'invoice' => ['Void invoices cannot accept payment records.'],
                ]);
            }

            $amountClaimed = (float) ($validated['amountClaimed']
                ?? $validated['approvedAmount']
                ?? $invoice->outstanding_amount);

            if ($amountClaimed <= 0) {
                throw ValidationException::withMessages([
                    'amountClaimed' => ['Enter an amount greater than zero.'],
                ]);
            }

            $submittedByName = trim((string) ($validated['submittedByName'] ?? '')) ?: ((string) ($invoice->resident_name ?: ($request->user()?->name ?? 'Payment recorded')));
            $submittedByEmail = trim((string) ($validated['submittedByEmail'] ?? '')) ?: ((string) ($invoice->resident_email ?: ($request->user()?->email ?? '')));

            $submission = PaymentSubmission::query()->create([
                'invoice_id' => $invoice->id,
                'submitted_by_name' => $submittedByName,
                'submitted_by_email' => $submittedByEmail !== '' ? $submittedByEmail : null,
                'payment_reference' => $validated['paymentReference'] ?? null,
                'amount_claimed' => round($amountClaimed, 2),
                'notes' => $validated['notes'] ?? null,
                'status' => $markAsPaid ? PaymentSubmission::STATUS_APPROVED : PaymentSubmission::STATUS_SUBMITTED,
                'submitted_at' => now(),
            ]);

            foreach (($validated['files'] ?? []) as $file) {
                $path = $file->storeAs(
                    "billing/invoices/{$invoice->id}/submissions",
                    Str::uuid()->toString().'.'.$file->getClientOriginalExtension(),
                    'public',
                );

                $submission->files()->create([
                    'file_path' => $path,
                    'original_name' => $file->getClientOriginalName(),
                    'mime_type' => $file->getClientMimeType(),
                    'size_bytes' => $file->getSize(),
                ]);
            }

            if ($markAsPaid) {
                $approvedAmount = (float) ($validated['approvedAmount'] ?? $submission->amount_claimed ?? $invoice->outstanding_amount);

                if ($approvedAmount <= 0 || $approvedAmount > (float) $invoice->outstanding_amount) {
                    throw ValidationException::withMessages([
                        'approvedAmount' => ['Approved amount must be between zero and the outstanding balance.'],
                    ]);
                }

                $submission->forceFill([
                    'approved_amount' => round($approvedAmount, 2),
                    'reviewed_by' => $request->user()?->id,
                    'reviewed_at' => now(),
                    'review_notes' => $validated['reviewNotes'] ?? null,
                ])->save();

                $invoice->forceFill([
                    'amount_paid' => round((float) $invoice->amount_paid + $approvedAmount, 2),
                ])->save();
            } else {
                $invoice->forceFill([
                    'status' => Invoice::STATUS_PENDING_REVIEW,
                ])->save();
            }

            $invoice = $this->invoiceLifecycle->refreshInvoice($invoice);

            if ($invoice->tenancy) {
                $this->invoiceLifecycle->syncTenancyBalance($invoice->tenancy);
            }
        });

        $submission?->refresh();

        if ($submission) {
            $submission->loadMissing([
                'invoice:id,invoice_number,resident_name,resident_email,billing_month,due_on,total,outstanding_amount,property_id,unit_id',
                'invoice.property:id,name',
                'invoice.unit:id,code,name',
            ]);

            if ($markAsPaid) {
                $this->billingMailer->sendPaymentApproved($submission);
            } else {
                $this->billingMailer->sendPaymentSubmissionReceived($submission);
                $this->billingMailer->sendNewPaymentSubmissionAlert($submission);
            }
        }

        $invoice = Invoice::query()->with([
            'tenancy:id,billing_grace_days,balance',
            'property:id,name',
            'unit:id,code,name',
            'paymentSubmissions:id,invoice_id,status',
        ])->findOrFail($invoiceId);
        $invoice = $this->invoiceLifecycle->refreshInvoice($invoice);
        if ($invoice->tenancy) {
            $this->invoiceLifecycle->syncTenancyBalance($invoice->tenancy);
            $invoice->load('tenancy:id,billing_grace_days,balance');
        }

        return response()->json([
            'message' => $markAsPaid ? 'Payment recorded and invoice updated.' : 'Proof of payment uploaded for review.',
            'invoice' => [
                'id' => $invoice->id,
                'status' => $invoice->status,
                'statusLabel' => $this->invoiceStatusLabel($invoice->status),
                'amountPaid' => (float) $invoice->amount_paid,
                'outstandingAmount' => (float) $invoice->outstanding_amount,
                'paidAt' => optional($invoice->paid_at)->toDateTimeString(),
                'pendingSubmissions' => $invoice->paymentSubmissions->where('status', 'submitted')->count(),
            ],
        ]);
    }

    private function invoiceStatusLabel(string $status): string
    {
        return match ($status) {
            Invoice::STATUS_DRAFT => 'Draft',
            Invoice::STATUS_ISSUED => 'Issued',
            Invoice::STATUS_PENDING_REVIEW => 'Pending Review',
            Invoice::STATUS_PAID => 'Paid',
            Invoice::STATUS_PARTIAL => 'Partial',
            Invoice::STATUS_DECLINED => 'Declined',
            Invoice::STATUS_VOID => 'Void',
            default => ucfirst(str_replace('_', ' ', $status)),
        };
    }
}
