import { notFound } from 'next/navigation';
import PickupList from '@/components/PickupList';
import UpdateForm from '@/components/UpdateForm';
import WithdrawButton from '@/components/WithdrawButton';
import { currentUser, read } from '@/lib/server';
import { day, money, time } from '@/lib/format.mjs';

export const metadata = { title: 'Child' };

const KIND = { meal: 'Meal', nap: 'Nap', activity: 'Activity', note: 'Note' };

export default async function ChildPage({ params }) {
  const { id } = await params;
  if (!/^\d{1,9}$/.test(id)) notFound();
  const [user, child] = await Promise.all([currentUser(), read(`/children/${id}`)]);

  return (
    <>
      <h1>{child.name}</h1>
      <p>
        {child.classroom}. Born {day(child.dob, { day: 'numeric', month: 'long', year: 'numeric' })}.
        {child.monthly_fee_paise !== undefined && ` Monthly fee ${money(child.monthly_fee_paise)}.`}
        {user.role !== 'parent' && <> Parent: {child.parent}, <a href={`tel:${child.parent_phone}`}>{child.parent_phone}</a>.</>}
      </p>
      {child.allergies && <p className="allergy-banner">Allergy: {child.allergies}</p>}
      {child.withdrawn_on && <p className="problem">Withdrawn on {day(child.withdrawn_on)}.</p>}

      <div className="columns wide-left">
        <section>
          <h2>Daily updates</h2>
          {user.role !== 'parent' && !child.withdrawn_on && <UpdateForm childId={child.id} />}
          {child.updates.length === 0 && <p className="quiet">No updates yet. They appear here as teachers post them.</p>}
          <ol className="day-page">
            {child.updates.map((update) => (
              <li key={update.id}>
                <span>{time(update.created_at)}<br />{day(update.created_at, { day: 'numeric', month: 'short' })}</span>
                <div><strong>{KIND[update.kind]}</strong><p>{update.body}</p><p className="quiet">{update.author}</p></div>
              </li>
            ))}
          </ol>
        </section>
        <div>
          <section>
            <h2>Who can collect</h2>
            <PickupList childId={child.id} people={child.pickups} canEdit={user.role !== 'teacher' && !child.withdrawn_on} />
          </section>
          <section>
            <h2>Recent attendance</h2>
            {child.attendance.length === 0 && <p className="quiet">No attendance yet.</p>}
            <ul className="plain">
              {child.attendance.map((entry) => (
                <li key={entry.day}>
                  <span>{day(entry.day)}</span>
                  <span>
                    {time(entry.checked_in_at)} {entry.checked_out_at ? `to ${time(entry.checked_out_at)}` : 'onwards'}
                    {entry.late_fee_paise > 0 && <strong className="alert-text"> {money(entry.late_fee_paise)} late fee</strong>}
                  </span>
                </li>
              ))}
            </ul>
          </section>
          {user.role === 'admin' && !child.withdrawn_on && <section><WithdrawButton childId={child.id} name={child.name} /></section>}
        </div>
      </div>
    </>
  );
}
