import InvoiceList, { GenerateButton } from '@/components/InvoiceList';
import { currentUser, read } from '@/lib/server';
import { month } from '@/lib/format.mjs';

export const metadata = { title: 'Billing' };

export default async function BillingPage() {
  const [user, invoices] = await Promise.all([currentUser(), read('/invoices')]);
  const isAdmin = user.role === 'admin';
  const thisMonth = new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Kolkata' }).slice(0, 7);
  const months = Object.groupBy(invoices, (invoice) => invoice.period);

  return (
    <>
      <div className="page-head">
        <h1>{isAdmin ? 'Billing' : 'Fees'}</h1>
        {isAdmin && <GenerateButton period={thisMonth} />}
      </div>
      {!isAdmin && <p>Pay at the front desk or by UPI. Payments show here once the centre records them.</p>}
      {invoices.length === 0 && <p>No invoices yet.</p>}
      {Object.entries(months).map(([period, list]) => (
        <section key={period}>
          <h2>{month(period)}</h2>
          <InvoiceList invoices={list} canCollect={isAdmin} />
        </section>
      ))}
    </>
  );
}
