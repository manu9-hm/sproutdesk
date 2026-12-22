'use client';

import { useState } from 'react';
import { useAction } from '@/lib/client';
import { day, money, month, toPaise } from '@/lib/format.mjs';
import Field from './Field';
import Problem from './Problem';

const STATUS = { paid: 'Paid', overdue: 'Overdue', part_paid: 'Part paid', unpaid: 'Unpaid' };

export function GenerateButton({ period }) {
  const { run, pending, error } = useAction();
  const [created, setCreated] = useState(null);

  return (
    <div className="generate">
      <button type="button" className="primary" disabled={pending}
        onClick={() => run('POST', '/invoices/generate', { period }, (data) => setCreated(data.created))}>
        {pending ? 'Creating invoices' : `Create ${month(period)} invoices`}
      </button>
      <Problem>{error}</Problem>
      {created !== null && !pending && (
        <p role="status">{created === 0 ? 'Every child already has an invoice for this month.' : `${created} ${created === 1 ? 'invoice' : 'invoices'} created.`}</p>
      )}
    </div>
  );
}

export default function InvoiceList({ invoices, canCollect }) {
  return (
    <ul className="sheet">
      {invoices.map((invoice) => <Invoice key={invoice.id} invoice={invoice} canCollect={canCollect} />)}
    </ul>
  );
}

function Invoice({ invoice, canCollect }) {
  const [open, setOpen] = useState(false);
  const owed = invoice.total_paise - invoice.paid_paise;

  return (
    <li>
      {owed === 0 && <span className="mark mark-in" aria-hidden="true">✓</span>}
      <div className="row-main">
        <strong>{invoice.child}</strong>
        <p className="quiet">
          {invoice.lines.map((line) => `${line.description} ${money(line.amount_paise)}`).join(', ')}
        </p>
        {open && owed > 0 && <PaymentForm invoiceId={invoice.id} owed={owed} onPaid={() => setOpen(false)} />}
      </div>
      <div className="amount">
        <strong>{money(invoice.total_paise)}</strong>
        <span className={`status status-${invoice.status}`}>
          {STATUS[invoice.status]}{owed > 0 && invoice.paid_paise > 0 ? `, ${money(owed)} left` : ''}
        </span>
        {owed > 0 && <span className="quiet">Due {day(invoice.due_on, { day: 'numeric', month: 'short' })}</span>}
      </div>
      {canCollect && (owed > 0
        ? <button type="button" aria-expanded={open} aria-label={`Record payment for ${invoice.child}`} onClick={() => setOpen(!open)}>{open ? 'Cancel' : 'Record payment'}</button>
        : <span className="no-action" />)}
    </li>
  );
}

function PaymentForm({ invoiceId, owed, onPaid }) {
  const { run, pending, error, fields } = useAction();
  const [amountError, setAmountError] = useState(null);
  // One key per opened form: pressing the button again after a timeout cannot pay twice.
  const [key] = useState(() => crypto.randomUUID());

  function submit(event) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const amount = toPaise(form.get('amount'));
    setAmountError(amount ? null : 'Enter an amount in rupees, like 9500 or 9500.50.');
    if (!amount) return;
    run('POST', `/invoices/${invoiceId}/payments`, { amount_paise: amount, method: form.get('method'), idempotency_key: key }, onPaid);
  }

  return (
    <form onSubmit={submit} className="payment-form" noValidate>
      <Problem>{error}</Problem>
      <Field label="Amount received (₹)" name="amount" inputMode="decimal" defaultValue={owed / 100} error={amountError ?? fields.amount_paise} />
      <Field as="select" label="Paid by" name="method">
        <option value="upi">UPI</option>
        <option value="cash">Cash</option>
        <option value="card">Card</option>
        <option value="bank_transfer">Bank transfer</option>
      </Field>
      <button className="primary" disabled={pending}>{pending ? 'Saving' : 'Save payment'}</button>
    </form>
  );
}
