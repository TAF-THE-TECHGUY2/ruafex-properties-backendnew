# Monthly Billing Blueprint

## Audit

The current Laravel app already has the right leasing anchors for billing:

- `properties` describe the building and public marketing record.
- `units` describe rentable inventory and still hold template rent defaults.
- `leases` capture the agreed deal at approval time.
- `tenancies` are the real resident account once move-in is on track or complete.

That means monthly billing should live on `tenancies`, not on `applications`, and not directly on `room_types`.

### Existing model responsibilities

- `room_types` should stay templates only.
- `units` can still keep default rent/deposit values for availability and quoting.
- `leases` store the agreed rent/deposit snapshot for the resident.
- `tenancies` should own recurring billing configuration, invoice history, balances, and payment review.

## Structural Assumptions

These assumptions drive the implementation:

1. Billing needs tenancy-level due-date rules, so `tenancies` gets:
   - `billing_day_of_month`
   - `billing_grace_days`
2. `overdue` is treated as a derived risk flag on top of invoice status instead of a primary stored status.
   - This lets an invoice stay `partial` or `pending_review` while still being displayed correctly in the workflow.
3. Room type charges are copied once into tenancy recurring charges.
   - Later room-type edits must not silently change active residents.
4. Admin generates invoices.
5. Tenants upload proof of payment through a secure signed link.
6. Admin approves or declines the payment submission.

## Workflow

1. A resident becomes active or upcoming on a tenancy.
2. The system ensures that tenancy has its own recurring charges:
   - rent
   - copied template charges from the linked room type
   - future manual charges can be added later
3. Admin generates invoices for a billing month.
4. The app creates one invoice per eligible tenancy with line items from active recurring charges.
5. The resident receives an email with a signed payment-proof link.
6. The resident uploads proof of payment and optional notes/reference.
7. The invoice moves into `pending_review`.
8. Admin reviews the submission and either:
   - approves it, updating paid/outstanding totals
   - declines it, sending the resident back to resubmit
9. Overdue visibility is derived from:
   - `due_on`
   - `billing_grace_days`
   - remaining outstanding amount

## Status Design

### Invoice statuses

- `draft`
- `issued`
- `pending_review`
- `paid`
- `partial`
- `declined`
- `void`

Derived billing flags:

- `is_overdue`
- `days_overdue`

### Payment submission statuses

- `submitted`
- `approved`
- `declined`

## Schema

### `tenancy_recurring_charges`

Per-tenancy billing snapshot.

- `tenancy_id`
- `name`
- `code`
- `category`
- `amount`
- `billing_frequency`
- `starts_on`
- `ends_on`
- `is_mandatory`
- `is_active`
- `sort_order`
- `source`
- `source_reference`
- `notes`

### `invoices`

Monthly resident billing records.

- `tenancy_id`
- `property_id`
- `unit_id`
- `invoice_number`
- `resident_name`
- `resident_email`
- `billing_month`
- `billing_period_start`
- `billing_period_end`
- `issued_on`
- `due_on`
- `status`
- `subtotal`
- `total`
- `amount_paid`
- `outstanding_amount`
- `last_emailed_at`
- `paid_at`
- `voided_at`
- `notes`

### `invoice_line_items`

Frozen monthly charge snapshot.

- `invoice_id`
- `recurring_charge_id`
- `item_type`
- `label`
- `description`
- `quantity`
- `unit_amount`
- `total_amount`
- `sort_order`

### `payment_submissions`

Resident proof-of-payment uploads.

- `invoice_id`
- `submitted_by_name`
- `submitted_by_email`
- `payment_reference`
- `amount_claimed`
- `notes`
- `status`
- `submitted_at`
- `reviewed_by`
- `reviewed_at`
- `approved_amount`
- `review_notes`

### `payment_submission_files`

Attachments for review.

- `payment_submission_id`
- `file_path`
- `original_name`
- `mime_type`
- `size_bytes`

## UI Plan

### Admin

`Billing -> Invoices`

- summary cards:
  - outstanding
  - pending review
  - overdue
  - paid this month
- review queue for uploaded proofs
- overdue queue
- filterable invoice list by month, status, and resident/property search

`Billing -> Invoice Detail`

- resident, unit, due date, status, overdue visibility
- line items
- payment link / resend email action
- review cards for each payment submission

### Public

`/billing/pay/{invoice}` via signed route

- invoice summary
- amount due
- due date
- upload proof of payment
- payment reference / notes
- confirmation state if already awaiting review or already paid

## First Implementation Slice

This first slice focuses on:

- tenancy-level recurring charges
- monthly invoice generation
- invoice summary and review workspace
- secure public upload page
- approval / decline flow
- invoice and payment emails

It does not yet include:

- automated scheduler wiring
- resident self-service account history
- manual recurring charge editing UI
- bulk reminder campaigns
