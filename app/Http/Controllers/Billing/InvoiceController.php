<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\PaymentSubmissionFile;
use App\Support\BillingPublicLinkFactory;
use App\Support\BillingWorkflowMailer;
use App\Support\InvoiceLifecycleManager;
use App\Support\MonthlyInvoiceGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InvoiceController extends Controller
{
    public function __construct(
        private readonly MonthlyInvoiceGenerator $invoiceGenerator,
        private readonly InvoiceLifecycleManager $invoiceLifecycle,
        private readonly BillingWorkflowMailer $billingMailer,
        private readonly BillingPublicLinkFactory $linkFactory,
    ) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', 'max:40'],
            'month' => ['nullable', 'date_format:Y-m'],
        ]);

        $search = trim((string) ($filters['search'] ?? ''));
        $status = trim((string) ($filters['status'] ?? ''));
        $month = trim((string) ($filters['month'] ?? now()->format('Y-m')));

        /** @var Collection<int, Invoice> $invoices */
        $invoices = Invoice::query()
            ->with([
                'tenancy:id,resident_phone,billing_grace_days',
                'property:id,name,city,province',
                'unit:id,code,name',
                'paymentSubmissions:id,invoice_id,status',
            ])
            ->orderByDesc('billing_month')
            ->orderBy('due_on')
            ->get()
            ->map(fn (Invoice $invoice) => $this->invoiceLifecycle->refreshInvoice($invoice));

        $reviewQueue = $invoices
            ->filter(fn (Invoice $invoice) => $invoice->status === Invoice::STATUS_PENDING_REVIEW)
            ->values();

        $overdue = $invoices
            ->filter(fn (Invoice $invoice) => $invoice->isOverdue())
            ->sortByDesc(fn (Invoice $invoice) => $invoice->daysOverdue())
            ->values();

        $filteredInvoices = $invoices
            ->filter(fn (Invoice $invoice) => $this->matchesMonth($invoice, $month))
            ->filter(fn (Invoice $invoice) => $this->matchesStatus($invoice, $status))
            ->filter(fn (Invoice $invoice) => $this->matchesSearch($invoice, $search))
            ->values();

        return Inertia::render('billing/invoices/index', [
            'filters' => [
                'search' => $search,
                'status' => $status,
                'month' => $month,
            ],
            'actions' => [
                'canGenerate' => (bool) $request->user()?->hasAnyRole(['admin', 'manager', 'agent', 'clerk']),
            ],
            'statusOptions' => [
                ['value' => '', 'label' => 'All statuses'],
                ['value' => 'open', 'label' => 'Open'],
                ['value' => Invoice::STATUS_PENDING_REVIEW, 'label' => 'Pending review'],
                ['value' => Invoice::STATUS_PAID, 'label' => 'Paid'],
                ['value' => Invoice::STATUS_PARTIAL, 'label' => 'Partial'],
                ['value' => 'overdue', 'label' => 'Overdue'],
            ],
            'summary' => [
                'outstandingAmount' => round((float) $invoices->sum('outstanding_amount'), 2),
                'pendingReview' => $reviewQueue->count(),
                'overdue' => $overdue->count(),
                'paidThisMonth' => $invoices
                    ->filter(fn (Invoice $invoice) => $invoice->paid_at?->format('Y-m') === now()->format('Y-m'))
                    ->count(),
            ],
            'sections' => [
                'reviewQueue' => $reviewQueue
                    ->take(5)
                    ->map(fn (Invoice $invoice) => $this->serializeInvoiceCard($invoice)),
                'overdue' => $overdue
                    ->take(5)
                    ->map(fn (Invoice $invoice) => $this->serializeInvoiceCard($invoice)),
                'filteredInvoices' => $filteredInvoices
                    ->map(fn (Invoice $invoice) => $this->serializeInvoiceCard($invoice)),
            ],
        ]);
    }

    public function show(Invoice $invoice): Response
    {
        $invoice->load([
            'tenancy:id,resident_phone,billing_grace_days,balance',
            'tenancy.recurringCharges:id,tenancy_id,name,category,amount,is_active,source',
            'property:id,name,city,province,suburb,address_line_1',
            'unit:id,code,name',
            'lineItems:id,invoice_id,recurring_charge_id,label,description,quantity,unit_amount,total_amount,sort_order',
            'paymentSubmissions:id,invoice_id,submitted_by_name,submitted_by_email,payment_reference,amount_claimed,notes,status,submitted_at,reviewed_by,reviewed_at,approved_amount,review_notes',
            'paymentSubmissions.reviewer:id,name',
            'paymentSubmissions.files:id,payment_submission_id,file_path,original_name,mime_type,size_bytes',
        ]);

        $invoice = $this->invoiceLifecycle->refreshInvoice($invoice);

        return Inertia::render('billing/invoices/show', [
            'invoice' => $this->serializeInvoiceDetail($invoice),
            'actions' => [
                'canManage' => (bool) request()->user()?->hasAnyRole(['admin', 'manager', 'agent', 'clerk']),
            ],
        ]);
    }

    public function generate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
        ]);

        $month = (string) ($validated['month'] ?? now()->format('Y-m'));
        $createdInvoices = $this->invoiceGenerator->generateForMonth("{$month}-01");

        $createdInvoices->each(fn (Invoice $invoice) => $this->billingMailer->sendInvoiceIssued($invoice));

        $message = $createdInvoices->isEmpty()
            ? 'No new invoices were created for that month.'
            : "{$createdInvoices->count()} invoice(s) generated and emailed.";

        return to_route('billing.invoices.index', ['month' => $month])->with('toast', [
            'type' => 'success',
            'message' => $message,
        ]);
    }

    public function sendPaymentLink(Invoice $invoice): RedirectResponse
    {
        $this->billingMailer->sendInvoiceIssued($invoice->loadMissing([
            'property:id,name',
            'unit:id,code,name',
            'tenancy:id,billing_grace_days',
        ]));

        return to_route('billing.invoices.show', $invoice)->with('toast', [
            'type' => 'success',
            'message' => 'Payment link sent to the resident.',
        ]);
    }

    public function downloadSubmissionFile(PaymentSubmissionFile $paymentSubmissionFile): StreamedResponse
    {
        return Storage::disk('public')->download(
            $paymentSubmissionFile->file_path,
            $paymentSubmissionFile->original_name,
        );
    }

    private function matchesMonth(Invoice $invoice, string $month): bool
    {
        return $month === '' || $invoice->billing_month?->format('Y-m') === $month;
    }

    private function matchesStatus(Invoice $invoice, string $status): bool
    {
        return match ($status) {
            '' => true,
            'open' => in_array($invoice->status, [
                Invoice::STATUS_ISSUED,
                Invoice::STATUS_PENDING_REVIEW,
                Invoice::STATUS_PARTIAL,
                Invoice::STATUS_DECLINED,
            ], true),
            'overdue' => $invoice->isOverdue(),
            default => $invoice->status === $status,
        };
    }

    private function matchesSearch(Invoice $invoice, string $search): bool
    {
        if ($search === '') {
            return true;
        }

        $haystack = collect([
            $invoice->invoice_number,
            $invoice->resident_name,
            $invoice->resident_email,
            $invoice->property?->name,
            $invoice->unit?->code,
            $invoice->unit?->name,
        ])->filter()->implode(' ');

        return str_contains(strtolower($haystack), strtolower($search));
    }

    private function serializeInvoiceCard(Invoice $invoice): array
    {
        return [
            'id' => $invoice->id,
            'invoiceNumber' => $invoice->invoice_number,
            'residentName' => $invoice->resident_name,
            'residentEmail' => $invoice->resident_email,
            'residentPhone' => $invoice->tenancy?->resident_phone,
            'billingMonth' => optional($invoice->billing_month)->format('Y-m'),
            'billingMonthLabel' => optional($invoice->billing_month)->format('F Y'),
            'status' => $invoice->status,
            'statusLabel' => $this->invoiceStatusLabel($invoice->status),
            'isOverdue' => $invoice->isOverdue(),
            'daysOverdue' => $invoice->daysOverdue(),
            'dueOn' => optional($invoice->due_on)->toDateString(),
            'issuedOn' => optional($invoice->issued_on)->toDateString(),
            'total' => (float) $invoice->total,
            'amountPaid' => (float) $invoice->amount_paid,
            'outstandingAmount' => (float) $invoice->outstanding_amount,
            'pendingSubmissions' => $invoice->paymentSubmissions->where('status', 'submitted')->count(),
            'property' => $invoice->property
                ? [
                    'name' => $invoice->property->name,
                    'city' => $invoice->property->city,
                    'province' => $invoice->property->province,
                ]
                : null,
            'unit' => $invoice->unit
                ? [
                    'code' => $invoice->unit->code,
                    'name' => $invoice->unit->name,
                ]
                : null,
        ];
    }

    private function serializeInvoiceDetail(Invoice $invoice): array
    {
        return [
            ...$this->serializeInvoiceCard($invoice),
            'paymentLink' => $this->linkFactory->paymentPage($invoice),
            'canSendPaymentLink' => filled($invoice->resident_email),
            'lastEmailedAt' => optional($invoice->last_emailed_at)->toDateTimeString(),
            'paidAt' => optional($invoice->paid_at)->toDateTimeString(),
            'notes' => $invoice->notes,
            'tenancy' => $invoice->tenancy
                ? [
                    'id' => $invoice->tenancy->id,
                    'balance' => (float) $invoice->tenancy->balance,
                    'billingGraceDays' => $invoice->tenancy->billing_grace_days,
                    'recurringCharges' => $invoice->tenancy->recurringCharges->map(fn ($charge) => [
                        'id' => $charge->id,
                        'name' => $charge->name,
                        'category' => $charge->category,
                        'amount' => (float) $charge->amount,
                        'source' => $charge->source,
                        'isActive' => (bool) $charge->is_active,
                    ])->values(),
                ]
                : null,
            'property' => $invoice->property
                ? [
                    'name' => $invoice->property->name,
                    'city' => $invoice->property->city,
                    'province' => $invoice->property->province,
                    'suburb' => $invoice->property->suburb,
                    'addressLine1' => $invoice->property->address_line_1,
                ]
                : null,
            'unit' => $invoice->unit
                ? [
                    'code' => $invoice->unit->code,
                    'name' => $invoice->unit->name,
                ]
                : null,
            'lineItems' => $invoice->lineItems->map(fn ($lineItem) => [
                'id' => $lineItem->id,
                'label' => $lineItem->label,
                'description' => $lineItem->description,
                'quantity' => (float) $lineItem->quantity,
                'unitAmount' => (float) $lineItem->unit_amount,
                'totalAmount' => (float) $lineItem->total_amount,
            ])->values(),
            'paymentSubmissions' => $invoice->paymentSubmissions->map(fn ($submission) => [
                'id' => $submission->id,
                'status' => $submission->status,
                'statusLabel' => ucfirst(str_replace('_', ' ', $submission->status)),
                'submittedByName' => $submission->submitted_by_name,
                'submittedByEmail' => $submission->submitted_by_email,
                'paymentReference' => $submission->payment_reference,
                'amountClaimed' => (float) ($submission->amount_claimed ?? 0),
                'approvedAmount' => (float) ($submission->approved_amount ?? 0),
                'notes' => $submission->notes,
                'submittedAt' => optional($submission->submitted_at)->toDateTimeString(),
                'reviewedAt' => optional($submission->reviewed_at)->toDateTimeString(),
                'reviewNotes' => $submission->review_notes,
                'reviewerName' => $submission->reviewer?->name,
                'files' => $submission->files->map(fn ($file) => [
                    'id' => $file->id,
                    'originalName' => $file->original_name,
                    'mimeType' => $file->mime_type,
                    'sizeBytes' => $file->size_bytes,
                    'downloadHref' => route('billing.payment-submission-files.download', $file),
                ])->values(),
            ])->values(),
        ];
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
