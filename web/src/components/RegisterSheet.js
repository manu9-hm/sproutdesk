'use client';

import { useOptimistic, useState } from 'react';
import Link from 'next/link';
import { useAction } from '@/lib/client';
import { money, time } from '@/lib/format.mjs';
import Problem from './Problem';

export default function RegisterSheet({ rows, isToday }) {
  return (
    <ul className="sheet register">
      {rows.map((child) => <RegisterRow key={child.id} child={child} isToday={isToday} />)}
    </ul>
  );
}

function RegisterRow({ child, isToday }) {
  const { run, pending, error } = useAction();
  const [choosing, setChoosing] = useState(false);
  // The mark appears on tap; React puts the old state back if the server refuses.
  const [mark, setMark] = useOptimistic(child.checked_out_at ? 'gone' : child.checked_in_at ? 'in' : 'out');
  const act = (next, path, body, onDone) => run('POST', path, body, onDone, () => setMark(next));

  return (
    <li>
      <span className={`mark mark-${mark}`} aria-hidden="true">{{ out: '', in: 'P', gone: 'P' }[mark]}</span>
      <div className="row-main">
        <Link href={`/children/${child.id}`}>{child.name}</Link>
        {child.allergies && <span className="allergy">Allergy: {child.allergies}</span>}
        <p className="quiet">
          {mark === 'out' && (isToday ? 'Not here yet' : 'Absent')}
          {mark === 'in' && (child.checked_in_at ? `In since ${time(child.checked_in_at)}` : 'Checked in')}
          {mark === 'gone' && (child.checked_out_at
            ? `${time(child.checked_in_at)} to ${time(child.checked_out_at)}, collected by ${child.collected_by}`
            : 'Checked out')}
          {child.late_fee_paise > 0 && <strong> Late fee {money(child.late_fee_paise)}</strong>}
        </p>
        <Problem>{error}</Problem>
        {choosing && mark === 'in' && (
          <fieldset className="pickup-choice" disabled={pending}>
            <legend>Who is collecting {child.name}?</legend>
            {child.pickups.map((person) => (
              <button
                key={person.id}
                type="button"
                onClick={() => act('gone', `/children/${child.id}/check-out`, { pickup_id: person.id }, () => setChoosing(false))}
              >
                {person.name} <span>{person.relation}</span>
              </button>
            ))}
            <p className="quiet">Someone else at the gate? Call the parent first. Only they or an admin can add a person.</p>
          </fieldset>
        )}
      </div>
      {isToday && mark === 'out' && (
        <button type="button" className="primary" disabled={pending} onClick={() => act('in', `/children/${child.id}/check-in`)}>Check in</button>
      )}
      {isToday && mark === 'in' && (
        <button type="button" disabled={pending} aria-expanded={choosing} onClick={() => setChoosing(!choosing)}>
          {choosing ? 'Cancel' : 'Check out'}
        </button>
      )}
    </li>
  );
}
