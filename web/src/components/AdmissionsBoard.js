'use client';

import { useState } from 'react';
import { useAction } from '@/lib/client';
import { age, day, toPaise } from '@/lib/format.mjs';
import Field from './Field';
import Problem from './Problem';

const COLUMNS = [
  ['new', 'New', 'New enquiries from the website land here.'],
  ['visit_booked', 'Visit booked', 'Book a visit from a new enquiry.'],
  ['waitlisted', 'Waitlist', 'Nobody is waiting for a seat.'],
  ['enrolled', 'Enrolled', 'Enrolled families will show here.'],
  ['closed', 'Closed', 'No closed enquiries.'],
];

export default function AdmissionsBoard({ enquiries, classrooms }) {
  // Kept here, not on the card: the card moves column as soon as the child is enrolled.
  const [enrolled, setEnrolled] = useState(null);

  return (
    <>
      {enrolled && (
        <div className="notice" role="status">
          <p>
            <strong>{enrolled.name} is enrolled.</strong>{' '}
            {enrolled.temporary_password
              ? <>Give the family their sign-in: {enrolled.parent_email}, password <code>{enrolled.temporary_password}</code>. It will not be shown again.</>
              : <>The child was added to the existing account for {enrolled.parent_email}.</>}
          </p>
          <button type="button" onClick={() => setEnrolled(null)}>Done</button>
        </div>
      )}
      <div className="board">
        {COLUMNS.map(([status, title, empty]) => {
          const cards = enquiries.filter((enquiry) => enquiry.status === status);
          return (
            <section key={status} aria-label={title}>
              <h2>{title} <span className="count">{cards.length}</span></h2>
              {cards.length === 0 && <p className="quiet">{empty}</p>}
              <ul>
                {cards.map((enquiry) => (
                  <Card key={enquiry.id} enquiry={enquiry} classrooms={classrooms} onEnrolled={setEnrolled} />
                ))}
              </ul>
            </section>
          );
        })}
      </div>
    </>
  );
}

function Card({ enquiry, classrooms, onEnrolled }) {
  const { run, pending, error, fields } = useAction();
  const [open, setOpen] = useState(null);
  const [feeError, setFeeError] = useState(null);
  const move = (status, extra) => run('PATCH', `/enquiries/${enquiry.id}`, { status, ...extra }, () => setOpen(null));
  const active = ['new', 'visit_booked', 'waitlisted'].includes(enquiry.status);

  function enrol(event) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const fee = toPaise(form.get('fee'));
    setFeeError(fee ? null : 'Enter an amount in rupees, like 9500.');
    if (!fee) return;
    run('POST', `/enquiries/${enquiry.id}/enrol`, { classroom_id: Number(form.get('classroom_id')), monthly_fee_paise: fee },
      (data) => onEnrolled({ ...data, name: enquiry.child_name }));
  }

  return (
    <li className="card">
      <h3>{enquiry.child_name}</h3>
      <p className="quiet">{age(enquiry.age_months)} old. Asked on {day(enquiry.created_at, { day: 'numeric', month: 'short' })}</p>
      {enquiry.status === 'visit_booked' && <p><strong>Visit on {day(enquiry.visit_on)}</strong></p>}
      <p>{enquiry.parent_name}, <a href={`tel:${enquiry.phone}`}>{enquiry.phone}</a></p>
      {enquiry.message && <p className="quote">{enquiry.message}</p>}
      <Problem>{error}</Problem>

      {open === 'visit' && (
        <form onSubmit={(event) => { event.preventDefault(); move('visit_booked', { visit_on: new FormData(event.currentTarget).get('visit_on') }); }}>
          <Field label="Visit date" name="visit_on" type="date" defaultValue={enquiry.visit_on ?? ''} error={fields.visit_on} />
          <button className="primary" disabled={pending}>Book visit</button>
        </form>
      )}
      {open === 'enrol' && (
        <form onSubmit={enrol}>
          <Field as="select" label="Classroom" name="classroom_id" defaultValue={enquiry.suggested_classroom_id ?? undefined}>
            {classrooms.map((room) => (
              <option key={room.id} value={room.id}>{room.name} ({Math.max(0, room.capacity - room.enrolled)} seats left)</option>
            ))}
          </Field>
          <Field label="Monthly fee (₹)" name="fee" inputMode="decimal" error={feeError ?? fields.monthly_fee_paise} />
          <button className="primary" disabled={pending}>{pending ? 'Enrolling' : 'Enrol child'}</button>
        </form>
      )}

      <div className="actions">
        {active && open !== 'enrol' && <button type="button" disabled={pending} onClick={() => setOpen('enrol')}>Enrol</button>}
        {active && open !== 'visit' && (
          <button type="button" disabled={pending} onClick={() => setOpen('visit')}>
            {enquiry.status === 'visit_booked' ? 'Change date' : 'Book visit'}
          </button>
        )}
        {active && enquiry.status !== 'waitlisted' && <button type="button" disabled={pending} onClick={() => move('waitlisted')}>Waitlist</button>}
        {active && <button type="button" disabled={pending} onClick={() => move('closed')}>Close</button>}
        {enquiry.status === 'closed' && <button type="button" disabled={pending} onClick={() => move('new')}>Reopen</button>}
      </div>
    </li>
  );
}
